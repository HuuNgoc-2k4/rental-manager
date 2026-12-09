<?php

namespace App\Repositories\Interfaces;

use App\Models\Payment;

interface PaymentRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Khóa dòng phiếu thu trong transaction (chống hủy hai lần).
     *
     * @param int $id
     * @return Payment
     */
    public function findForUpdate(int $id): Payment;
}
