<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\MeterReading;
use App\Models\RoomMeter;
use App\Services\Manage\MeterReadingService;
use App\Services\Manage\MeterRecognitionService;
use App\Services\Manage\PaymentAccountService;
use App\Services\Manage\SepayService;
use App\Validators\Manage\MeterReadingValidator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MeterReadingController extends Controller
{
    /** Model chỉ đổi khi train lại, nên cho trình duyệt giữ 7 ngày. URL có `v` = thời điểm sửa file nên train lại là tải bản mới. */
    const MODEL_CACHE_SECONDS = 604800;

    /**
     * @param MeterReadingService $readingService
     * @param MeterReadingValidator $readingValidator
     * @param MeterRecognitionService $recognitionService
     * @param PaymentAccountService $paymentAccountService
     * @param SepayService $sepayService
     */
    public function __construct(
        protected MeterReadingService $readingService,
        protected MeterReadingValidator $readingValidator,
        protected MeterRecognitionService $recognitionService,
        protected PaymentAccountService $paymentAccountService,
        protected SepayService $sepayService
    ) {}

    /**
     * Bảng thu tiền hợp nhất của một kỳ (chốt chỉ số, tự tạo phiếu thu + QR, xác nhận đã thu).
     *
     * @param Request $request
     * @return View
     */
    public function index(Request $request)
    {
        $input = $request->only(['period']);
        $period = $input['period'] ?? $this->readingService->defaultPeriod();
        if ($this->readingValidator->periodValidator(['period' => $period])->fails()) {
            $period = $this->readingService->defaultPeriod();
        }

        $sheet = $this->readingService->getSheet($period);
        $periodStart = MeterReading::periodStart($period);

        return view('manage.meter-readings.index', [
            'period' => $period,
            'sheet' => $sheet,
            'previousPeriod' => $periodStart->copy()->subMonthNoOverflow()->format(MeterReading::PERIOD_FORMAT),
            'nextPeriod' => $periodStart->copy()->addMonthNoOverflow()->format(MeterReading::PERIOD_FORMAT),
            'currentPeriod' => now()->format(MeterReading::PERIOD_FORMAT),
            'recognitionEnabled' => $this->recognitionService->isConfigured(),
            'onDeviceEnabled' => $this->recognitionService->isOnDeviceAvailable(),
            'modelVersion' => $this->recognitionService->modelVersion(),
            'hasPaymentAccount' => (bool) $this->paymentAccountService->getAccount(),
            'sepayEnabled' => $this->sepayService->isEnabled(),
            'sepaySyncEnabled' => $this->sepayService->isConfigured()
        ]);
    }

    /**
     * Lưu các chỉ số vừa nhập của cả kỳ (hỗ trợ cả AJAX JSON từng phòng / hàng loạt và submit form truyền thống).
     *
     * @param Request $request
     * @return RedirectResponse|JsonResponse
     */
    public function store(Request $request)
    {
        $data = $request->only(['period', 'readings']);
        $back = redirect()->route('manage.meter-readings.index', ['period' => $data['period'] ?? null]);

        // 1. Validate dữ liệu
        $validator = $this->readingValidator->storeValidator($data);
        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'status' => false,
                    'message' => $validator->errors()->first(),
                    'saved' => 0,
                    'errors' => $this->mapValidationErrors($validator->errors()->toArray()),
                    'readings' => []
                ], 422);
            }

            return $back->withErrors($validator)->withInput($request->except('readings.*.image'));
        }

        // 2. Gọi Service xử lý
        $result = $this->readingService->recordForPeriod($data['period'], $data['readings'], $request->user());

        // 3. Phản hồi JSON cho lưu nhanh không tải lại trang (kèm phiếu thu vừa tự sinh / cập nhật)
        if ($request->expectsJson()) {
            return response()->json([
                'status' => $result['status'],
                'message' => $result['message'],
                'saved' => $result['saved'],
                'errors' => $result['errors'],
                'readings' => collect($result['readings'])->mapWithKeys(fn (MeterReading $reading) => [
                    $reading->room_meter_id => [
                        'reading' => $reading->reading,
                        'consumption' => $reading->consumption,
                        'image_url' => $reading->image_path ? route('manage.meter-readings.image', $reading) : null
                    ]
                ])->all(),
                'invoices' => collect($result['invoices'])->mapWithKeys(fn (Invoice $invoice) => [
                    $invoice->room_id => [
                        'id' => $invoice->id,
                        'code' => $invoice->code,
                        'status' => $invoice->status,
                        'total' => $invoice->total,
                        'paid_amount' => $invoice->paid_amount,
                        'remaining' => $invoice->remaining(),
                        'due_date' => $invoice->due_date->format('d/m'),
                        'show_url' => route('manage.invoices.show', $invoice),
                        'pdf_url' => route('manage.invoices.pdf', $invoice),
                        'pay_url' => route('manage.invoices.payments.store', $invoice),
                        'verify_url' => route('manage.invoices.verify-payment', $invoice)
                    ]
                ])->all()
            ]);
        }

        // 4. Phản hồi redirect cho submit form thường
        if ($result['errors']) {
            $failed = array_intersect_key($data['readings'], $result['errors']);
            $errors = collect($result['errors'])->mapWithKeys(fn ($message, $meterId) => ["readings.{$meterId}.value" => $message])->all();
            $back->withErrors($errors)->withInput(['readings' => collect($failed)->map(fn ($entry) => collect($entry)->except('image')->all())->all()]);
        }

        if ($result['saved'] > 0) {
            $back->with('success', $result['message']);
        } elseif (!$result['errors']) {
            $back->with('error', $result['message']);
        }

        return $back;
    }

    /**
     * Đưa key lỗi validator (`readings.{id}.value|image`) về map theo id đồng hồ cho giao diện AJAX.
     *
     * @param array<string, array<int, string>> $bag
     * @return array<int, string>
     */
    private function mapValidationErrors(array $bag): array
    {
        $mapped = [];
        foreach ($bag as $key => $messages) {
            if (preg_match('/^readings\.(\d+)\./', $key, $matches)) {
                $mapped[(int) $matches[1]] = $messages[0];
            }
        }

        return $mapped;
    }

    /**
     * Đọc chỉ số một đồng hồ từ ảnh vừa chụp. Chỉ trả số gợi ý, không lưu gì.
     *
     * @param Request $request
     * @param RoomMeter $meter
     * @return JsonResponse
     */
    public function recognize(Request $request, RoomMeter $meter)
    {
        $data = $request->only(['period', 'image']);

        // 1. Validate dữ liệu
        $validator = $this->readingValidator->recognizeValidator($data);
        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()->first(), 'reading' => null, 'warnings' => []], 422);
        }

        // 2. Gọi Service xử lý
        $result = $this->recognitionService->recognize($meter, $data['period'], $data['image']);

        // 3. Phản hồi
        return response()->json($result);
    }

    /**
     * Áp luật từ chối lên kết quả model chạy ngay trên trình duyệt. Chỉ trả số gợi ý, không lưu gì.
     *
     * @param Request $request
     * @param RoomMeter $meter
     * @return JsonResponse
     */
    public function interpret(Request $request, RoomMeter $meter)
    {
        $data = $request->only(['period', 'reject_reason', 'counter', 'digits']);

        // 1. Validate dữ liệu
        $validator = $this->readingValidator->interpretValidator($data);
        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()->first(), 'reading' => null, 'warnings' => []], 422);
        }

        // 2. Gọi Service xử lý
        $result = $this->recognitionService->interpret($meter, $data['period'], $data);

        // 3. Phản hồi
        return response()->json($result);
    }

    /**
     * File model ONNX cho chế độ nhận diện trên trình duyệt (chỉ chủ nhà, cache lâu để điện thoại chỉ tải một lần).
     *
     * @param string $stage counter|digits
     * @return BinaryFileResponse
     */
    public function model(string $stage)
    {
        $path = $this->recognitionService->modelPath($stage);
        abort_if($path === null, 404);

        return response()->file($path, [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'private, max-age='.self::MODEL_CACHE_SECONDS
        ]);
    }

    /**
     * Ảnh bằng chứng của một lần chốt số (disk private, chỉ chủ nhà xem).
     *
     * @param MeterReading $reading
     * @return StreamedResponse
     */
    public function image(MeterReading $reading)
    {
        $path = $this->readingService->imagePath($reading);
        abort_if($path === null, 404);

        return Storage::disk()->response($path, null, ['Cache-Control' => 'private, no-store']);
    }
}
