<?php

namespace App\Http\Controllers;

use App\Services\Manage\ApprovalService;
use App\Services\Manage\DebtService;
use App\Services\Manage\InvoiceService;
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
     * @param InvoiceService $invoiceService
     */
    public function __construct(
        protected HouseholdService $householdService,
        protected PropertyService $propertyService,
        protected ApprovalService $approvalService,
        protected BillingService $billingService,
        protected ReportService $reportService,
        protected DebtService $debtService,
        protected InvoiceService $invoiceService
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

        // 1. Người thuê: cổng thành viên kèm biểu đồ tiêu thụ điện nước của chính phòng mình
        if (!$user->isAdmin()) {
            $household = $this->householdService->getPortal($user);

            return view('member.dashboard', [
                'user' => $user,
                'household' => $household,
                'profile' => $this->householdService->getOwnProfile($user),
                'contractDocument' => $this->householdService->getContractDocument($user),
                'billing' => $this->billingService->getSummary($user),
                'trend' => $household ? $this->invoiceService->getTrend($household['contract']->id) : []
            ]);
        }

        // 2. Chủ nhà: Trạm điều hành hiện tại & kỳ thu tháng này (tách bạch khỏi trang Báo cáo năm)
        $filters = $this->reportService->resolveFilters($request->only(['year', 'period', 'property_id']));
        $propertyId = $filters['property_id'];
        $debt = $this->debtService->getOverview($propertyId);
        $portfolio = $this->reportService->getPortfolioEconomics($propertyId);
        $cycle = $this->reportService->getMonthlyCycleProgress($filters['period'], $propertyId);
        $contractIssues = $this->reportService->getActionableContractIssues($propertyId);

        return view('dashboard.index', [
            'user' => $user,
            'filters' => $filters,
            'properties' => $this->propertyService->getList(),
            'portfolio' => $portfolio,
            'cycle' => $cycle,
            'collectedThisMonth' => $this->reportService->getCollectedThisMonth($propertyId),
            'debtTotals' => $debt['totals'],
            'overdueList' => $debt['rows']->filter(fn ($r) => $r['max_days'] > 0)->take(5)->values(),
            'unsettledContracts' => $debt['unsettled'],
            'pendingMembers' => $this->approvalService->getPendingMembers(),
            'declarations' => $this->approvalService->getSubmittedDeclarations(),
            'contractIssues' => $contractIssues
        ]);
    }
}
