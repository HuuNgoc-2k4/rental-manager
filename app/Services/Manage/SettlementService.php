<?php

namespace App\Services\Manage;

use App\Enums\Contract\ContractDocumentStatus;
use App\Enums\Contract\ContractStatus;
use App\Enums\Payment\PaymentMethod;
use App\Enums\User\UserStatus;
use App\Exceptions\BusinessException;
use App\Models\Contract;
use App\Models\DepositSettlement;
use App\Models\Invoice;
use App\Models\MeterReading;
use App\Models\User;
use App\Repositories\Interfaces\ContractRepositoryInterface;
use App\Repositories\Interfaces\ContractTenantRepositoryInterface;
use App\Repositories\Interfaces\DepositSettlementRepositoryInterface;
use App\Repositories\Interfaces\InvoiceRepositoryInterface;
use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Services\BaseService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Tất toán khi trả phòng: tiền cọc (theo văn bản hợp đồng) trừ vào phiếu thu còn nợ (cũ nhất trước, sinh biên lai method=deposit),
 * rồi trừ tiền hư hỏng, phần còn lại hoàn cho khách. Cọc không đủ thì phiếu thu vẫn còn nợ,
 * phần hư hỏng còn thiếu được cộng vào phiếu thu kỳ trả phòng nên toàn bộ phần thiếu nằm trong Công nợ.
 * Mỗi hợp đồng tất toán đúng một lần. Hợp đồng đang hiệu lực: tất toán và kết thúc hợp đồng trong cùng một transaction,
 * đây là đường trả phòng duy nhất nên không thể trả phòng mà chưa tất toán.
 */
class SettlementService extends BaseService
{
    /**
     * @param DepositSettlement $model
     * @param DepositSettlementRepositoryInterface $settlementRepository
     * @param ContractRepositoryInterface $contractRepository
     * @param ContractTenantRepositoryInterface $linkRepository
     * @param InvoiceRepositoryInterface $invoiceRepository
     * @param UserRepositoryInterface $userRepository
     * @param PaymentService $paymentService
     * @param ContractService $contractService
     * @param InvoiceService $invoiceService
     */
    public function __construct(
        DepositSettlement $model,
        protected DepositSettlementRepositoryInterface $settlementRepository,
        protected ContractRepositoryInterface $contractRepository,
        protected ContractTenantRepositoryInterface $linkRepository,
        protected InvoiceRepositoryInterface $invoiceRepository,
        protected UserRepositoryInterface $userRepository,
        protected PaymentService $paymentService,
        protected ContractService $contractService,
        protected InvoiceService $invoiceService
    ) {
        parent::__construct($model);
    }

    /**
     * Dữ liệu trang trả phòng và tất toán. Hợp đồng đã kết thúc thì dùng ngày trả đã lưu, bỏ qua $endedAt.
     *
     * @param Contract $contract
     * @param string $endedAt Y-m-d, ngày trả phòng đang chọn
     * @return array{deposit: int, invoices: Collection, debt: int, hasDraft: bool, settlement: DepositSettlement|null, owner: string|null, isActive: bool, endedAt: string, finalPeriod: string, finalInvoice: Invoice|null, isFinalReady: bool, canInvoice: bool, missingPeriod: string|null}
     */
    public function getOverview(Contract $contract, string $endedAt): array
    {
        $contract->loadMissing(['room.property', 'document', 'settlement', 'contractTenants' => fn ($q) => $q->where('is_primary', true), 'contractTenants.tenant']);
        $invoices = $this->invoiceRepository->getForContract($contract->id);
        $isActive = ContractStatus::isActive($contract->status);
        $endedAt = $isActive ? $endedAt : $contract->ended_at->toDateString();
        $finalPeriod = substr($endedAt, 0, 7);
        $finalInvoice = $invoices->firstWhere('period', $finalPeriod);
        $canInvoice = $this->canInvoice($contract);
        $previousPeriod = MeterReading::periodStart($finalPeriod)->subMonth()->format(MeterReading::PERIOD_FORMAT);
        $isPreviousMissing = $canInvoice && $previousPeriod >= $contract->start_date->format(MeterReading::PERIOD_FORMAT) && !$invoices->contains('period', $previousPeriod);

        return [
            'deposit' => $this->depositOf($contract),
            'invoices' => $invoices,
            'debt' => (int) $invoices->sum(fn ($invoice) => $invoice->remaining()),
            'hasDraft' => $invoices->contains(fn ($invoice) => $invoice->status === 'draft'),
            'settlement' => $contract->settlement,
            'owner' => $contract->contractTenants->first()?->tenant?->full_name,
            'isActive' => $isActive,
            'endedAt' => $endedAt,
            // Kỳ cuối cần lập phiếu thu: tháng trả phòng.
            'finalPeriod' => $finalPeriod,
            'finalInvoice' => $finalInvoice,
            'isFinalReady' => $isActive ? (!$canInvoice || $this->isFinalInvoiceReady($finalInvoice, $endedAt)) : (bool) $finalInvoice,
            'canInvoice' => $canInvoice,
            'missingPeriod' => $isPreviousMissing ? $previousPeriod : null
        ];
    }

    /**
     * Tất toán, hợp đồng còn hiệu lực thì kết thúc luôn (trả phòng).
     *
     * @param Contract $contract
     * @param array $data ended_at (bắt buộc khi hợp đồng còn hiệu lực), damage_amount, damage_note, lock_accounts
     * @param User $actor
     * @return array{status: bool, message: string}
     */
    public function settle(Contract $contract, array $data, User $actor): array
    {
        try {
            DB::beginTransaction();

            $contract = $this->contractRepository->findForUpdate($contract->id);
            $this->assertSettleable($contract);

            $isCheckout = ContractStatus::isActive($contract->status);
            if ($isCheckout) {
                $this->assertReadyForCheckout($contract, $data['ended_at'] ?? null);
            }

            $deposit = $this->depositOf($contract);
            $damage = (int) ($data['damage_amount'] ?? 0);
            $open = $this->invoiceRepository->getOpenForContractLocked($contract->id);
            $debt = (int) $open->sum(fn ($invoice) => $invoice->remaining());

            $debtDeducted = min($deposit, $debt);
            $damageDeducted = min($damage, $deposit - $debtDeducted);
            $refund = $deposit - $debtDeducted - $damageDeducted;
            $shortfall = ($debt - $debtDeducted) + ($damage - $damageDeducted);

            // Trừ nợ vào phiếu thu cũ nhất trước.
            $left = $debtDeducted;
            foreach ($open as $invoice) {
                if ($left <= 0) {
                    break;
                }
                $payment = min($left, $invoice->remaining());
                $this->paymentService->applyLocked($invoice, $payment, PaymentMethod::Deposit->value, now()->toDateString(), 'Trừ tiền cọc khi tất toán', $actor);
                $left -= $payment;
            }

            if ($damage > $damageDeducted) {
                $endedAt = $isCheckout ? $data['ended_at'] : $contract->ended_at->toDateString();
                $this->invoiceService->chargeDamage($contract, $endedAt, $damage - $damageDeducted, $data['damage_note'] ?? null, $actor);
            }

            $this->settlementRepository->create([
                'contract_id' => $contract->id,
                'deposit_amount' => $deposit,
                'debt_deducted' => $debtDeducted,
                'damage_amount' => $damage,
                'damage_deducted' => $damageDeducted,
                'damage_note' => filled($data['damage_note'] ?? null) ? trim($data['damage_note']) : null,
                'refund_amount' => $refund,
                'shortfall' => $shortfall,
                'settled_at' => now(),
                'settled_by' => $actor->id
            ]);

            if ($isCheckout) {
                $this->contractService->closeContract($contract, $data['ended_at']);
            }

            if (!empty($data['lock_accounts'])) {
                $this->blockHouseholdAccounts($contract);
            }

            DB::commit();

            $summary = ($isCheckout ? 'Đã trả phòng và tất toán' : 'Đã tất toán').": trừ nợ {$this->vnd($debtDeducted)}, hư hỏng {$this->vnd($damageDeducted)}, hoàn lại khách {$this->vnd($refund)}.";

            return ['status' => true, 'message' => $summary.($shortfall > 0 ? " Cọc không đủ, khách còn thiếu {$this->vnd($shortfall)}, theo dõi tiếp ở Công nợ." : '')];
        } catch (BusinessException $e) {
            DB::rollBack();

            return ['status' => false, 'message' => $e->getMessage()];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Settle contract error: '.$e->getMessage());

            return ['status' => false, 'message' => 'Có lỗi xảy ra khi tất toán.'];
        }
    }

    /**
     * @param Contract $contract
     * @return void
     *
     * @throws BusinessException
     */
    private function assertSettleable(Contract $contract): void
    {
        if ($this->settlementRepository->findByContract($contract->id)) {
            throw new BusinessException('Hợp đồng này đã tất toán rồi.', 'already_settled');
        }
        if ($this->invoiceRepository->hasDraftForContract($contract->id)) {
            throw new BusinessException('Còn phiếu thu nháp chưa chốt. Hãy chốt hoặc hủy trước khi tất toán.', 'has_draft');
        }
    }

    /**
     * Điều kiện trả phòng: ngày trả hợp lệ, phiếu kỳ cuối đã lập và không có phiếu của kỳ sau.
     * Kỳ trước còn thiếu phiếu thì chỉ cảnh báo ở trang tất toán, vì chốt số kỳ sau rồi thì không lập bù được nữa.
     *
     * @param Contract $contract
     * @param string|null $endedAt Y-m-d
     * @return void
     *
     * @throws BusinessException
     */
    private function assertReadyForCheckout(Contract $contract, ?string $endedAt): void
    {
        if (!$endedAt) {
            throw new BusinessException('Vui lòng chọn ngày trả phòng.', 'missing_end_date');
        }
        if ($endedAt < $contract->start_date->toDateString()) {
            throw new BusinessException('Ngày trả phòng không được trước ngày vào ở.', 'invalid_end_date');
        }

        $finalPeriod = substr($endedAt, 0, 7);
        $invoices = $this->invoiceRepository->getForContract($contract->id);
        $later = $invoices->first(fn (Invoice $invoice) => $invoice->period > $finalPeriod);
        if ($later) {
            throw new BusinessException("Đã có phiếu thu kỳ {$later->periodLabel()} sau ngày trả phòng. Hãy hủy phiếu đó hoặc chọn lại ngày trả.", 'later_invoice');
        }
        if ($this->canInvoice($contract) && !$this->isFinalInvoiceReady($invoices->firstWhere('period', $finalPeriod), $endedAt)) {
            throw new BusinessException('Chưa có phiếu thu kỳ cuối tính đến ngày trả phòng. Hãy chốt điện nước và lập phiếu kỳ cuối trước khi tất toán.', 'final_invoice_missing');
        }
    }

    /**
     * Phiếu kỳ cuối đã tính đúng đến ngày trả. Phiếu đã có tiền thu thì không tính lại được nên giữ nguyên số tiền.
     *
     * @param Invoice|null $invoice
     * @param string $endedAt Y-m-d
     * @return bool
     */
    private function isFinalInvoiceReady(?Invoice $invoice, string $endedAt): bool
    {
        return $invoice && ($invoice->paid_amount > 0 || $invoice->period_end->toDateString() === $endedAt);
    }

    /**
     * Chỉ hợp đồng có văn bản đã duyệt mới lập được phiếu thu, chưa có thì vẫn cho trả phòng mà không cần phiếu kỳ cuối.
     *
     * @param Contract $contract
     * @return bool
     */
    private function canInvoice(Contract $contract): bool
    {
        return $contract->document?->status === ContractDocumentStatus::Approved->value;
    }

    /**
     * Tiền cọc theo văn bản hợp đồng (chưa có văn bản thì coi như không có cọc).
     *
     * @param Contract $contract
     * @return int
     */
    private function depositOf(Contract $contract): int
    {
        return (int) ($contract->document?->deposit ?? 0);
    }

    /**
     * Khóa tài khoản cả hộ (trừ admin) sau khi tất toán xong, bỏ qua người đang ở một phòng khác (đổi phòng, chuyển hộ).
     *
     * @param Contract $contract
     * @return void
     */
    private function blockHouseholdAccounts(Contract $contract): void
    {
        foreach ($this->linkRepository->getAllLinks($contract->id) as $link) {
            $user = $link->tenant?->user;
            if ($user && !$user->isAdmin() && !$this->linkRepository->findLiveLinkForTenant($link->tenant_id)) {
                $this->userRepository->update($user, ['status' => UserStatus::Blocked->value]);
            }
        }
    }

    /**
     * @param int $amount
     * @return string
     */
    private function vnd(int $amount): string
    {
        return number_format($amount, 0, ',', '.').' đ';
    }
}
