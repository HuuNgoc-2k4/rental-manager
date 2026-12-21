<?php

namespace App\Repositories;

use App\Enums\Contract\ContractDocumentStatus;
use App\Enums\Contract\ContractStatus;
use App\Enums\Invoice\InvoiceStatus;
use App\Models\Contract;
use App\Models\MeterReading;
use App\Repositories\Interfaces\ContractRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ContractRepository extends BaseRepository implements ContractRepositoryInterface
{
    public const EXPIRING_SOON_DAYS = 30;

    /**
     * @param Contract $model
     */
    public function __construct(Contract $model)
    {
        parent::__construct($model);
    }

    /**
     * Danh sách hợp đồng phân trang theo bộ lọc vòng đời, khu trọ và từ khóa.
     *
     * @param array<string, mixed> $filters
     * @param int $perPage
     * @return LengthAwarePaginator
     */
    public function paginateWithFilters(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $query = $this->newQuery()
            ->with([
                'room.property',
                'document',
                'settlement',
                'contractTenants' => fn ($q) => $q->where('is_primary', true),
                'contractTenants.tenant'
            ]);

        if (!empty($filters['property_id'])) {
            $propertyId = (int) $filters['property_id'];
            $query->whereHas('room', fn (Builder $r) => $r->where('property_id', $propertyId));
        }

        $lifecycle = $filters['lifecycle'] ?? '';
        $today = now()->toDateString();
        $soonLimit = now()->addDays(self::EXPIRING_SOON_DAYS)->toDateString();

        match ($lifecycle) {
            'active' => $query->where('status', ContractStatus::Active->value),
            'expiring_soon' => $query->where('status', ContractStatus::Active->value)
                ->whereNotNull('end_date')
                ->where('end_date', '<=', $soonLimit),
            'doc_missing' => $query->where('status', ContractStatus::Active->value)
                ->whereDoesntHave('document'),
            'doc_pending' => $query->where('status', ContractStatus::Active->value)
                ->whereHas('document', fn (Builder $d) => $d->whereIn('status', [ContractDocumentStatus::Draft->value, ContractDocumentStatus::Pending->value])),
            'doc_rejected' => $query->where('status', ContractStatus::Active->value)
                ->whereHas('document', fn (Builder $d) => $d->where('status', ContractDocumentStatus::Rejected->value)),
            'unsettled' => $query->where('status', ContractStatus::Ended->value)
                ->whereDoesntHave('settlement'),
            'ended' => $query->where('status', ContractStatus::Ended->value),
            default => null
        };

        if (!empty($filters['keyword'])) {
            $escaped = addcslashes((string) $filters['keyword'], '%_\\');
            $like = '%'.$escaped.'%';
            $query->where(function (Builder $q) use ($like) {
                $q->whereHas('room', fn (Builder $r) => $r->where('name', 'like', $like))
                    ->orWhereHas('room.property', fn (Builder $p) => $p->where('name', 'like', $like))
                    ->orWhereHas('document', fn (Builder $d) => $d->where('code', 'like', $like))
                    ->orWhereHas('contractTenants.tenant', fn (Builder $t) => $t->where('full_name', 'like', $like)->orWhere('phone', 'like', $like));
            });
        }

        // Ưu tiên hợp đồng đang hiệu lực lên trước, kế đến theo ngày bắt đầu mới nhất.
        return $query
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [ContractStatus::Active->value])
            ->orderByRaw('CASE WHEN end_date IS NOT NULL AND end_date <= ? AND status = ? THEN 0 ELSE 1 END', [$today, ContractStatus::Active->value])
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Đếm số hợp đồng theo từng nhóm vòng đời.
     *
     * @param int|null $propertyId
     * @return array<string, int>
     */
    public function getLifecycleCounts(?int $propertyId = null): array
    {
        $base = fn () => $this->newQuery()->when(
            $propertyId,
            fn (Builder $q) => $q->whereHas('room', fn (Builder $r) => $r->where('property_id', $propertyId))
        );
        $soonLimit = now()->addDays(self::EXPIRING_SOON_DAYS)->toDateString();

        return [
            'all' => $base()->count(),
            'active' => $base()->where('status', ContractStatus::Active->value)->count(),
            'expiring_soon' => $base()->where('status', ContractStatus::Active->value)->whereNotNull('end_date')->where('end_date', '<=', $soonLimit)->count(),
            'doc_missing' => $base()->where('status', ContractStatus::Active->value)->whereDoesntHave('document')->count(),
            'doc_pending' => $base()->where('status', ContractStatus::Active->value)->whereHas('document', fn (Builder $d) => $d->whereIn('status', [ContractDocumentStatus::Draft->value, ContractDocumentStatus::Pending->value]))->count(),
            'doc_rejected' => $base()->where('status', ContractStatus::Active->value)->whereHas('document', fn (Builder $d) => $d->where('status', ContractDocumentStatus::Rejected->value))->count(),
            'unsettled' => $base()->where('status', ContractStatus::Ended->value)->whereDoesntHave('settlement')->count(),
            'ended' => $base()->where('status', ContractStatus::Ended->value)->count()
        ];
    }

    /**
     * Lịch sử hợp đồng đã kết thúc của một phòng.
     *
     * @param int $roomId
     * @return Collection
     */
    public function getPastForRoom(int $roomId): Collection
    {
        return $this->newQuery()
            ->where('room_id', $roomId)
            ->where('status', ContractStatus::Ended->value)
            ->with([
                'document',
                'settlement',
                'contractTenants' => fn ($q) => $q->where('is_primary', true),
                'contractTenants.tenant'
            ])
            ->orderByDesc('ended_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Biến động khách vào mới (start_date) và trả phòng (ended_at) theo 12 tháng trong năm.
     *
     * @param int $year
     * @param int|null $propertyId
     * @return array{rows: array<int, array{month: string, move_ins: int, move_outs: int}>, totals: array{move_ins: int, move_outs: int, net: int}}
     */
    public function getMonthlyTurnover(int $year, ?int $propertyId = null): array
    {
        $from = $year.'-01-01';
        $to = $year.'-12-31';

        $moveIns = $this->newQuery()
            ->whereBetween('start_date', [$from, $to])
            ->when($propertyId, fn (Builder $q) => $q->whereHas('room', fn (Builder $r) => $r->where('property_id', $propertyId)))
            ->get(['start_date'])
            ->countBy(fn ($c) => $c->start_date->format('Y-m'))
            ->all();

        $moveOuts = $this->newQuery()
            ->whereNotNull('ended_at')
            ->whereBetween('ended_at', [$from, $to])
            ->when($propertyId, fn (Builder $q) => $q->whereHas('room', fn (Builder $r) => $r->where('property_id', $propertyId)))
            ->get(['ended_at'])
            ->countBy(fn ($c) => $c->ended_at->format('Y-m'))
            ->all();

        $rows = [];
        $totalIn = 0;
        $totalOut = 0;
        for ($month = 1; $month <= 12; $month++) {
            $key = sprintf('%d-%02d', $year, $month);
            $in = (int) ($moveIns[$key] ?? 0);
            $out = (int) ($moveOuts[$key] ?? 0);
            $totalIn += $in;
            $totalOut += $out;
            $rows[] = ['month' => $key, 'move_ins' => $in, 'move_outs' => $out];
        }

        return [
            'rows' => $rows,
            'totals' => ['move_ins' => $totalIn, 'move_outs' => $totalOut, 'net' => $totalIn - $totalOut]
        ];
    }

    /**
     * Hợp đồng đang hiệu lực có văn bản bị yêu cầu sửa hoặc sắp/đã hết hạn trong 30 ngày.
     *
     * @return array{rejected: Collection, expiring: Collection}
     */
    public function getActionableIssues(): array
    {
        $soonLimit = now()->addDays(self::EXPIRING_SOON_DAYS)->toDateString();

        $rejected = $this->newQuery()
            ->where('status', ContractStatus::Active->value)
            ->whereHas('document', fn (Builder $d) => $d->where('status', ContractDocumentStatus::Rejected->value))
            ->with(['room.property', 'document'])
            ->orderByDesc('updated_at')
            ->get();

        $expiring = $this->newQuery()
            ->where('status', ContractStatus::Active->value)
            ->whereNotNull('end_date')
            ->where('end_date', '<=', $soonLimit)
            ->with(['room.property'])
            ->orderBy('end_date')
            ->get();

        return ['rejected' => $rejected, 'expiring' => $expiring];
    }

    /**
     * Khóa dòng hợp đồng trong transaction để hai lần bấm "lập phiếu thu" không tạo trùng.
     *
     * @param int $id
     * @return Contract
     */
    public function findForUpdate(int $id): Contract
    {
        return $this->newQuery()->lockForUpdate()->findOrFail($id);
    }

    /**
     * Hợp đồng chạm vào kỳ (đang thuê hoặc trả phòng trong kỳ) của một phòng, ưu tiên hợp đồng mới nhất.
     *
     * @param int $roomId
     * @param string $period YYYY-MM
     * @return Contract|null
     */
    public function findForRoomInPeriod(int $roomId, string $period): ?Contract
    {
        $start = MeterReading::periodStart($period)->toDateString();
        $end = MeterReading::periodEnd($period)->toDateString();

        return $this->newQuery()
            ->where('room_id', $roomId)
            ->where('start_date', '<=', $end)
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $start))
            ->with(['room', 'document'])
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Hợp đồng chạm vào kỳ (đang thuê hoặc trả phòng trong kỳ) chưa có phiếu thu hiệu lực của kỳ đó.
     *
     * @param string $period YYYY-MM
     * @param int|null $propertyId
     * @return Collection
     */
    public function getWithoutInvoice(string $period, ?int $propertyId = null): Collection
    {
        $start = MeterReading::periodStart($period)->toDateString();
        $end = MeterReading::periodEnd($period)->toDateString();

        return $this->newQuery()
            ->where('start_date', '<=', $end)
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $start))
            ->whereDoesntHave('invoices', fn ($q) => $q->where('period', $period)->where('status', '!=', InvoiceStatus::Void->value))
            ->when($propertyId, fn ($q) => $q->whereHas('room', fn ($r) => $r->where('property_id', $propertyId)))
            ->with(['room', 'document'])
            ->get();
    }

    /**
     * @param int|null $propertyId
     * @return Collection
     */
    public function getEndedUnsettled(?int $propertyId = null): Collection
    {
        return $this->newQuery()
            ->where('status', ContractStatus::Ended->value)
            ->whereDoesntHave('settlement')
            ->when($propertyId, fn ($q) => $q->whereHas('room', fn ($r) => $r->where('property_id', $propertyId)))
            ->with(['room.property', 'document', 'contractTenants' => fn ($q) => $q->where('is_primary', true), 'contractTenants.tenant'])
            ->orderByDesc('ended_at')
            ->get();
    }

    /**
     * Hợp đồng đang hiệu lực có ngày hết hạn trong khoảng [from, to].
     *
     * @param string $from Y-m-d
     * @param string $to Y-m-d
     * @return Collection
     */
    public function getExpiringBetween(string $from, string $to): Collection
    {
        return $this->newQuery()
            ->where('status', ContractStatus::Active->value)
            ->whereBetween('end_date', [$from, $to])
            ->with(['room', 'contractTenants' => fn ($q) => $q->where('is_primary', true), 'contractTenants.tenant.user'])
            ->orderBy('end_date')
            ->get();
    }
}
