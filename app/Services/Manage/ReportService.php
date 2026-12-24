<?php

namespace App\Services\Manage;

use App\Enums\Invoice\InvoiceItemType;
use App\Enums\Meter\MeterType;
use App\Enums\Property\RoomStatus;
use App\Repositories\Interfaces\ContractRepositoryInterface;
use App\Repositories\Interfaces\InvoiceRepositoryInterface;
use App\Repositories\Interfaces\MeterReadingRepositoryInterface;
use App\Repositories\Interfaces\PaymentRepositoryInterface;
use App\Repositories\Interfaces\PropertyRepositoryInterface;
use App\Repositories\Interfaces\RoomRepositoryInterface;
use App\Validators\Manage\ReportValidator;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Báo cáo và chỉ số kinh doanh cho chủ tòa nhà:
 * hiệu suất khai thác (lấp đầy vật lý / kinh tế, thất thoát phòng trống, tiền cọc đang giữ),
 * doanh thu 12 tháng, cơ cấu nguồn thu, biến động khách vào/ra, so sánh theo khu và điện nước.
 */
class ReportService
{
    /**
     * @param InvoiceRepositoryInterface $invoiceRepository
     * @param PaymentRepositoryInterface $paymentRepository
     * @param MeterReadingRepositoryInterface $readingRepository
     * @param PropertyRepositoryInterface $propertyRepository
     * @param RoomRepositoryInterface $roomRepository
     * @param ContractRepositoryInterface $contractRepository
     * @param ReportValidator $reportValidator
     * @param MeterReadingService $readingService
     */
    public function __construct(
        protected InvoiceRepositoryInterface $invoiceRepository,
        protected PaymentRepositoryInterface $paymentRepository,
        protected MeterReadingRepositoryInterface $readingRepository,
        protected PropertyRepositoryInterface $propertyRepository,
        protected RoomRepositoryInterface $roomRepository,
        protected ContractRepositoryInterface $contractRepository,
        protected ReportValidator $reportValidator,
        protected MeterReadingService $readingService
    ) {}

    /**
     * Bộ lọc hợp lệ (giá trị sai thì về mặc định: năm nay, cả năm, kỳ chốt số mặc định, mọi khu). Chọn tháng thì kỳ điện nước đi theo tháng đó.
     *
     * @param array $input year, month, period, property_id từ request
     * @return array{year: int, month: int|null, period: string, property_id: int|null}
     */
    public function resolveFilters(array $input): array
    {
        $currentYear = Carbon::now(ReminderService::BUSINESS_TIMEZONE)->year;
        $input['year'] = $input['year'] ?? $currentYear;
        $input['period'] = $input['period'] ?? $this->readingService->defaultPeriod();

        $errors = $this->reportValidator->filterValidator($input)->errors();
        $propertyId = !$errors->has('property_id') && !empty($input['property_id']) ? (int) $input['property_id'] : null;

        if ($propertyId && !$this->propertyRepository->listWithRoomCounts()->contains('id', $propertyId)) {
            $propertyId = null;
        }

        $year = $errors->has('year') ? $currentYear : (int) $input['year'];
        $month = !$errors->has('month') && !empty($input['month']) ? (int) $input['month'] : null;
        $period = $errors->has('period') ? $this->readingService->defaultPeriod() : $input['period'];

        return [
            'year' => $year,
            'month' => $month,
            'period' => $month ? sprintf('%d-%02d', $year, $month) : $period,
            'property_id' => $propertyId
        ];
    }

    /**
     * Doanh thu 12 tháng của một năm.
     *
     * @param int $year
     * @param int|null $propertyId
     * @return array{rows: array<int, array{month: string, billed: int, collected: int}>, totals: array{billed: int, collected: int}, max: int}
     */
    public function getRevenue(int $year, ?int $propertyId = null): array
    {
        $billed = $this->invoiceRepository->sumBilledByPeriod($year, $propertyId);
        $collectedByDate = $this->paymentRepository->sumCollectedByDate($year, $propertyId);

        $rows = [];
        for ($month = 1; $month <= 12; $month++) {
            $key = sprintf('%d-%02d', $year, $month);
            $rows[] = [
                'month' => $key,
                'billed' => $billed[$key] ?? 0,
                'collected' => (int) collect($collectedByDate)->filter(fn ($amount, $date) => str_starts_with($date, $key.'-'))->sum()
            ];
        }
        $rows = collect($rows);

        return [
            'rows' => $rows->all(),
            'totals' => ['billed' => (int) $rows->sum('billed'), 'collected' => (int) $rows->sum('collected')],
            'max' => (int) max(1, $rows->max('billed'), $rows->max('collected'))
        ];
    }

    /**
     * Số liệu cho trang Tổng quan: thực thu tháng này (giờ VN).
     *
     * @param int|null $propertyId
     * @return int
     */
    public function getCollectedThisMonth(?int $propertyId = null): int
    {
        $today = Carbon::now(ReminderService::BUSINESS_TIMEZONE);
        $prefix = $today->format('Y-m').'-';

        return (int) collect($this->paymentRepository->sumCollectedByDate($today->year, $propertyId))
            ->filter(fn ($amount, $date) => str_starts_with($date, $prefix))
            ->sum();
    }

    /**
     * Tỉ lệ lấp đầy hiện tại, tổng và theo khu.
     *
     * @param int|null $propertyId
     * @return array{total: int, occupied: int, vacant: int, maintenance: int, rate: int, properties: Collection}
     */
    public function getOccupancy(?int $propertyId = null): array
    {
        $properties = $this->propertyRepository->listWithRoomCounts()->when($propertyId, fn ($list) => $list->where('id', $propertyId))->values();
        $total = (int) $properties->sum('rooms_count');
        $occupied = (int) $properties->sum('occupied_rooms_count');

        return [
            'total' => $total,
            'occupied' => $occupied,
            'vacant' => (int) $properties->sum('vacant_rooms_count'),
            'maintenance' => (int) $properties->sum('maintenance_rooms_count'),
            'rate' => $total > 0 ? (int) round($occupied * 100 / $total) : 0,
            'properties' => $properties
        ];
    }

    /**
     * Tiêu thụ điện nước của kỳ theo phòng (nhiều điện trước).
     *
     * @param string $period Y-m
     * @param int|null $propertyId
     * @return array{rows: Collection, totals: array{electric: float, water: float}, max_electric: float, max_water: float}
     */
    public function getConsumption(string $period, ?int $propertyId = null): array
    {
        $rows = $this->readingRepository->sumConsumptionByRoom($period, $propertyId)
            ->groupBy('room_id')
            ->map(fn (Collection $group) => [
                'room_name' => $group->first()->room_name,
                'electric' => (float) $group->where('type', MeterType::Electric->value)->sum('total'),
                'water' => (float) $group->where('type', MeterType::Water->value)->sum('total')
            ])
            ->sortByDesc('electric')
            ->values();

        return [
            'rows' => $rows,
            'totals' => ['electric' => (float) $rows->sum('electric'), 'water' => (float) $rows->sum('water')],
            'max_electric' => (float) max(1, $rows->max('electric')),
            'max_water' => (float) max(1, $rows->max('water'))
        ];
    }

    /**
     * Hiệu suất khai thác tài sản (chỉ số chủ tòa nhà):
     * lấp đầy vật lý vs kinh tế, thất thoát phòng trống/tháng, doanh thu TB/phòng (RevPAR),
     * tổng tiền cọc đang nắm giữ, số cư dân lưu trú và chi tiết từng khu (kèm danh sách phòng trống).
     *
     * @param int|null $propertyId
     * @return array<string, mixed>
     */
    public function getPortfolioEconomics(?int $propertyId = null): array
    {
        $properties = $this->propertyRepository->listWithRoomCounts()
            ->when($propertyId, fn ($list) => $list->where('id', $propertyId))
            ->values();
        $roomsByProperty = $this->roomRepository->getForPortfolio($propertyId)->groupBy('property_id');

        $totalRooms = 0;
        $occupiedRooms = 0;
        $vacantRooms = 0;
        $maintenanceRooms = 0;
        $potentialRent = 0;
        $actualRent = 0;
        $vacancyLoss = 0;
        $depositsHeld = 0;
        $residentsCount = 0;

        $propertyStats = $properties->map(function ($property) use (
            $roomsByProperty,
            &$totalRooms,
            &$occupiedRooms,
            &$vacantRooms,
            &$maintenanceRooms,
            &$potentialRent,
            &$actualRent,
            &$vacancyLoss,
            &$depositsHeld,
            &$residentsCount
        ) {
            $rooms = $roomsByProperty->get($property->id, collect());
            $pTotal = $rooms->count();
            $pOccupied = 0;
            $pVacant = 0;
            $pMaintenance = 0;
            $pPotential = 0;
            $pActual = 0;
            $pLoss = 0;
            $pDeposits = 0;
            $pResidents = 0;
            $pVacantList = collect();

            foreach ($rooms as $room) {
                $contract = $room->activeContract;
                $doc = $contract?->document;
                $effectiveRent = (int) ($doc->rent ?? $room->base_rent);
                $pPotential += $effectiveRent;

                if ($room->status === RoomStatus::Occupied->value) {
                    $pOccupied++;
                    $pActual += $effectiveRent;
                    $pDeposits += (int) ($doc->deposit ?? 0);
                    $pResidents += $contract?->residents?->count() ?? 0;
                } elseif ($room->status === RoomStatus::Maintenance->value) {
                    $pMaintenance++;
                    $pLoss += (int) $room->base_rent;
                } else {
                    $pVacant++;
                    $pLoss += (int) $room->base_rent;
                    $pVacantList->push($room);
                }
            }

            $totalRooms += $pTotal;
            $occupiedRooms += $pOccupied;
            $vacantRooms += $pVacant;
            $maintenanceRooms += $pMaintenance;
            $potentialRent += $pPotential;
            $actualRent += $pActual;
            $vacancyLoss += $pLoss;
            $depositsHeld += $pDeposits;
            $residentsCount += $pResidents;

            return [
                'property' => $property,
                'total' => $pTotal,
                'occupied' => $pOccupied,
                'vacant' => $pVacant,
                'maintenance' => $pMaintenance,
                'occupancy_rate' => $pTotal > 0 ? (int) round($pOccupied * 100 / $pTotal) : 0,
                'potential_rent' => $pPotential,
                'actual_rent' => $pActual,
                'vacancy_loss' => $pLoss,
                'economic_rate' => $pPotential > 0 ? (int) round($pActual * 100 / $pPotential) : 0,
                'deposits_held' => $pDeposits,
                'residents_count' => $pResidents,
                'vacant_rooms' => $pVacantList
            ];
        });

        return [
            'total' => $totalRooms,
            'occupied' => $occupiedRooms,
            'vacant' => $vacantRooms,
            'maintenance' => $maintenanceRooms,
            'occupancy_rate' => $totalRooms > 0 ? (int) round($occupiedRooms * 100 / $totalRooms) : 0,
            'potential_rent' => $potentialRent,
            'actual_rent' => $actualRent,
            'vacancy_loss' => $vacancyLoss,
            'economic_rate' => $potentialRent > 0 ? (int) round($actualRent * 100 / $potentialRent) : 0,
            'avg_rent_occupied' => $occupiedRooms > 0 ? (int) round($actualRent / $occupiedRooms) : 0,
            'revpar' => $totalRooms > 0 ? (int) round($actualRent / $totalRooms) : 0,
            'deposits_held' => $depositsHeld,
            'residents_count' => $residentsCount,
            'properties' => $propertyStats
        ];
    }

    /**
     * Phễu tiến độ chu kỳ thu tiền kỳ hiện tại cho trang Tổng quan (Chốt số -> Phát hành phiếu -> Thu đủ).
     *
     * @param string|null $period YYYY-MM (mặc định kỳ chốt số hiện tại)
     * @param int|null $propertyId
     * @return array<string, mixed>
     */
    public function getMonthlyCycleProgress(?string $period = null, ?int $propertyId = null): array
    {
        $targetPeriod = $period ?? $this->readingService->defaultPeriod();
        $billableRooms = $this->roomRepository->getForReadingSheet($targetPeriod)
            ->when($propertyId, fn ($rooms) => $rooms->where('property_id', $propertyId));
        $billableCount = $billableRooms->count();

        $recordedCount = $this->readingRepository->sumConsumptionByRoom($targetPeriod, $propertyId)
            ->pluck('room_id')
            ->unique()
            ->count();

        $funnel = $this->invoiceRepository->getPeriodFunnelStats($targetPeriod, $propertyId);

        return [
            'period' => $targetPeriod,
            'period_label' => Carbon::createFromFormat('Y-m', $targetPeriod)->format('m/Y'),
            'billable_rooms' => $billableCount,
            'recorded_rooms' => min($recordedCount, $billableCount),
            'issued_rooms' => min($funnel['issued_rooms'], $billableCount),
            'paid_rooms' => min($funnel['paid_rooms'], $billableCount),
            'billed' => $funnel['billed'],
            'paid' => $funnel['paid'],
            'remaining' => $funnel['remaining'],
            'paid_rate' => $billableCount > 0 ? (int) round($funnel['paid_rooms'] * 100 / $billableCount) : 0
        ];
    }

    /**
     * Cơ cấu nguồn thu trong năm hoặc trong một kỳ (tiền phòng, điện, nước, dịch vụ, phát sinh).
     *
     * @param int $year
     * @param int|null $month 1-12, null = cả năm
     * @param int|null $propertyId
     * @return array{items: array<int, array{type: string, label: string, color: string, amount: int, share: int}>, total: int}
     */
    public function getRevenueBreakdown(int $year, ?int $month = null, ?int $propertyId = null): array
    {
        $sums = $this->invoiceRepository->sumItemsByType($year, $month, $propertyId);
        $meta = [
            InvoiceItemType::Rent->value => ['Tiền phòng', '#0f766e'],
            InvoiceItemType::Electric->value => ['Tiền điện', '#f59e0b'],
            InvoiceItemType::Water->value => ['Tiền nước', '#0ea5e9'],
            InvoiceItemType::Service->value => ['Dịch vụ cố định', '#6366f1'],
            InvoiceItemType::Extra->value => ['Phát sinh / Giảm trừ', '#94a3b8']
        ];

        $grossTotal = max(0, (int) array_sum($sums));
        $items = [];
        foreach ($meta as $type => [$label, $color]) {
            $amount = (int) ($sums[$type] ?? 0);
            $items[] = [
                'type' => $type,
                'label' => $label,
                'color' => $color,
                'amount' => $amount,
                'share' => $grossTotal > 0 ? (int) round(max(0, $amount) * 100 / $grossTotal) : 0
            ];
        }

        return ['items' => $items, 'total' => $grossTotal];
    }

    /**
     * Biến động hợp đồng (vào mới / trả phòng) 12 tháng trong năm.
     *
     * @param int $year
     * @param int|null $propertyId
     * @return array{rows: array<int, array{month: string, move_ins: int, move_outs: int}>, totals: array{move_ins: int, move_outs: int, net: int}}
     */
    public function getTurnover(int $year, ?int $propertyId = null): array
    {
        return $this->contractRepository->getMonthlyTurnover($year, $propertyId);
    }

    /**
     * Bảng so sánh hiệu quả vận hành và tài chính từng khu trọ trong năm hoặc trong một tháng.
     * Tỷ lệ thu hồi của một tháng tính trên chính phiếu kỳ đó, vì tiền kỳ M thường nộp ở tháng M+1 nên không so với thực thu trong tháng được.
     *
     * @param int $year
     * @param int|null $month 1-12, null = cả năm
     * @param array<string, mixed> $portfolio
     * @param array<int, int> $debtByProperty
     * @return Collection
     */
    public function getPropertyPerformance(int $year, ?int $month, array $portfolio, array $debtByProperty): Collection
    {
        $billedByProperty = $this->invoiceRepository->sumBilledByProperty($year, $month);
        $collectedByProperty = $this->paymentRepository->sumCollectedByProperty($year, $month);

        return $portfolio['properties']->map(function (array $row) use ($month, $billedByProperty, $collectedByProperty, $debtByProperty) {
            $id = $row['property']->id;
            ['billed' => $billed, 'paid' => $paid] = $billedByProperty[$id] ?? ['billed' => 0, 'paid' => 0];
            $collected = $collectedByProperty[$id] ?? 0;
            $recovered = $month ? $paid : $collected;

            return $row + [
                'billed' => $billed,
                'collected' => $collected,
                'recovered' => $recovered,
                'collection_rate' => $billed > 0 ? (int) round($recovered * 100 / $billed) : null,
                'debt_remaining' => (int) ($debtByProperty[$id] ?? 0)
            ];
        });
    }

    /**
     * Hợp đồng đang hiệu lực có vấn đề cần xử lý trên Tổng quan (văn bản yêu cầu sửa, sắp/đã hết hạn 30 ngày).
     *
     * @param int|null $propertyId
     * @return array{rejected: Collection, expiring: Collection}
     */
    public function getActionableContractIssues(?int $propertyId = null): array
    {
        $issues = $this->contractRepository->getActionableIssues();
        if (!$propertyId) {
            return $issues;
        }

        return [
            'rejected' => $issues['rejected']->filter(fn ($c) => $c->room->property_id === $propertyId)->values(),
            'expiring' => $issues['expiring']->filter(fn ($c) => $c->room->property_id === $propertyId)->values()
        ];
    }

    /**
     * Dòng CSV doanh thu: 12 tháng kèm dòng cả năm, hoặc chỉ tháng đang lọc.
     *
     * @param int $year
     * @param int|null $month 1-12, null = cả năm
     * @param int|null $propertyId
     * @return array<int, array<int, string|int>>
     */
    public function exportRevenueRows(int $year, ?int $month = null, ?int $propertyId = null): array
    {
        $revenue = $this->getRevenue($year, $propertyId);
        $rows = [['Tháng', 'Phải thu theo kỳ', 'Thực thu']];
        foreach ($month ? [$revenue['rows'][$month - 1]] : $revenue['rows'] as $row) {
            $rows[] = [Carbon::parse($row['month'].'-01')->format('m/Y'), $row['billed'], $row['collected']];
        }
        if (!$month) {
            $rows[] = ['Cả năm', $revenue['totals']['billed'], $revenue['totals']['collected']];
        }

        return $rows;
    }
}
