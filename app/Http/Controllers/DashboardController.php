<?php

namespace App\Http\Controllers;

use App\Services\Manage\ApprovalService;
use App\Services\Manage\DebtService;
use App\Services\Manage\PropertyService;
use App\Services\Manage\ReportService;
use App\Services\Member\BillingService;
use App\Services\Member\HouseholdService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    /**
     * @param HouseholdService $householdService
     * @param PropertyService $propertyService
     * @param ApprovalService $approvalService
     * @param BillingService $billingService
     * @param ReportService $reportService
     * @param DebtService $debtService
     */
    public function __construct(
        protected HouseholdService $householdService,
        protected PropertyService $propertyService,
        protected ApprovalService $approvalService,
        protected BillingService $billingService,
        protected ReportService $reportService,
        protected DebtService $debtService
    ) {}

    /**
     * Chủ hộ và thành viên (người thuê) xem "Phòng của tôi", admin (chủ nhà) xem trang quản lý.
     *
     * @param Request $request
     * @return View
     */
    public function index(Request $request): View
    {
        $user = Auth::user();

        // 1. Người thuê: cổng thành viên
        if (!$user->isAdmin()) {
            return view('member.dashboard', [
                'user' => $user,
                'household' => $this->householdService->getPortal($user),
                'profile' => $this->householdService->getOwnProfile($user),
                'contractDocument' => $this->householdService->getContractDocument($user),
                'billing' => $this->billingService->getSummary($user)
            ]);
        }

        // 2. Chủ nhà: tổng quan gồm tài chính, phòng, việc chờ duyệt và báo cáo theo bộ lọc khu / năm / kỳ điện nước
        $filters = $this->reportService->resolveFilters($request->only(['year', 'period', 'property_id']));
        $debt = $this->debtService->getOverview($filters['property_id']);

        return view('dashboard.index', [
            'user' => $user,
            'filters' => $filters,
            'properties' => $this->propertyService->getList(),
            'pendingMembers' => $this->approvalService->getPendingMembers(),
            'declarations' => $this->approvalService->getSubmittedDeclarations(),
            'collectedThisMonth' => $this->reportService->getCollectedThisMonth($filters['property_id']),
            'debtTotals' => $debt['totals'],
            'unsettledCount' => $debt['unsettled']->count(),
            'revenue' => $this->reportService->getRevenue($filters['year'], $filters['property_id']),
            'occupancy' => $this->reportService->getOccupancy($filters['property_id']),
            'consumption' => $this->reportService->getConsumption($filters['period'], $filters['property_id'])
        ]);
    }
}
