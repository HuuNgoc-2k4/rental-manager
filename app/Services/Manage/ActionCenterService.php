<?php

namespace App\Services\Manage;

use App\Repositories\Interfaces\ContractRepositoryInterface;
use App\Repositories\Interfaces\InvoiceRepositoryInterface;
use Illuminate\Support\Facades\Route;

/**
 * Tổng hợp các việc cần xử lý ngay cho thanh thông báo Topbar và badge trên Sidebar.
 */
class ActionCenterService
{
    /**
     * @param ApprovalService $approvalService
     * @param DebtService $debtService
     * @param ContractRepositoryInterface $contractRepository
     * @param InvoiceRepositoryInterface $invoiceRepository
     * @param MeterReadingService $readingService
     */
    public function __construct(
        protected ApprovalService $approvalService,
        protected DebtService $debtService,
        protected ContractRepositoryInterface $contractRepository,
        protected InvoiceRepositoryInterface $invoiceRepository,
        protected MeterReadingService $readingService
    ) {}

    /**
     * Gom danh sách và số đếm các việc khẩn cấp (nợ quá hạn, duyệt thành viên/CCCD, hợp đồng, tất toán).
     *
     * @return array{total: int, pending_approvals: int, counts: array<string, int>, items: array<int, array{title: string, sub: string, url: string, dot: string}>}
     */
    public function getSummary(): array
    {
        $pendingApprovals = $this->approvalService->pendingCount();
        $debt = $this->debtService->getOverview();
        $overdueCount = (int) $debt['totals']['overdue_contracts'];
        $unsettledCount = $debt['unsettled']->count();
        $contractIssues = $this->contractRepository->getActionableIssues();
        $rejectedCount = $contractIssues['rejected']->count();
        $expiringCount = $contractIssues['expiring']->count();
        $contractIssueTotal = $rejectedCount + $expiringCount;
        $openInvoicesCount = $this->invoiceRepository->countOpenInPeriod($this->readingService->defaultPeriod());

        $items = [];

        if ($overdueCount > 0) {
            $items[] = [
                'title' => $overdueCount.' hộ nợ quá hạn',
                'sub' => 'Tổng quá hạn '.number_format((int) $debt['totals']['overdue'], 0, ',', '.').' đ',
                'url' => route('manage.debts.index'),
                'dot' => 'bg-rose-500'
            ];
        }

        if ($rejectedCount > 0) {
            $firstRejected = $contractIssues['rejected']->first();
            $items[] = [
                'title' => $rejectedCount.' hợp đồng bị yêu cầu sửa',
                'sub' => 'Phòng '.$firstRejected->room->name.' và các phòng khác cần chỉnh sửa',
                'url' => Route::has('manage.contracts.index')
                    ? route('manage.contracts.index', ['lifecycle' => 'doc_rejected'])
                    : route('manage.contracts.documents.show', $firstRejected->document),
                'dot' => 'bg-rose-500'
            ];
        }

        if ($pendingApprovals > 0) {
            $items[] = [
                'title' => $pendingApprovals.' yêu cầu duyệt cư dân',
                'sub' => 'Thành viên ở cùng và khai báo CCCD chờ duyệt',
                'url' => route('manage.tenants.index').'#approvals',
                'dot' => 'bg-amber-500'
            ];
        }

        if ($expiringCount > 0) {
            $items[] = [
                'title' => $expiringCount.' hợp đồng sắp hoặc đã hết hạn',
                'sub' => 'Cần gia hạn hoặc chuẩn bị trả phòng trong 30 ngày tới',
                'url' => Route::has('manage.contracts.index')
                    ? route('manage.contracts.index', ['lifecycle' => 'expiring_soon'])
                    : route('manage.rooms.index'),
                'dot' => 'bg-amber-500'
            ];
        }

        if ($unsettledCount > 0) {
            $items[] = [
                'title' => $unsettledCount.' hợp đồng chờ tất toán cọc',
                'sub' => 'Đã trả phòng nhưng chưa hoàn tất đối trừ tiền cọc',
                'url' => route('manage.debts.index'),
                'dot' => 'bg-amber-500'
            ];
        }

        return [
            'total' => $pendingApprovals + $overdueCount + $unsettledCount + $contractIssueTotal,
            'pending_approvals' => $pendingApprovals,
            'counts' => [
                'approvals' => $pendingApprovals,
                'overdue_debts' => $overdueCount,
                'unsettled' => $unsettledCount,
                'contract_issues' => $contractIssueTotal,
                'open_invoices' => $openInvoicesCount
            ],
            'items' => $items
        ];
    }
}
