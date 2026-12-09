<?php

namespace App\Services\Manage;

use App\Enums\Meter\MeterType;
use App\Exceptions\BusinessException;
use App\Models\MeterReading;
use App\Models\Room;
use App\Models\RoomMeter;
use App\Models\User;
use App\Repositories\Interfaces\InvoiceRepositoryInterface;
use App\Repositories\Interfaces\MeterReadingRepositoryInterface;
use App\Repositories\Interfaces\RoomRepositoryInterface;
use App\Services\BaseService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Chốt chỉ số điện / nước theo kỳ (tháng). Mỗi đồng hồ một dòng mỗi kỳ; chỉ số phải khớp số chữ số khai báo,
 * không nhỏ hơn kỳ trước (đồng hồ quay về 0 thì phải khai báo "thay đồng hồ"), và chỉ sửa được kỳ mới nhất của đồng hồ.
 */
class MeterReadingService extends BaseService
{
    /** Chỉ số lưu 3 chữ số thập phân; so sánh bằng số nguyên "phần nghìn" để tránh sai số float. */
    const SCALE = 1000;

    const MAX_DECIMAL_DIGITS = 3;

    /** Từ ngày này trở xuống của tháng thì mặc định chốt kỳ tháng trước (chốt số thường làm vào đầu tháng sau). */
    const PREVIOUS_PERIOD_UNTIL_DAY = 10;

    /**
     * @param MeterReading $model
     * @param MeterReadingRepositoryInterface $readingRepository
     * @param RoomRepositoryInterface $roomRepository
     * @param InvoiceRepositoryInterface $invoiceRepository
     */
    public function __construct(
        MeterReading $model,
        protected MeterReadingRepositoryInterface $readingRepository,
        protected RoomRepositoryInterface $roomRepository,
        protected InvoiceRepositoryInterface $invoiceRepository
    ) {
        parent::__construct($model);
    }

    /**
     * Kỳ mặc định khi mở trang chốt số.
     *
     * @return string YYYY-MM
     */
    public function defaultPeriod(): string
    {
        $today = now();

        return ($today->day <= self::PREVIOUS_PERIOD_UNTIL_DAY ? $today->copy()->subMonthNoOverflow() : $today)->format(MeterReading::PERIOD_FORMAT);
    }

    /**
     * Bảng chốt số của kỳ: mỗi phòng một khối, mỗi đồng hồ kèm chỉ số kỳ trước và chỉ số đã chốt (nếu có).
     *
     * @param string $period YYYY-MM
     * @return array<int, array{room: Room, owner: string|null, meters: array<int, array>}>
     */
    public function getSheet(string $period): array
    {
        $rooms = $this->roomRepository->getForReadingSheet($period);
        $meterIds = $rooms->flatMap(fn (Room $room) => $room->meters->pluck('id'))->all();
        $readings = $this->readingRepository->getUpToPeriod($meterIds, $period);
        $latestPeriods = $this->readingRepository->getLatestPeriods($meterIds);
        $billedRoomIds = $this->invoiceRepository->getBilledRoomIds($period);

        return $rooms->map(function (Room $room) use ($readings, $latestPeriods, $period, $billedRoomIds) {
            $contract = $room->contracts->sortByDesc('start_date')->first();

            return [
                'room' => $room,
                'owner' => $contract?->contractTenants->first()?->tenant?->full_name,
                'meters' => $room->meters->map(function (RoomMeter $meter) use ($readings, $latestPeriods, $period, $billedRoomIds, $room) {
                    $history = $readings->get($meter->id, collect());
                    $current = $history->firstWhere('period', $period);
                    $previous = $history->first(fn (MeterReading $r) => $r->period < $period);

                    return [
                        'meter' => $meter,
                        'type' => MeterType::from($meter->type),
                        'previous' => $previous ? $previous->reading : (float) $meter->initial_reading,
                        'reading' => $current,
                        // Đã có kỳ sau thì khóa để "chỉ số kỳ trước" của kỳ sau không lệch; đã phát hành hóa đơn kỳ này cũng khóa.
                        'locked' => ($latestPeriods->get($meter->id) ?? $period) > $period || in_array($room->id, $billedRoomIds, true)
                    ];
                })->all()
            ];
        })->all();
    }

    /**
     * Chốt số các đồng hồ của một phòng trong một kỳ; dòng bỏ trống thì bỏ qua.
     *
     * @param Room $room
     * @param string $period YYYY-MM
     * @param array<int|string, array{value?: mixed, image?: UploadedFile|null}> $entries Khóa là id đồng hồ
     * @param User $actor
     * @return array{status: bool, message: string}
     */
    public function recordForRoom(Room $room, string $period, array $entries, User $actor): array
    {
        try {
            DB::beginTransaction();

            $meters = $room->meters()->get()->keyBy('id');
            $saved = 0;

            foreach ($entries as $meterId => $entry) {
                $value = $entry['value'] ?? null;
                if ($value === null || $value === '') {
                    continue;
                }

                $meter = $meters->get((int) $meterId);
                if (!$meter) {
                    throw new BusinessException('Đồng hồ không thuộc phòng này.', 'meter_not_in_room');
                }

                $this->saveReading($meter, $period, (string) $value, $entry['image'] ?? null, $actor);
                $saved++;
            }

            if ($saved === 0) {
                throw new BusinessException('Chưa nhập chỉ số nào.', 'nothing_to_save');
            }

            DB::commit();

            return ['status' => true, 'message' => "Đã chốt {$saved} chỉ số phòng {$room->name} kỳ ".$this->periodLabel($period).'.'];
        } catch (BusinessException $e) {
            DB::rollBack();

            return ['status' => false, 'message' => $e->getMessage()];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Record meter readings error: '.$e->getMessage());

            return ['status' => false, 'message' => 'Có lỗi xảy ra khi chốt chỉ số.'];
        }
    }

    /**
     * Ghi (hoặc sửa) chỉ số một đồng hồ trong kỳ. Gọi trong transaction của người gọi.
     *
     * @param RoomMeter $meter
     * @param string $period YYYY-MM
     * @param string $value
     * @param UploadedFile|null $image
     * @param User $actor
     * @return MeterReading
     *
     * @throws BusinessException
     */
    public function saveReading(RoomMeter $meter, string $period, string $value, ?UploadedFile $image, User $actor): MeterReading
    {
        $label = MeterType::from($meter->type)->label();

        if ($period > now()->format(MeterReading::PERIOD_FORMAT)) {
            throw new BusinessException('Không chốt số cho kỳ ở tương lai.', 'future_period');
        }
        if ($period < $meter->installed_at->format(MeterReading::PERIOD_FORMAT)) {
            throw new BusinessException("Đồng hồ {$label} mới lắp từ ".$meter->installed_at->format('m/Y').', không chốt số cho kỳ trước đó.', 'before_installed');
        }
        if ($this->invoiceRepository->existsBilledForRoom($meter->room_id, $period)) {
            throw new BusinessException('Kỳ '.$this->periodLabel($period).' đã phát hành hóa đơn, không sửa chỉ số nữa. Hủy hóa đơn trước nếu cần sửa.', 'period_billed');
        }
        if ($this->readingRepository->existsAfter($meter->id, $period)) {
            throw new BusinessException("Đồng hồ {$label} đã có chỉ số của kỳ sau, chỉ sửa được kỳ mới nhất.", 'not_latest_period');
        }

        $reading = $this->toMilli($value);
        $this->assertFitsDigits($meter, $reading, $label);

        $previousRow = $this->readingRepository->findLatestBefore($meter->id, $period);
        $previous = $this->toMilli((string) ($previousRow ? $previousRow->reading : $meter->initial_reading));

        if ($reading < $previous) {
            throw new BusinessException("Chỉ số {$label} ({$this->fromMilli($reading)}) nhỏ hơn kỳ trước ({$this->fromMilli($previous)}). Nếu đã thay đồng hồ, hãy khai báo \"Thay đồng hồ\" ở chi tiết phòng.", 'reading_decreased');
        }

        $data = [
            'previous_reading' => $this->fromMilli($previous),
            'reading' => $this->fromMilli($reading),
            'consumption' => $this->fromMilli($reading - $previous),
            'created_by' => $actor->id
        ];

        $existing = $this->readingRepository->findByMeterPeriod($meter->id, $period);

        if ($image) {
            $data['image_path'] = $image->store("meter-readings/{$meter->room_id}");
            if ($existing?->image_path) {
                Storage::disk()->delete($existing->image_path);
            }
        }

        if ($existing) {
            $this->readingRepository->update($existing, $data);

            return $existing;
        }

        return $this->readingRepository->create($data + ['room_meter_id' => $meter->id, 'period' => $period]);
    }

    /**
     * Đường dẫn ảnh bằng chứng nếu file còn tồn tại.
     *
     * @param MeterReading $reading
     * @return string|null
     */
    public function imagePath(MeterReading $reading): ?string
    {
        return $reading->image_path && Storage::disk()->exists($reading->image_path) ? $reading->image_path : null;
    }

    /**
     * @param string $period YYYY-MM
     * @return string MM/YYYY
     */
    public function periodLabel(string $period): string
    {
        return MeterReading::periodStart($period)->format('m/Y');
    }

    /**
     * Chỉ số phải nhỏ hơn 10^số chữ số nguyên và không có nhiều chữ số thập phân hơn khai báo.
     *
     * @param RoomMeter $meter
     * @param int $milli
     * @param string $label
     * @return void
     *
     * @throws BusinessException
     */
    private function assertFitsDigits(RoomMeter $meter, int $milli, string $label): void
    {
        if ($milli >= (10 ** $meter->integer_digits) * self::SCALE) {
            throw new BusinessException("Chỉ số {$label} vượt quá {$meter->integer_digits} chữ số nguyên của đồng hồ.", 'too_many_integer_digits');
        }

        if ($milli % (10 ** (self::MAX_DECIMAL_DIGITS - $meter->decimal_digits)) !== 0) {
            throw new BusinessException("Đồng hồ {$label} chỉ có {$meter->decimal_digits} chữ số thập phân.", 'too_many_decimal_digits');
        }
    }

    /**
     * @param string $value
     * @return int
     */
    private function toMilli(string $value): int
    {
        return (int) round((float) $value * self::SCALE);
    }

    /**
     * @param int $milli
     * @return string
     */
    private function fromMilli(int $milli): string
    {
        return number_format($milli / self::SCALE, self::MAX_DECIMAL_DIGITS, '.', '');
    }
}
