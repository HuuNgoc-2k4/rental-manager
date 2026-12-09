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

    /**
     * Tiền thực thu theo ngày trong một năm: bỏ phiếu đã hủy và bỏ phần trừ cọc (không phải tiền khách nộp).
     *
     * @param int $year
     * @param int|null $propertyId
     * @return array<string, int> Y-m-d => tổng
     */
    public function sumCollectedByDate(int $year, ?int $propertyId = null): array;
}
