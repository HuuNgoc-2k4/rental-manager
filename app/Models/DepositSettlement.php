<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['contract_id', 'deposit_amount', 'debt_deducted', 'damage_amount', 'damage_deducted', 'damage_note', 'refund_amount', 'shortfall', 'settled_at', 'settled_by'])]
class DepositSettlement extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'deposit_amount' => 'integer', 'debt_deducted' => 'integer', 'damage_amount' => 'integer', 'damage_deducted' => 'integer',
            'refund_amount' => 'integer', 'shortfall' => 'integer', 'settled_at' => 'datetime'
        ];
    }

    /**
     * @return BelongsTo
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }
}
