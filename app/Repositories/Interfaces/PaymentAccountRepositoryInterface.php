<?php

namespace App\Repositories\Interfaces;

use App\Models\PaymentAccount;

interface PaymentAccountRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Tài khoản nhận tiền duy nhất của hệ thống (property_id = null).
     *
     * @return PaymentAccount|null
     */
    public function findShared(): ?PaymentAccount;
}
