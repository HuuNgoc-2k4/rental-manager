<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Services\Manage\ReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    const CSV_BOM = "\xEF\xBB\xBF";

    /**
     * @param ReportService $reportService
     */
    public function __construct(protected ReportService $reportService) {}

    /**
     * Báo cáo đã gộp vào trang Tổng quan, giữ đường dẫn cũ để link và bookmark không hỏng.
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function index(Request $request)
    {
        return redirect()->route('dashboard', $request->only(['year', 'period', 'property_id']));
    }

    /**
     * Xuất doanh thu theo tháng (CSV UTF-8 có BOM, Excel mở trực tiếp).
     *
     * @param Request $request
     * @return StreamedResponse
     */
    public function exportRevenue(Request $request)
    {
        $filters = $this->reportService->resolveFilters($request->only(['year', 'period', 'property_id']));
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
}
