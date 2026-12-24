<?php

namespace App\Repositories\Interfaces;

use App\Models\Payment;

interface PaymentRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Khóa dòng biên lai trong transaction (chống hủy hai lần).
     *
     * @param int $id
     * @return Payment
     */
    public function findForUpdate(int $id): Payment;

    /**
     * Kiểm tra mã giao dịch bên ngoài (vd: SePay) đã được ghi nhận chưa để chống ghi trùng.
     *
     * @param string $externalRef
     * @return bool
     */
    public function existsByExternalRef(string $externalRef): bool;

    /**
     * Tiền thực thu theo từng khu trọ trong một năm hoặc một tháng (bỏ phiếu hủy và trừ cọc).
     *
     * @param int $year
     * @param int|null $month 1-12, null = cả năm
     * @return array<int, int>
     */
    public function sumCollectedByProperty(int $year, ?int $month = null): array;

    /**
     * Tiền thực thu theo ngày trong một năm: bỏ phiếu đã hủy và bỏ phần trừ cọc (không phải tiền khách nộp).
     *
     * @param int $year
     * @param int|null $propertyId
     * @return array<string, int> Y-m-d => tổng
     */
    public function sumCollectedByDate(int $year, ?int $propertyId = null): array;
}
