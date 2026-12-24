<?php

namespace App\Repositories;

use App\Enums\Payment\PaymentMethod;
use App\Models\Payment;
use App\Repositories\Interfaces\PaymentRepositoryInterface;
use Carbon\Carbon;

class PaymentRepository extends BaseRepository implements PaymentRepositoryInterface
{
    /**
     * @param Payment $model
     */
    public function __construct(Payment $model)
    {
        parent::__construct($model);
    }

    /**
     * @param int $id
     * @return Payment
     */
    public function findForUpdate(int $id): Payment
    {
        return $this->newQuery()->lockForUpdate()->findOrFail($id);
    }

    /**
     * @param string $externalRef
     * @return bool
     */
    public function existsByExternalRef(string $externalRef): bool
    {
        return $this->newQuery()->where('external_ref', $externalRef)->exists();
    }

    /**
     * Tiền thực thu theo từng khu trọ trong một năm hoặc một tháng (bỏ phiếu đã hủy và bỏ phần trừ cọc).
     *
     * @param int $year
     * @param int|null $month 1-12, null = cả năm
     * @return array<int, int>
     */
    public function sumCollectedByProperty(int $year, ?int $month = null): array
    {
        $from = Carbon::create($year, $month ?? 1);
        $until = $month ? $from->copy()->addMonth() : $from->copy()->addYear();

        return $this->newQuery()
            ->join('invoices', 'invoices.id', '=', 'payments.invoice_id')
            ->join('rooms', 'rooms.id', '=', 'invoices.room_id')
            ->whereNull('payments.voided_at')
            ->where('payments.method', '!=', PaymentMethod::Deposit->value)
            ->where('payments.paid_at', '>=', $from->toDateString())
            ->where('payments.paid_at', '<', $until->toDateString())
            ->selectRaw('rooms.property_id, SUM(payments.amount) as total')
            ->groupBy('rooms.property_id')
            ->pluck('total', 'property_id')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /**
     * Tiền thực thu theo ngày trong một năm: bỏ phiếu đã hủy và bỏ phần trừ cọc (không phải tiền khách nộp).
     *
     * @param int $year
     * @param int|null $propertyId
     * @return array<string, int> Y-m-d => tổng
     */
    public function sumCollectedByDate(int $year, ?int $propertyId = null): array
    {
        return $this->newQuery()
            ->whereNull('voided_at')
            ->where('method', '!=', PaymentMethod::Deposit->value)
            ->whereBetween('paid_at', [$year.'-01-01', $year.'-12-31'])
            ->when($propertyId, fn ($q) => $q->whereHas('invoice.room', fn ($r) => $r->where('property_id', $propertyId)))
            ->selectRaw('paid_at, SUM(amount) as total')
            ->groupBy('paid_at')
            ->get()
            ->mapWithKeys(fn ($row) => [Carbon::parse($row->paid_at)->toDateString() => (int) $row->total])
            ->all();
    }
}
