<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['property_id', 'provider_code', 'account_number', 'account_name'])]
class PaymentAccount extends Model
{
    /**
     * Khu áp dụng, null là tài khoản dùng chung.
     *
     * @return BelongsTo
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * Thông tin ngân hàng / ví trong config/vietqr.php.
     *
     * @return array{name: string, bin: string, type: string}|null
     */
    public function provider(): ?array
    {
        return config('vietqr.providers.'.$this->provider_code);
    }
}
