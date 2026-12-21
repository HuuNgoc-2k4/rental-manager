<?php

namespace App\Repositories\Interfaces;

use App\Models\Room;
use Illuminate\Database\Eloquent\Collection;

interface RoomRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Tất cả phòng kèm hộ đang ở và văn bản hợp đồng (cho danh sách phòng).
     *
     * @return Collection
     */
    public function getOverview(): Collection;

    /**
     * Phòng có hợp đồng chạm vào kỳ chốt số, kèm đồng hồ dùng trong kỳ và chủ hộ.
     *
     * @param string $period YYYY-MM
     * @return Collection
     */
    public function getForReadingSheet(string $period): Collection;

    /**
     * Nạp đủ dữ liệu cho trang chi tiết phòng.
     *
     * @param Room $room
     * @return Room
     */
    public function loadDetail(Room $room): Room;

    /**
     * Phòng trống (không tính phòng đang xem) để chọn khi đổi phòng.
     *
     * @param Room $except
     * @return Collection
     */
    public function getVacantExcept(Room $except): Collection;

    /**
     * @param Room $room
     * @return bool
     */
    public function hasContracts(Room $room): bool;

    /**
     * Toàn bộ phòng (tùy chọn lọc khu) kèm khu, hợp đồng hiệu lực, văn bản và cư dân cho tính hiệu suất khai thác.
     *
     * @param int|null $propertyId
     * @return Collection
     */
    public function getForPortfolio(?int $propertyId = null): Collection;

    /**
     * Tìm nhanh phòng theo tên phòng, tên khu hoặc tên chủ hộ đang thuê.
     *
     * @param string $keyword
     * @param int $limit
     * @return Collection
     */
    public function searchQuick(string $keyword, int $limit = 5): Collection;

    /**
     * @param Room $room
     * @return bool
     */
    public function hasActiveContract(Room $room): bool;
}
