<?php

namespace App\Repositories\Interfaces;

use App\Models\Contract;
use Illuminate\Database\Eloquent\Collection;

interface ContractRepositoryInterface extends BaseRepositoryInterface
{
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
