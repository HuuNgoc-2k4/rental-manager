<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Services\Manage\SearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    /**
     * @param SearchService $searchService
     */
    public function __construct(protected SearchService $searchService) {}

    /**
     * Tìm kiếm nhanh phòng, cư dân và phiếu thu (Command Palette Ctrl+K).
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        // 1. Lấy từ khóa hợp lệ và gọi Service tìm kiếm
        $keyword = (string) $request->query('q', '');
        $results = $this->searchService->search($keyword);

        // 2. Phản hồi JSON gọn cho Command Palette
        return response()->json($results);
    }
}
