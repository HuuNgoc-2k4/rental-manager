<?php

namespace App\Repositories;

use App\Enums\Contract\ContractStatus;
use App\Enums\Invoice\InvoiceStatus;
use App\Models\Contract;
use App\Models\MeterReading;
use App\Repositories\Interfaces\ContractRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class ContractRepository extends BaseRepository implements ContractRepositoryInterface
{
    /**
     * @param Contract $model
     */
    public function __construct(Contract $model)
    {
        parent::__construct($model);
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
