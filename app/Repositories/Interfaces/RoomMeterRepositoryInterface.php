<?php

namespace App\Repositories\Interfaces;

use App\Models\Room;
use App\Models\RoomMeter;
use Illuminate\Database\Eloquent\Collection;

interface RoomMeterRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Đồng hồ đang dùng của phòng theo loại.
     *
     * @param int $roomId
     * @param string $type
     * @return RoomMeter|null
     */
    public function findCurrent(int $roomId, string $type): ?RoomMeter;

    /**
     * @param Room $room
     * @return int
     */
    public function deleteByRoom(Room $room): int;

    /**
     * Đồng hồ của phòng dùng trong kỳ (kể cả đồng hồ cũ thay giữa kỳ).
     *
     * @param int $roomId
     * @param string $period YYYY-MM
     * @return Collection
     */
    public function getForPeriod(int $roomId, string $period): Collection;
}
