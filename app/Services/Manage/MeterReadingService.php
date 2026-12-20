<?php

namespace App\Services\Manage;

use App\Enums\Contract\ContractDocumentStatus;
use App\Enums\Meter\MeterType;
use App\Exceptions\BusinessException;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\MeterReading;
use App\Models\Room;
use App\Models\RoomMeter;
use App\Models\User;
use App\Repositories\Interfaces\InvoiceRepositoryInterface;
use App\Repositories\Interfaces\MeterReadingRepositoryInterface;
use App\Repositories\Interfaces\RoomMeterRepositoryInterface;
use App\Repositories\Interfaces\RoomRepositoryInterface;
use App\Services\BaseService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Chốt chỉ số điện / nước theo kỳ (tháng). Mỗi đồng hồ một dòng mỗi kỳ, chỉ số phải khớp số chữ số khai báo,
 * không nhỏ hơn kỳ trước (đồng hồ quay về 0 thì phải khai báo "thay đồng hồ"), và chỉ sửa được kỳ mới nhất của đồng hồ.
 */
class MeterReadingService extends BaseService
{
    /** Chỉ số lưu 3 chữ số thập phân, so sánh bằng số nguyên "phần nghìn" để tránh sai số float. */
    const SCALE = 1000;

    const MAX_DECIMAL_DIGITS = 3;

    /** Từ ngày này trở xuống của tháng thì mặc định chốt kỳ tháng trước (chốt số thường làm vào đầu tháng sau). */
    const PREVIOUS_PERIOD_UNTIL_DAY = 10;

    /** Số kỳ gần nhất dùng tính mức tiêu thụ trung bình để cảnh báo số bất thường ngay khi nhập. */
    const AVERAGE_PERIODS = 3;

    /** Lý do khóa một đồng hồ trong bảng chốt số. */
    const LOCK_NEXT_PERIOD = 'next_period';

    const LOCK_BILLED = 'billed';

    /**
     * @param MeterReading $model
     * @param MeterReadingRepositoryInterface $readingRepository
     * @param RoomRepositoryInterface $roomRepository
     * @param InvoiceRepositoryInterface $invoiceRepository
     * @param RoomMeterRepositoryInterface $meterRepository
     * @param InvoiceService $invoiceService
     */
    public function __construct(
        MeterReading $model,
        protected MeterReadingRepositoryInterface $readingRepository,
        protected RoomRepositoryInterface $roomRepository,
        protected InvoiceRepositoryInterface $invoiceRepository,
        protected RoomMeterRepositoryInterface $meterRepository,
        protected InvoiceService $invoiceService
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
     * Bảng thu tiền của kỳ: mỗi phòng kèm hợp đồng, phiếu thu kỳ đó (nếu có) và các đồng hồ điện nước.
     *
     * @param string $period YYYY-MM
     * @return array<int, array{room: Room, contract: Contract|null, owner: string|null, hasApprovedDocument: bool, invoice: Invoice|null, meters: array<int, array>}>
     */
    public function getSheet(string $period): array
    {
        $rooms = $this->roomRepository->getForReadingSheet($period);
        $meterIds = $rooms->flatMap(fn (Room $room) => $room->meters->pluck('id'))->all();
        $readings = $this->readingRepository->getUpToPeriod($meterIds, $period);
        $latestPeriods = $this->readingRepository->getLatestPeriods($meterIds);
        $paidRoomIds = $this->invoiceRepository->getPaidRoomIds($period);
        $invoicesByRoom = $this->invoiceRepository->getActiveByPeriodKeyedByRoom($period);

        return $rooms->map(function (Room $room) use ($readings, $latestPeriods, $period, $paidRoomIds, $invoicesByRoom) {
            $contract = $room->contracts->sortByDesc('start_date')->first();
            $invoice = $invoicesByRoom->get($room->id);
            $hasApprovedDocument = $contract?->document?->status === ContractDocumentStatus::Approved->value;

            return [
                'room' => $room,
                'contract' => $contract,
                'owner' => $contract?->contractTenants->first()?->tenant?->full_name,
                'hasApprovedDocument' => $hasApprovedDocument,
                'invoice' => $invoice,
                'meters' => $room->meters->map(function (RoomMeter $meter) use ($readings, $latestPeriods, $period, $paidRoomIds, $room) {
                    $history = $readings->get($meter->id, collect());
                    $current = $history->firstWhere('period', $period);
                    $previous = $history->first(fn (MeterReading $r) => $r->period < $period);

                    $recent = $history->filter(fn (MeterReading $r) => $r->period < $period)->take(self::AVERAGE_PERIODS);
                    $nextLocked = ($latestPeriods->get($meter->id) ?? $period) > $period;
                    $paid = in_array($room->id, $paidRoomIds, true);

                    return [
                        'meter' => $meter,
                        'type' => MeterType::from($meter->type),
                        'previous' => $previous ? $previous->reading : (float) $meter->initial_reading,
                        'average' => $recent->isEmpty() ? null : round($recent->avg('consumption'), 1),
                        'reading' => $current,
                        // Chỉ khóa khi đã sang kỳ sau hoặc phiếu thu kỳ này đã có thanh toán.
                        'locked' => $nextLocked || $paid,
                        'lock_reason' => $paid ? self::LOCK_BILLED : ($nextLocked ? self::LOCK_NEXT_PERIOD : null)
                    ];
                })->all()
            ];
        })->all();
    }

    /**
     * Chốt số nhiều đồng hồ của một kỳ trong một lần lưu. Lưu xong tự đồng bộ (tạo / tính lại) phiếu thu và QR cho các phòng đã chốt đủ.
     *
     * @param string $period YYYY-MM
     * @param array<int|string, array{value?: mixed, image?: UploadedFile|null, suggested?: mixed}> $entries Khóa là id đồng hồ
     * @param User $actor
     * @return array{status: bool, message: string, saved: int, errors: array<int, string>, readings: array<int, MeterReading>, invoices: array<int, Invoice>}
     */
    public function recordForPeriod(string $period, array $entries, User $actor): array
    {
        $saved = 0;
        $errors = [];
        $savedReadings = [];
        $touchedRoomIds = [];

        foreach ($entries as $meterId => $entry) {
            $value = $entry['value'] ?? null;
            if ($value === null || $value === '') {
                continue;
            }

            $meter = $this->meterRepository->find((int) $meterId);
            if (!$meter) {
                continue;
            }

            try {
                DB::beginTransaction();
                $reading = $this->saveReading($meter, $period, (string) $value, $entry['image'] ?? null, $actor, $entry['suggested'] ?? null);
                DB::commit();
                $saved++;
                $savedReadings[$meter->id] = $reading;
                $touchedRoomIds[$meter->room_id] = true;
            } catch (BusinessException $e) {
                DB::rollBack();
                $errors[$meter->id] = 'Phòng '.$meter->room->name.': '.$e->getMessage();
            } catch (\Exception $e) {
                DB::rollBack();
                Log::error('Record meter reading error: '.$e->getMessage());
                $errors[$meter->id] = 'Phòng '.$meter->room->name.': có lỗi xảy ra khi chốt chỉ số.';
            }
        }

        // Phòng đã chốt đủ điện nước (và có HĐ đã duyệt) sẽ tự tạo hoặc tự tính lại phiếu thu + mã QR
        $syncedInvoices = [];
        foreach (array_keys($touchedRoomIds) as $roomId) {
            $invoice = $this->invoiceService->syncAfterReadings((int) $roomId, $period, $actor);
            if ($invoice) {
                $syncedInvoices[(int) $roomId] = $invoice;
            }
        }

        $label = $this->periodLabel($period);
        if ($saved === 0 && !$errors) {
            return ['status' => false, 'message' => 'Chưa nhập chỉ số nào.', 'saved' => 0, 'errors' => [], 'readings' => [], 'invoices' => []];
        }

        $invoiceNote = count($syncedInvoices) > 0 ? ', đã cập nhật '.count($syncedInvoices).' phiếu thu' : '';

        return [
            'status' => $saved > 0,
            'message' => $saved > 0 ? "Đã lưu {$saved} chỉ số kỳ {$label}{$invoiceNote}." : 'Không lưu được chỉ số nào.',
            'saved' => $saved,
            'errors' => $errors,
            'readings' => $savedReadings,
            'invoices' => $syncedInvoices
        ];
    }

    /**
     * Ghi (hoặc sửa) chỉ số một đồng hồ trong kỳ. Gọi trong transaction của người gọi.
     *
     * @param RoomMeter $meter
     * @param string $period YYYY-MM
     * @param string $value
     * @param UploadedFile|null $image
     * @param User $actor
     * @param string|null $suggested Số mô hình đọc từ ảnh, chỉ lưu để đối chiếu, không ảnh hưởng `reading`
     * @return MeterReading
     *
     * @throws BusinessException
     */
    public function saveReading(RoomMeter $meter, string $period, string $value, ?UploadedFile $image, User $actor, ?string $suggested = null): MeterReading
    {
        $label = MeterType::from($meter->type)->label();

        if ($period > now()->format(MeterReading::PERIOD_FORMAT)) {
            throw new BusinessException('Không chốt số cho kỳ ở tương lai.', 'future_period');
        }
        if ($period < $meter->installed_at->format(MeterReading::PERIOD_FORMAT)) {
            throw new BusinessException("Đồng hồ {$label} mới lắp từ ".$meter->installed_at->format('m/Y').', không chốt số cho kỳ trước đó.', 'before_installed');
        }
        if ($this->invoiceRepository->existsPaidForRoom($meter->room_id, $period)) {
            throw new BusinessException('Phiếu thu kỳ '.$this->periodLabel($period).' đã có thanh toán, không sửa chỉ số nữa. Hủy biên lai trước nếu cần sửa.', 'period_billed');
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

        if ($suggested !== null && $suggested !== '') {
            $data['suggested_reading'] = $this->fromMilli($this->toMilli($suggested));
        }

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
