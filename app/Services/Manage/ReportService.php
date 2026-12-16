<?php

namespace App\Services\Manage;

use App\Enums\Meter\MeterType;
use App\Repositories\Interfaces\InvoiceRepositoryInterface;
use App\Repositories\Interfaces\MeterReadingRepositoryInterface;
use App\Repositories\Interfaces\PaymentRepositoryInterface;
use App\Repositories\Interfaces\PropertyRepositoryInterface;
use App\Validators\Manage\ReportValidator;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Báo cáo cho chủ nhà: doanh thu (phải thu vs thực thu), tỉ lệ lấp đầy, tiêu thụ điện nước theo phòng.
 * Tiền "phải thu" tính theo kỳ phiếu thu, tiền "thực thu" tính theo ngày thu, hai số này lệch nhau là bình thường.
 */
class ReportService
{
    /**
     * @param InvoiceRepositoryInterface $invoiceRepository
     * @param PaymentRepositoryInterface $paymentRepository
     * @param MeterReadingRepositoryInterface $readingRepository
     * @param PropertyRepositoryInterface $propertyRepository
     * @param ReportValidator $reportValidator
     * @param MeterReadingService $readingService
     */
    public function __construct(
        protected InvoiceRepositoryInterface $invoiceRepository,
        protected PaymentRepositoryInterface $paymentRepository,
        protected MeterReadingRepositoryInterface $readingRepository,
        protected PropertyRepositoryInterface $propertyRepository,
        protected ReportValidator $reportValidator,
        protected MeterReadingService $readingService
    ) {}

    /**
     * Bộ lọc hợp lệ (giá trị sai thì về mặc định: năm nay, kỳ chốt số mặc định, mọi khu).
     *
     * @param array $input year, period, property_id từ request
     * @return array{year: int, period: string, property_id: int|null}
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

        return [
            'year' => $errors->has('year') ? $currentYear : (int) $input['year'],
            'period' => $errors->has('period') ? $this->readingService->defaultPeriod() : $input['period'],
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
     * Dòng CSV doanh thu theo tháng.
     *
     * @param int $year
     * @param int|null $propertyId
     * @return array<int, array<int, string|int>>
     */
    public function exportRevenueRows(int $year, ?int $propertyId = null): array
    {
        $revenue = $this->getRevenue($year, $propertyId);
        $rows = [['Tháng', 'Phải thu theo kỳ', 'Thực thu']];
        foreach ($revenue['rows'] as $row) {
            $rows[] = [Carbon::parse($row['month'].'-01')->format('m/Y'), $row['billed'], $row['collected']];
        }
        $rows[] = ['Cả năm', $revenue['totals']['billed'], $revenue['totals']['collected']];

        return $rows;
    }
}
