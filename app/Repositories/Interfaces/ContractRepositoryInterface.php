<?php

namespace App\Repositories\Interfaces;

use App\Models\Contract;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface ContractRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Danh sách hợp đồng có phân trang kèm bộ lọc trạng thái, vòng đời, khu trọ và từ khóa.
     *
     * @param array<string, mixed> $filters
     * @param int $perPage
     * @return LengthAwarePaginator
     */
    public function paginateWithFilters(array $filters, int $perPage = 20): LengthAwarePaginator;

    /**
     * Đếm số hợp đồng theo từng nhóm vòng đời (cho thanh chip lọc).
     *
     * @param int|null $propertyId
     * @return array<string, int>
     */
    public function getLifecycleCounts(?int $propertyId = null): array;

    /**
     * Lịch sử các hợp đồng đã kết thúc của một phòng, mới nhất trước.
     *
     * @param int $roomId
     * @return Collection
     */
    public function getPastForRoom(int $roomId): Collection;

    /**
     * Biến động hợp đồng (vào mới / trả phòng) theo 12 tháng trong năm.
     *
     * @param int $year
     * @param int|null $propertyId
     * @return array{rows: array<int, array{month: string, move_ins: int, move_outs: int}>, totals: array{move_ins: int, move_outs: int, net: int}}
     */
    public function getMonthlyTurnover(int $year, ?int $propertyId = null): array;

    /**
     * Hợp đồng đang hiệu lực có vấn đề cần xử lý (văn bản bị yêu cầu sửa hoặc sắp/đã hết hạn trong 30 ngày).
     *
     * @return array{rejected: Collection, expiring: Collection}
     */
    public function getActionableIssues(): array;

    /**
     * Khóa dòng hợp đồng trong transaction (chống lập phiếu thu trùng).
     *
     * @param int $id
     * @return Contract
     */
    public function findForUpdate(int $id): Contract;

    /**
     * Hợp đồng chạm vào kỳ của một phòng.
     *
     * @param int $roomId
     * @param string $period YYYY-MM
     * @return Contract|null
     */
    public function findForRoomInPeriod(int $roomId, string $period): ?Contract;

    /**
     * Hợp đồng chạm vào kỳ chưa có phiếu thu hiệu lực của kỳ đó.
     *
     * @param string $period YYYY-MM
     * @param int|null $propertyId
     * @return Collection
     */
    public function getWithoutInvoice(string $period, ?int $propertyId = null): Collection;

    /**
     * Hợp đồng đã kết thúc nhưng chưa tất toán cọc.
     *
     * @param int|null $propertyId
     * @return Collection
     */
    public function getEndedUnsettled(?int $propertyId = null): Collection;

    /**
     * Hợp đồng đang hiệu lực có ngày hết hạn trong khoảng [from, to].
     *
     * @param string $from Y-m-d
     * @param string $to Y-m-d
     * @return Collection
     */
    public function getExpiringBetween(string $from, string $to): Collection;
}
