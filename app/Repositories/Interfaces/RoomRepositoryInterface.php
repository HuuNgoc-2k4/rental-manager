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
     * @param Room $room
     * @return bool
     */
    public function hasActiveContract(Room $room): bool;
}
