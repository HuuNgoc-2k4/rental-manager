<?php

namespace App\Repositories;

use App\Models\MeterReading;
use App\Repositories\Interfaces\MeterReadingRepositoryInterface;
use Illuminate\Support\Collection;

class MeterReadingRepository extends BaseRepository implements MeterReadingRepositoryInterface
{
    /**
     * @param MeterReading $model
     */
    public function __construct(MeterReading $model)
    {
        parent::__construct($model);
    }

    /**
     * @param int $meterId
     * @param string $period
     * @return MeterReading|null
     */
    public function findByMeterPeriod(int $meterId, string $period): ?MeterReading
    {
        return $this->newQuery()->where('room_meter_id', $meterId)->where('period', $period)->first();
    }

    /**
     * @param int $meterId
     * @param string $period
     * @return MeterReading|null
     */
    public function findLatestBefore(int $meterId, string $period): ?MeterReading
    {
        return $this->newQuery()->where('room_meter_id', $meterId)->where('period', '<', $period)->orderByDesc('period')->first();
    }

    /**
     * @param int $meterId
     * @param string $period
     * @param int $limit
     * @return array<int, float>
     */
    public function getRecentConsumptions(int $meterId, string $period, int $limit): array
    {
        return $this->newQuery()->where('room_meter_id', $meterId)->where('period', '<', $period)
            ->orderByDesc('period')->limit($limit)->pluck('consumption')->map(fn ($value) => (float) $value)->all();
    }

    /**
     * @param int $meterId
     * @param string $period
     * @return bool
     */
    public function existsAfter(int $meterId, string $period): bool
    {
        return $this->newQuery()->where('room_meter_id', $meterId)->where('period', '>', $period)->exists();
    }

    /**
     * @param array<int, int> $meterIds
     * @param string $period
     * @return Collection
     */
    public function getUpToPeriod(array $meterIds, string $period): Collection
    {
        return $this->newQuery()
            ->whereIn('room_meter_id', $meterIds)
            ->where('period', '<=', $period)
            ->orderByDesc('period')
            ->get()
            ->groupBy('room_meter_id');
    }

    /**
     * @param array<int, int> $meterIds
     * @return Collection
     */
    public function getLatestPeriods(array $meterIds): Collection
    {
        return $this->newQuery()
            ->whereIn('room_meter_id', $meterIds)
            ->selectRaw('room_meter_id, MAX(period) as latest_period')
            ->groupBy('room_meter_id')
            ->pluck('latest_period', 'room_meter_id');
    }

    /**
     * @param array<int, int> $meterIds
     * @param string $period
     * @return Collection
     */
    public function getForMetersInPeriod(array $meterIds, string $period): Collection
    {
        return $this->newQuery()->whereIn('room_meter_id', $meterIds)->where('period', $period)->get()->keyBy('room_meter_id');
    }

    /**
     * Tiêu thụ của kỳ theo phòng và loại đồng hồ (đồng hồ thay giữa kỳ được cộng cả hai đoạn).
     *
     * @param string $period Y-m
     * @param int|null $propertyId
     * @return Collection<int, object{room_id: int, room_name: string, type: string, total: string}>
     */
    public function sumConsumptionByRoom(string $period, ?int $propertyId = null): Collection
    {
        return $this->newQuery()
            ->join('room_meters', 'room_meters.id', '=', 'meter_readings.room_meter_id')
            ->join('rooms', 'rooms.id', '=', 'room_meters.room_id')
            ->where('meter_readings.period', $period)
            ->when($propertyId, fn ($q) => $q->where('rooms.property_id', $propertyId))
            ->selectRaw('rooms.id as room_id, rooms.name as room_name, room_meters.type as type, SUM(meter_readings.consumption) as total')
            ->groupBy('rooms.id', 'rooms.name', 'room_meters.type')
            ->get();
    }
}
