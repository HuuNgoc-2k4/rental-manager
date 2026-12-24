<?php

namespace App\Services\Member;

use App\Models\Invoice;
use App\Models\User;
use App\Repositories\Interfaces\ContractTenantRepositoryInterface;
use App\Repositories\Interfaces\InvoiceRepositoryInterface;
use App\Repositories\Interfaces\TenantRepositoryInterface;
use App\Services\BaseService;
use App\Services\Manage\InvoiceService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Phiếu thu của hộ thuê (chỉ đọc). Hộ luôn suy ra từ user đăng nhập → tenants.user_id → contract_tenants, KHÔNG nhận contract_id từ request.
 * hộ đã trả phòng vẫn xem được phiếu thu / công nợ của hợp đồng cũ. Chỉ thấy phiếu thu đã chốt, không thấy nháp / đã hủy.
 */
class BillingService extends BaseService
{
    /**
     * @param Invoice $model
     * @param TenantRepositoryInterface $tenantRepository
     * @param ContractTenantRepositoryInterface $linkRepository
     * @param InvoiceRepositoryInterface $invoiceRepository
     * @param InvoiceService $invoiceService
     */
    public function __construct(
        Invoice $model,
        protected TenantRepositoryInterface $tenantRepository,
        protected ContractTenantRepositoryInterface $linkRepository,
        protected InvoiceRepositoryInterface $invoiceRepository,
        protected InvoiceService $invoiceService
    ) {
        parent::__construct($model);
    }

    /**
     * @param User $user
     * @return Collection
     */
    public function getInvoices(User $user): Collection
    {
        $contractIds = $this->contractIds($user);

        return $contractIds ? $this->invoiceRepository->getBilledForContracts($contractIds) : new Collection;
    }

    /**
     * Tóm tắt nợ cho thẻ ở "Phòng của tôi".
     *
     * @param User $user
     * @return array{remaining: int, overdue_days: int, count: int}
     */
    public function getSummary(User $user): array
    {
        $invoices = $this->getInvoices($user);

        return [
            'remaining' => (int) $invoices->sum(fn (Invoice $invoice) => $invoice->remaining()),
            'overdue_days' => (int) $invoices->max(fn (Invoice $invoice) => $invoice->overdueDays()),
            'count' => $invoices->count()
        ];
    }

    /**
     * Phiếu thu của hộ mình, kèm dòng và biên lai, phiếu thu của hộ khác / nháp / đã hủy → 404 (không lộ là có tồn tại).
     *
     * @param User $user
     * @param Invoice $invoice
     * @return Invoice
     *
     * @throws ModelNotFoundException
     */
    public function getOwnInvoice(User $user, Invoice $invoice): Invoice
    {
        $this->assertOwned($user, $invoice);

        return $this->invoiceService->getDetail($invoice);
    }

    /**
     * Số tiền đã thu của phiếu hộ mình, không nạp chi tiết vì trang phiếu thu gọi lại vài giây một lần.
     *
     * @param User $user
     * @param Invoice $invoice
     * @return int
     *
     * @throws ModelNotFoundException
     */
    public function getPaidAmount(User $user, Invoice $invoice): int
    {
        $this->assertOwned($user, $invoice);

        return (int) $invoice->paid_amount;
    }

    /**
     * Mã QR thanh toán của phiếu đã qua kiểm tra quyền xem (getOwnInvoice).
     *
     * @param Invoice $invoice
     * @return array|null
     */
    public function getPaymentQr(Invoice $invoice): ?array
    {
        return $this->invoiceService->getPaymentQr($invoice);
    }

    /**
     * @param User $user
     * @param Invoice $invoice
     * @return array{content: string, file_name: string}
     */
    public function exportPdf(User $user, Invoice $invoice): array
    {
        return $this->invoiceService->exportPdf($this->getOwnInvoice($user, $invoice));
    }

    /**
     * @param User $user
     * @param Invoice $invoice
     * @return void
     *
     * @throws ModelNotFoundException
     */
    private function assertOwned(User $user, Invoice $invoice): void
    {
        $owned = in_array($invoice->contract_id, $this->contractIds($user), true) && in_array($invoice->status, ['issued', 'paid'], true);
        if (!$owned) {
            throw (new ModelNotFoundException)->setModel(Invoice::class, [$invoice->id]);
        }
    }

    /**
     * @param User $user
     * @return array<int, int>
     */
    private function contractIds(User $user): array
    {
        $tenant = $this->tenantRepository->findByUserId($user->id);

        return $tenant ? $this->linkRepository->getBillingContractIds($tenant->id) : [];
    }
}
