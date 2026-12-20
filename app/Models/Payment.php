<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['code', 'external_ref', 'invoice_id', 'contract_id', 'amount', 'method', 'paid_at', 'note', 'received_by', 'voided_at', 'voided_by', 'void_reason'])]
class Payment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount' => 'integer', 'paid_at' => 'date', 'voided_at' => 'datetime'];
    }

    /**
     * @return BelongsTo
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * @return bool
     */
    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }
}
