<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Services\Manage\MeterReadingService;
use App\Services\Manage\PropertyService;
use App\Services\Manage\ReportService;
use App\Validators\Manage\ReportValidator;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    const CSV_BOM = "\xEF\xBB\xBF";

    /**
     * @param ReportService $reportService
     * @param PropertyService $propertyService
     * @param MeterReadingService $readingService
     * @param ReportValidator $reportValidator
     */
    public function __construct(
        protected ReportService $reportService,
        protected PropertyService $propertyService,
        protected MeterReadingService $readingService,
        protected ReportValidator $reportValidator
    ) {}

    /**
     * Báo cáo doanh thu, lấp đầy, tiêu thụ điện nước.
     *
     * @param Request $request
     * @return View
     */
    public function index(Request $request)
    {
        $filters = $this->filters($request);

        return view('manage.reports.index', [
            'filters' => $filters,
            'properties' => $this->propertyService->getList(),
            'revenue' => $this->reportService->getRevenue($filters['year'], $filters['property_id']),
            'occupancy' => $this->reportService->getOccupancy($filters['property_id']),
            'consumption' => $this->reportService->getConsumption($filters['period'], $filters['property_id'])
        ]);
    }

    /**
     * Xuất doanh thu theo tháng (CSV UTF-8 có BOM, Excel mở trực tiếp).
     *
     * @param Request $request
     * @return StreamedResponse
     */
    public function exportRevenue(Request $request)
    {
        $filters = $this->filters($request);
        $rows = $this->reportService->exportRevenueRows($filters['year'], $filters['property_id']);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, self::CSV_BOM);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, 'doanh-thu-'.$filters['year'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Bộ lọc hợp lệ (giá trị sai thì về mặc định: năm nay, kỳ chốt số mặc định, mọi khu).
     *
     * @param Request $request
     * @return array{year: int, period: string, property_id: int|null}
     */
    private function filters(Request $request): array
    {
        $input = $request->only(['year', 'period', 'property_id']);
        $input['year'] = $input['year'] ?? Carbon::now('Asia/Ho_Chi_Minh')->year;
        $input['period'] = $input['period'] ?? $this->readingService->defaultPeriod();

        $errors = $this->reportValidator->filterValidator($input)->errors();
        $year = $errors->has('year') ? Carbon::now('Asia/Ho_Chi_Minh')->year : (int) $input['year'];
        $period = $errors->has('period') ? $this->readingService->defaultPeriod() : $input['period'];
        $propertyId = !$errors->has('property_id') && !empty($input['property_id']) ? (int) $input['property_id'] : null;

        if ($propertyId && !$this->propertyService->getList()->contains('id', $propertyId)) {
            $propertyId = null;
        }

        return ['year' => $year, 'period' => $period, 'property_id' => $propertyId];
    }
}
