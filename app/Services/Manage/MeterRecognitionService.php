<?php

namespace App\Services\Manage;

use App\Enums\Property\RoomStatus;
use App\Models\RoomMeter;
use App\Repositories\Interfaces\MeterReadingRepositoryInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Gọi service nhận dạng chỉ số (meter-reader/) và áp các luật từ chối: số chữ số phải khớp khai báo của đồng hồ,
 * mọi chữ số đủ độ tin cậy. Kết quả chỉ là số GỢI Ý điền sẵn vào ô nhập, người dùng xác nhận mới thành `reading`.
 */
class MeterRecognitionService
{
    /** Số kỳ trước tối thiểu / tối đa để so sánh mức tiêu thụ bình thường của phòng. */
    const MIN_HISTORY_PERIODS = 3;

    const MAX_HISTORY_PERIODS = 6;

    /** Tiêu thụ vượt bội số này của kỳ cao nhất, hoặc dưới bội số này của kỳ thấp nhất thì cảnh báo. */
    const HIGH_CONSUMPTION_FACTOR = 2.0;

    const LOW_CONSUMPTION_FACTOR = 0.5;

    const DECIMALS = 3;

    /** Hai tầng model ONNX, cũng là danh sách file duy nhất được phép tải về trình duyệt. */
    const MODEL_STAGES = ['counter', 'digits'];

    const NO_BOXES = ['counter' => null, 'digits' => []];

    /** Lý do từ chối do service nhận dạng báo về, kèm lời nhắn cho người chụp. */
    const REJECT_MESSAGES = [
        'no_counter' => 'Không thấy ô số trên ảnh.',
        'multiple_counters' => 'Ảnh có nhiều hơn một ô số.',
        'no_digits' => 'Không nhận ra chữ số nào.',
        'misaligned_digits' => 'Các chữ số không thẳng hàng, có thể chụp bị chéo.',
        'overlapping_digits' => 'Các chữ số bị chồng lên nhau, có thể đồng hồ đang chuyển số.'
    ];

    /**
     * @param MeterReadingRepositoryInterface $readingRepository
     */
    public function __construct(protected MeterReadingRepositoryInterface $readingRepository) {}

    /**
     * @return bool
     */
    public function isConfigured(): bool
    {
        return (bool) config('services.meter_reader.url');
    }

    /**
     * Đọc chỉ số một đồng hồ từ ảnh.
     *
     * @param RoomMeter $meter
     * @param string $period YYYY-MM
     * @param UploadedFile $image
     * @return array{status: bool, message: string, reading: string|null, warnings: array<int, string>, detected: string|null, boxes: array{counter: array<int, float>|null, digits: array<int, array<int, float>>}}
     */
    public function recognize(RoomMeter $meter, string $period, UploadedFile $image): array
    {
        if (!$this->isConfigured()) {
            return $this->failure('Chưa bật nhận dạng ảnh, hãy nhập chỉ số bằng tay.');
        }

        try {
            $response = Http::timeout(config('services.meter_reader.timeout'))
                ->attach('image', $image->getContent(), $image->getClientOriginalName())
                ->post(rtrim(config('services.meter_reader.url'), '/').'/read-meter');
        } catch (ConnectionException $e) {
            Log::warning('Meter reader unreachable: '.$e->getMessage());

            return $this->failure('Dịch vụ nhận dạng không phản hồi, hãy nhập chỉ số bằng tay.');
        }

        if (!$response->successful()) {
            Log::warning('Meter reader error', ['status' => $response->status(), 'detail' => $response->json('detail')]);

            return $this->failure($response->status() === 503
                ? 'Mô hình nhận dạng chưa sẵn sàng, hãy nhập chỉ số bằng tay.'
                : 'Không đọc được ảnh này, hãy chụp lại hoặc nhập tay.');
        }

        return $this->interpret($meter, $period, $response->json() ?? []);
    }

    /**
     * Áp luật từ chối lên kết quả thô của pipeline, dù chạy ở service Python hay ngay trên trình duyệt (cùng định dạng JSON).
     *
     * @param RoomMeter $meter
     * @param string $period YYYY-MM
     * @param array{reject_reason?: string|null, counter?: array{box?: array<int, float>}|null, digits?: array<int, array{digit: int, confidence: float, box?: array<int, float>}>} $result
     * @return array{status: bool, message: string, reading: string|null, warnings: array<int, string>, detected: string|null, boxes: array{counter: array<int, float>|null, digits: array<int, array<int, float>>}}
     */
    public function interpret(RoomMeter $meter, string $period, array $result): array
    {
        $digits = $result['digits'] ?? [];
        $boxes = [
            'counter' => $result['counter']['box'] ?? null,
            'digits' => array_values(array_filter(array_map(fn (array $d) => $d['box'] ?? null, $digits)))
        ];
        $detected = $digits ? implode('', array_map(fn (array $d) => (int) $d['digit'], $digits)) : null;

        $reason = $result['reject_reason'] ?? null;
        if ($reason !== null) {
            return $this->failure((self::REJECT_MESSAGES[$reason] ?? 'Không đọc được ảnh.').' Hãy chụp lại.', $boxes, $detected);
        }

        // Ghi đè detected/boxes cả khi accept() từ chối, để giao diện vẫn vẽ được box và gợi ý số
        return array_merge($this->accept($meter, $period, $digits), ['detected' => $detected, 'boxes' => $boxes]);
    }

    /**
     * Đường dẫn file model ONNX cho chế độ nhận diện trên trình duyệt, null nếu chưa có file.
     *
     * @param string $stage counter|digits
     * @return string|null
     */
    public function modelPath(string $stage): ?string
    {
        if (!in_array($stage, self::MODEL_STAGES, true)) {
            return null;
        }

        $path = rtrim((string) config('services.meter_reader.model_dir'), '/')."/{$stage}.onnx";

        return is_file($path) ? $path : null;
    }

    /**
     * Phiên bản model (thời điểm sửa file mới nhất) gắn vào URL tải, để trình duyệt bỏ bản cache cũ sau khi train lại.
     *
     * @return int
     */
    public function modelVersion(): int
    {
        return max(array_map(fn (string $stage) => ($path = $this->modelPath($stage)) ? (int) filemtime($path) : 0, self::MODEL_STAGES));
    }

    /**
     * Có đủ hai model để trình duyệt tự chạy nhận diện hay không.
     *
     * @return bool
     */
    public function isOnDeviceAvailable(): bool
    {
        foreach (self::MODEL_STAGES as $stage) {
            if ($this->modelPath($stage) === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Luật từ chối bên Laravel: số chữ số khớp khai báo, mọi chữ số đủ tin cậy. Qua hết thì dựng số và cảnh báo hợp lý.
     *
     * @param RoomMeter $meter
     * @param string $period
     * @param array<int, array{digit: int, confidence: float}> $digits
     * @return array{status: bool, message: string, reading: string|null, warnings: array<int, string>}
     */
    private function accept(RoomMeter $meter, string $period, array $digits): array
    {
        $expected = $meter->integer_digits + $meter->decimal_digits;
        if (count($digits) !== $expected) {
            return $this->failure('Đọc được '.count($digits)." chữ số nhưng đồng hồ này có {$expected} chữ số. Hãy chụp lại.");
        }

        $minConfidence = min(array_map(fn (array $d) => (float) $d['confidence'], $digits));
        if ($minConfidence < (float) config('services.meter_reader.min_confidence')) {
            return $this->failure('Có chữ số đọc chưa chắc chắn. Hãy chụp lại cho rõ hơn.');
        }

        $text = implode('', array_map(fn (array $d) => (int) $d['digit'], $digits));
        $reading = $meter->decimal_digits > 0
            ? substr($text, 0, $meter->integer_digits).'.'.substr($text, $meter->integer_digits)
            : $text;

        return [
            'status' => true,
            'message' => 'Đã điền số đọc từ ảnh, hãy đối chiếu với đồng hồ rồi lưu.',
            'reading' => $reading,
            'warnings' => $this->plausibilityWarnings($meter, $period, (float) $reading)
        ];
    }

    /**
     * Cảnh báo (không chặn) khi số đọc có vẻ bất thường so với lịch sử của chính đồng hồ.
     *
     * @param RoomMeter $meter
     * @param string $period
     * @param float $reading
     * @return array<int, string>
     */
    private function plausibilityWarnings(RoomMeter $meter, string $period, float $reading): array
    {
        $previousRow = $this->readingRepository->findLatestBefore($meter->id, $period);
        $previous = (float) ($previousRow ? $previousRow->reading : $meter->initial_reading);
        $consumption = round($reading - $previous, self::DECIMALS);
        $warnings = [];

        if ($consumption < 0) {
            $warnings[] = "Số đọc ({$reading}) nhỏ hơn kỳ trước ({$previous}). Nếu đã thay đồng hồ, hãy khai báo \"Thay đồng hồ\".";
        } elseif ($consumption === 0.0 && $meter->room->status === RoomStatus::Occupied->value) {
            $warnings[] = 'Tiêu thụ bằng 0 nhưng phòng đang có người ở.';
        }

        $history = $this->readingRepository->getRecentConsumptions($meter->id, $period, self::MAX_HISTORY_PERIODS);
        if ($consumption >= 0 && count($history) >= self::MIN_HISTORY_PERIODS) {
            if ($consumption > max($history) * self::HIGH_CONSUMPTION_FACTOR) {
                $warnings[] = "Tiêu thụ {$consumption} cao bất thường so với ".count($history).' kỳ trước (cao nhất '.max($history).').';
            } elseif ($consumption > 0 && $consumption < min($history) * self::LOW_CONSUMPTION_FACTOR) {
                $warnings[] = "Tiêu thụ {$consumption} thấp bất thường so với ".count($history).' kỳ trước (thấp nhất '.min($history).').';
            }
        }

        return $warnings;
    }

    /**
     * @param string $message
     * @param array{counter: array<int, float>|null, digits: array<int, array<int, float>>} $boxes Toạ độ để giao diện camera vẽ đè, kể cả khi từ chối
     * @param string|null $detected Chuỗi chữ số model thấy được (chưa qua luật), để người dùng tự sửa khi bị từ chối
     * @return array{status: bool, message: string, reading: null, warnings: array<int, string>, detected: string|null, boxes: array{counter: array<int, float>|null, digits: array<int, array<int, float>>}}
     */
    private function failure(string $message, array $boxes = self::NO_BOXES, ?string $detected = null): array
    {
        return ['status' => false, 'message' => $message, 'reading' => null, 'warnings' => [], 'detected' => $detected, 'boxes' => $boxes];
    }
}
