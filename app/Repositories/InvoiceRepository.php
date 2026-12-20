<?php

namespace App\Repositories;

use App\Enums\Invoice\InvoiceItemType;
use App\Enums\Invoice\InvoiceStatus;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Repositories\Interfaces\InvoiceRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class InvoiceRepository extends BaseRepository implements InvoiceRepositoryInterface
{
    /**
     * @param Invoice $model
     */
    public function __construct(Invoice $model)
    {
        parent::__construct($model);
    }

    /**
     * @param int $id
     * @return Invoice
     */
    public function findForUpdate(int $id): Invoice
    {
        return $this->newQuery()->lockForUpdate()->findOrFail($id);
    }

    /**
     * @param string $code
     * @return Invoice|null
     */
    public function findByCode(string $code): ?Invoice
    {
        return $this->newQuery()->where('code', $code)->first();
    }

    /**
     * @param int $contractId
     * @param string $period
     * @return Invoice|null
     */
    public function findActiveForPeriod(int $contractId, string $period): ?Invoice
    {
        return $this->newQuery()
            ->where('contract_id', $contractId)
            ->where('period', $period)
            ->where('status', '!=', InvoiceStatus::Void->value)
            ->first();
    }

    /**
     * @param string $period
     * @param int|null $propertyId
     * @param string|null $status
     * @return Collection
     */
    public function getByPeriod(string $period, ?int $propertyId = null, ?string $status = null): Collection
    {
        return $this->newQuery()
            ->where('period', $period)
            ->when($status, fn ($q) => $q->where('status', $status), fn ($q) => $q->where('status', '!=', InvoiceStatus::Void->value))
            ->when($propertyId, fn ($q) => $q->whereHas('room', fn ($r) => $r->where('property_id', $propertyId)))
            ->with(['room.property', 'contract.contractTenants' => fn ($q) => $q->where('is_primary', true), 'contract.contractTenants.tenant', 'items'])
            ->get()
            ->sortBy(fn (Invoice $invoice) => [$invoice->room->property_id, strlen($invoice->room->name), $invoice->room->name])
            ->values();
    }

    /**
     * @param int $contractId
     * @return Collection
     */
    public function getForContract(int $contractId): Collection
    {
        return $this->newQuery()
            ->where('contract_id', $contractId)
            ->where('status', '!=', InvoiceStatus::Void->value)
            ->orderByDesc('period')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @param int $contractId
     * @param int $limit
     * @return Collection
     */
    public function getRecentWithItems(int $contractId, int $limit): Collection
    {
        return $this->newQuery()
            ->with('items')
            ->where('contract_id', $contractId)
            ->where('status', '!=', InvoiceStatus::Void->value)
            ->orderByDesc('period')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * @param string $period
     * @return Collection<int, Invoice>
     */
    public function getActiveByPeriodKeyedByRoom(string $period): Collection
    {
        return $this->newQuery()
            ->where('period', $period)
            ->where('status', '!=', InvoiceStatus::Void->value)
            ->orderByDesc('id')
            ->get()
            ->keyBy('room_id');
    }

    /**
     * @param string $period
     * @return array<int, int>
     */
    public function getBilledRoomIds(string $period): array
    {
        return $this->newQuery()
            ->where('period', $period)
            ->whereIn('status', InvoiceStatus::billedValues())
            ->pluck('room_id')
            ->all();
    }

    /**
     * @param string $period
     * @return array<int, int>
     */
    public function getPaidRoomIds(string $period): array
    {
        return $this->newQuery()
            ->where('period', $period)
            ->whereIn('status', InvoiceStatus::billedValues())
            ->where('paid_amount', '>', 0)
            ->pluck('room_id')
            ->all();
    }

    /**
     * @param int $roomId
     * @param string $period
     * @return bool
     */
    public function existsBilledForRoom(int $roomId, string $period): bool
    {
        return $this->newQuery()
            ->where('room_id', $roomId)
            ->where('period', $period)
            ->whereIn('status', InvoiceStatus::billedValues())
            ->exists();
    }

    /**
     * @param int $roomId
     * @param string $period
     * @return bool
     */
    public function existsPaidForRoom(int $roomId, string $period): bool
    {
        return $this->newQuery()
            ->where('room_id', $roomId)
            ->where('period', $period)
            ->whereIn('status', InvoiceStatus::billedValues())
            ->where('paid_amount', '>', 0)
            ->exists();
    }

    /**
     * @param Invoice $invoice
     * @return Invoice
     */
    public function loadDetail(Invoice $invoice): Invoice
    {
        return $invoice->load([
            'items',
            'allPayments',
            'room.property',
            'contract.document',
            'contract.contractTenants' => fn ($q) => $q->where('is_primary', true),
            'contract.contractTenants.tenant'
        ]);
    }

    /**
     * @param Invoice $invoice
     * @param array $items
     * @return void
     */
    public function replaceItems(Invoice $invoice, array $items): void
    {
        InvoiceItem::query()->where('invoice_id', $invoice->id)->delete();
        $this->createItems($invoice, $items);
    }

    /**
     * @param Invoice $invoice
     * @return void
     */
    public function deleteAutoItems(Invoice $invoice): void
    {
        InvoiceItem::query()->where('invoice_id', $invoice->id)->where('type', '!=', InvoiceItemType::Extra->value)->delete();
    }

    /**
     * @param Invoice $invoice
     * @param array $items
     * @return void
     */
    public function createItems(Invoice $invoice, array $items): void
    {
        foreach (array_values($items) as $index => $item) {
            InvoiceItem::query()->create($item + ['invoice_id' => $invoice->id, 'sort' => $index]);
        }
    }

    /**
     * @param int|null $propertyId
     * @return Collection
     */
    public function getOutstanding(?int $propertyId = null): Collection
    {
        return $this->newQuery()
            ->whereIn('status', InvoiceStatus::billedValues())
            ->whereColumn('paid_amount', '<', 'total')
            ->when($propertyId, fn ($q) => $q->whereHas('room', fn ($r) => $r->where('property_id', $propertyId)))
            ->with(['room.property', 'contract.settlement', 'contract.contractTenants' => fn ($q) => $q->where('is_primary', true), 'contract.contractTenants.tenant.user'])
            ->orderBy('due_date')
            ->get();
    }

    /**
     * @return array<int, array{remaining: int, oldest_due: string}>
     */
    public function getOverdueByRoom(): array
    {
        return $this->newQuery()
            ->whereIn('status', InvoiceStatus::billedValues())
            ->whereColumn('paid_amount', '<', 'total')
            ->where('due_date', '<', now()->toDateString())
            ->selectRaw('room_id, SUM(total - paid_amount) as remaining, MIN(due_date) as oldest_due')
            ->groupBy('room_id')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->room_id => ['remaining' => (int) $row->remaining, 'oldest_due' => $row->oldest_due]])
            ->all();
    }

    /**
     * @param int $contractId
     * @return Collection
     */
    public function getOpenForContractLocked(int $contractId): Collection
    {
        return $this->newQuery()
            ->where('contract_id', $contractId)
            ->whereIn('status', InvoiceStatus::billedValues())
            ->whereColumn('paid_amount', '<', 'total')
            ->orderBy('due_date')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * @param int $contractId
     * @return bool
     */
    public function hasDraftForContract(int $contractId): bool
    {
        return $this->newQuery()->where('contract_id', $contractId)->where('status', InvoiceStatus::Draft->value)->exists();
    }

    /**
     * @param array<int, int> $contractIds
     * @return Collection
     */
    public function getBilledForContracts(array $contractIds): Collection
    {
        return $this->newQuery()
            ->whereIn('contract_id', $contractIds)
            ->whereIn('status', InvoiceStatus::billedValues())
            ->with('room.property')
            ->orderByDesc('period')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Tổng tiền đã chốt theo kỳ trong một năm (kỳ dạng Y-m), không tính nháp / đã hủy.
     *
     * @param int $year
     * @param int|null $propertyId
     * @return array<string, int>
     */
    public function sumBilledByPeriod(int $year, ?int $propertyId = null): array
    {
        return $this->newQuery()
            ->whereIn('status', InvoiceStatus::billedValues())
            ->where('period', 'like', $year.'-%')
            ->when($propertyId, fn ($q) => $q->whereHas('room', fn ($r) => $r->where('property_id', $propertyId)))
            ->selectRaw('period, SUM(total) as total')
            ->groupBy('period')
            ->pluck('total', 'period')
            ->map(fn ($total) => (int) $total)
            ->all();
    }
}
