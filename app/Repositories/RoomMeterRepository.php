<?php

namespace App\Repositories;

use App\Models\MeterReading;
use App\Models\Room;
use App\Models\RoomMeter;
use App\Repositories\Interfaces\RoomMeterRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class RoomMeterRepository extends BaseRepository implements RoomMeterRepositoryInterface
{
    /**
     * @param RoomMeter $model
     */
    public function __construct(RoomMeter $model)
    {
        parent::__construct($model);
    }

    /**
     * @param int $roomId
     * @param string $type
     * @return RoomMeter|null
     */
    public function findCurrent(int $roomId, string $type): ?RoomMeter
    {
        return $this->newQuery()
            ->where('room_id', $roomId)
            ->where('type', $type)
            ->whereNull('replaced_at')
            ->first();
    }

    /**
     * @param Room $room
     * @return int
     */
    public function deleteByRoom(Room $room): int
    {
        return $this->newQuery()->where('room_id', $room->id)->delete();
    }

    /**
     * @param int $roomId
     * @param string $period
     * @return Collection
     */
    public function getForPeriod(int $roomId, string $period): Collection
    {
        $start = MeterReading::periodStart($period)->toDateString();
        $end = MeterReading::periodEnd($period)->toDateString();

        return $this->newQuery()
            ->where('room_id', $roomId)
            ->where('installed_at', '<=', $end)
            ->where(fn ($q) => $q->whereNull('replaced_at')->orWhere('replaced_at', '>=', $start))
            ->orderBy('type')
            ->orderBy('installed_at')
            ->get();
    }
}
