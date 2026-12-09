<?php

namespace App\Models;

use App\Enums\Invoice\InvoiceStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code', 'contract_id', 'room_id', 'period', 'period_start', 'period_end', 'due_date', 'status', 'total', 'paid_amount',
    'note', 'issued_at', 'voided_at', 'void_reason', 'created_by'
])]
class Invoice extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'due_date' => 'date',
            'total' => 'integer',
            'paid_amount' => 'integer',
            'issued_at' => 'datetime',
            'voided_at' => 'datetime'
        ];
    }

    /**
     * @return BelongsTo
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /**
     * @return BelongsTo
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * @return HasMany
     */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('sort')->orderBy('id');
    }

    /**
     * Phiếu thu còn hiệu lực (không gồm phiếu đã hủy), mới nhất trước.
     *
     * @return HasMany
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->whereNull('voided_at')->orderByDesc('paid_at')->orderByDesc('id');
    }

    /**
     * Mọi phiếu thu kể cả đã hủy (lịch sử đối soát).
     *
     * @return HasMany
     */
    public function allPayments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderByDesc('paid_at')->orderByDesc('id');
    }

    /**
     * Còn phải thu (0 nếu chưa phát hành / đã hủy).
     *
     * @return int
     */
    public function remaining(): int
    {
        return in_array($this->status, InvoiceStatus::billedValues(), true) ? max(0, $this->total - $this->paid_amount) : 0;
    }

    /**
     * Số ngày quá hạn tính tới hôm nay (0 nếu chưa tới hạn hoặc không còn nợ).
     *
     * @return int
     */
    public function overdueDays(): int
    {
        if ($this->remaining() === 0 || !$this->due_date->isPast() || $this->due_date->isToday()) {
            return 0;
        }

        return (int) $this->due_date->diffInDays(now()->startOfDay());
    }

    /**
     * @return string MM/YYYY
     */
    public function periodLabel(): string
    {
        return MeterReading::periodStart($this->period)->format('m/Y');
    }
}
