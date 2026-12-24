<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Services\Manage\DebtService;
use App\Services\Manage\PropertyService;
use App\Services\Manage\ReportService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    const CSV_BOM = "\xEF\xBB\xBF";

    /**
     * @param ReportService $reportService
     * @param PropertyService $propertyService
     * @param DebtService $debtService
     */
    public function __construct(
        protected ReportService $reportService,
        protected PropertyService $propertyService,
        protected DebtService $debtService
    ) {}

    /**
     * Trang Báo cáo & Phân tích hiệu suất tòa nhà (kinh tế khai thác, cơ cấu doanh thu, biến động khách, so sánh theo khu).
     *
     * @param Request $request
     * @return View
     */
    public function index(Request $request): View
    {
        // 1. Chuẩn hóa bộ lọc năm, tháng, kỳ và khu trọ
        $filters = $this->reportService->resolveFilters($request->only(['year', 'month', 'period', 'property_id']));
        $propertyId = $filters['property_id'];

        // 2. Tính toán các chỉ số quản trị tài sản và dòng tiền
        $portfolio = $this->reportService->getPortfolioEconomics($propertyId);
        $debt = $this->debtService->getOverview($propertyId);
        $debtByProperty = $debt['rows']
            ->groupBy(fn ($row) => $row['room']->property_id)
            ->map(fn ($group) => (int) $group->sum('remaining'))
            ->all();

        return view('manage.reports.index', [
            'filters' => $filters,
            'properties' => $this->propertyService->getList(),
            'portfolio' => $portfolio,
            'revenue' => $this->reportService->getRevenue($filters['year'], $propertyId),
            'revenueBreakdown' => $this->reportService->getRevenueBreakdown($filters['year'], $filters['month'], $propertyId),
            'turnover' => $this->reportService->getTurnover($filters['year'], $propertyId),
            'propertyMatrix' => $this->reportService->getPropertyPerformance($filters['year'], $filters['month'], $portfolio, $debtByProperty),
            'consumption' => $this->reportService->getConsumption($filters['period'], $propertyId)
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
        $filters = $this->reportService->resolveFilters($request->only(['year', 'month', 'period', 'property_id']));
        $rows = $this->reportService->exportRevenueRows($filters['year'], $filters['month'], $filters['property_id']);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, self::CSV_BOM);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, 'doanh-thu-'.($filters['month'] ? $filters['period'] : $filters['year']).'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
