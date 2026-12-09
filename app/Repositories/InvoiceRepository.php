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
     * @param Invoice $invoice
     * @return Invoice
     */
    public function loadDetail(Invoice $invoice): Invoice
    {
        return $invoice->load([
            'items',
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
}
