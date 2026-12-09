<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\MeterReading;
use App\Models\Room;
use App\Services\Manage\MeterReadingService;
use App\Validators\Manage\MeterReadingValidator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MeterReadingController extends Controller
{
    /**
     * @param MeterReadingService $readingService
     * @param MeterReadingValidator $readingValidator
     */
    public function __construct(
        protected MeterReadingService $readingService,
        protected MeterReadingValidator $readingValidator
    ) {}

    /**
     * Bảng chốt số của một kỳ (mặc định kỳ gần nhất cần chốt).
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
            'currentPeriod' => now()->format(MeterReading::PERIOD_FORMAT)
        ]);
    }

    /**
     * Chốt số các đồng hồ của một phòng.
     *
     * @param Request $request
     * @param Room $room
     * @return RedirectResponse
     */
    public function store(Request $request, Room $room)
    {
        $data = $request->only(['period', 'readings']);
        $back = route('manage.meter-readings.index', ['period' => $data['period'] ?? null]).'#room-'.$room->id;

        // 1. Validate dữ liệu
        $validator = $this->readingValidator->storeValidator($data);
        if ($validator->fails()) {
            return redirect($back)->withErrors($validator)->withInput($request->except('readings.*.image'));
        }

        // 2. Gọi Service xử lý
        $result = $this->readingService->recordForRoom($room, $data['period'], $data['readings'], $request->user());

        // 3. Phản hồi
        return redirect($back)->with($result['status'] ? 'success' : 'error', $result['message']);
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
