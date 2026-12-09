<?php

namespace App\Repositories\Interfaces;

use App\Models\PaymentAccount;
use Illuminate\Database\Eloquent\Collection;

interface PaymentAccountRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Tài khoản của một khu (null = tài khoản dùng chung).
     *
     * @param int|null $propertyId
     * @return PaymentAccount|null
     */
    public function findByProperty(?int $propertyId): ?PaymentAccount;

    /**
     * Mọi tài khoản đã cài, khóa theo property_id ('' cho tài khoản dùng chung).
     *
     * @return Collection
     */
    public function getAllKeyedByProperty(): Collection;
}
