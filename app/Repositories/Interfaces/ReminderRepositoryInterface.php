<?php

namespace App\Repositories\Interfaces;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface ReminderRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Đã gửi thành công khóa nhắc này cho người nhận chưa (lần thất bại không tính, để lần sau thử lại).
     *
     * @param string $dedupeKey
     * @param int $tenantId
     * @return bool
     */
    public function wasSent(string $dedupeKey, int $tenantId): bool;

    /**
     * Nhật ký nhắc, mới nhất trước.
     *
     * @param array{type?: string|null, status?: string|null} $filters
     * @param int $perPage
     * @return LengthAwarePaginator
     */
    public function paginateLog(array $filters, int $perPage = 20): LengthAwarePaginator;
}
