<?php

namespace App\Repositories\Interfaces;

use App\Models\MeterReading;
use Illuminate\Support\Collection;

interface MeterReadingRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * @param int $meterId
     * @param string $period
     * @return MeterReading|null
     */
    public function findByMeterPeriod(int $meterId, string $period): ?MeterReading;

    /**
     * Chỉ số của kỳ gần nhất trước kỳ đã cho.
     *
     * @param int $meterId
     * @param string $period
     * @return MeterReading|null
     */
    public function findLatestBefore(int $meterId, string $period): ?MeterReading;

    /**
     * Tiêu thụ của các kỳ gần nhất trước kỳ đã cho (kỳ mới nhất trước).
     *
     * @param int $meterId
     * @param string $period
     * @param int $limit
     * @return array<int, float>
     */
    public function getRecentConsumptions(int $meterId, string $period, int $limit): array;

    /**
     * Có chỉ số của kỳ sau kỳ đã cho không.
     *
     * @param int $meterId
     * @param string $period
     * @return bool
     */
    public function existsAfter(int $meterId, string $period): bool;

    /**
     * Mọi chỉ số tới hết kỳ đã cho của các đồng hồ, gom theo đồng hồ (kỳ mới nhất trước).
     *
     * @param array<int, int> $meterIds
     * @param string $period
     * @return Collection<int, Collection<int, MeterReading>>
     */
    public function getUpToPeriod(array $meterIds, string $period): Collection;

    /**
     * Kỳ mới nhất đã chốt của từng đồng hồ: [meter_id => period].
     *
     * @param array<int, int> $meterIds
     * @return Collection<int, string>
     */
    public function getLatestPeriods(array $meterIds): Collection;

    /**
     * Chỉ số của kỳ cho các đồng hồ, khóa theo id đồng hồ.
     *
     * @param array<int, int> $meterIds
     * @param string $period
     * @return Collection<int, MeterReading>
     */
    public function getForMetersInPeriod(array $meterIds, string $period): Collection;

    /**
     * Tiêu thụ của kỳ theo phòng và loại đồng hồ (đồng hồ thay giữa kỳ được cộng cả hai đoạn).
     *
     * @param string $period Y-m
     * @param int|null $propertyId
     * @return Collection<int, object{room_id: int, room_name: string, type: string, total: string}>
     */
    public function sumConsumptionByRoom(string $period, ?int $propertyId = null): Collection;
}
