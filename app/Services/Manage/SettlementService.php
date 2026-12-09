<?php

namespace App\Services\Manage;

use App\Enums\Contract\ContractStatus;
use App\Enums\Payment\PaymentMethod;
use App\Enums\User\UserStatus;
use App\Exceptions\BusinessException;
use App\Models\Contract;
use App\Models\DepositSettlement;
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
 * Tất toán khi trả phòng: tiền cọc (theo văn bản hợp đồng) trừ vào hóa đơn còn nợ (cũ nhất trước, sinh phiếu thu method=deposit),
 * rồi trừ tiền hư hỏng, phần còn lại hoàn cho khách. Cọc không đủ thì phần thiếu được ghi nhận, hóa đơn vẫn còn nợ.
 * Mỗi hợp đồng tất toán đúng một lần.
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
     */
    public function __construct(
        DepositSettlement $model,
        protected DepositSettlementRepositoryInterface $settlementRepository,
        protected ContractRepositoryInterface $contractRepository,
        protected ContractTenantRepositoryInterface $linkRepository,
        protected InvoiceRepositoryInterface $invoiceRepository,
        protected UserRepositoryInterface $userRepository,
        protected PaymentService $paymentService
    ) {
        parent::__construct($model);
    }

    /**
     * Dữ liệu trang tất toán của một hợp đồng đã kết thúc.
     *
     * @param Contract $contract
     * @return array{deposit: int, invoices: Collection, debt: int, hasDraft: bool, settlement: DepositSettlement|null, owner: string|null, finalPeriod: string|null}
     */
    public function getOverview(Contract $contract): array
    {
        $contract->loadMissing(['room.property', 'document', 'settlement', 'contractTenants' => fn ($q) => $q->where('is_primary', true), 'contractTenants.tenant']);
        $invoices = $this->invoiceRepository->getForContract($contract->id);

        return [
            'deposit' => $this->depositOf($contract),
            'invoices' => $invoices,
            'debt' => (int) $invoices->sum(fn ($invoice) => $invoice->remaining()),
            'hasDraft' => $invoices->contains(fn ($invoice) => $invoice->status === 'draft'),
            'settlement' => $contract->settlement,
            'owner' => $contract->contractTenants->first()?->tenant?->full_name,
            // Kỳ cuối cần lập hóa đơn: tháng trả phòng.
            'finalPeriod' => $contract->ended_at?->format('Y-m')
        ];
    }

    /**
     * @param Contract $contract
     * @param array $data damage_amount, damage_note, lock_accounts
     * @param User $actor
     * @return array{status: bool, message: string}
     */
    public function settle(Contract $contract, array $data, User $actor): array
    {
        try {
            DB::beginTransaction();

            $contract = $this->contractRepository->findForUpdate($contract->id);
            $this->assertSettleable($contract);

            $deposit = $this->depositOf($contract);
            $damage = (int) ($data['damage_amount'] ?? 0);
            $open = $this->invoiceRepository->getOpenForContractLocked($contract->id);
            $debt = (int) $open->sum(fn ($invoice) => $invoice->remaining());

            $debtDeducted = min($deposit, $debt);
            $damageDeducted = min($damage, $deposit - $debtDeducted);
            $refund = $deposit - $debtDeducted - $damageDeducted;
            $shortfall = ($debt - $debtDeducted) + ($damage - $damageDeducted);

            // Trừ nợ vào hóa đơn cũ nhất trước.
            $left = $debtDeducted;
            foreach ($open as $invoice) {
                if ($left <= 0) {
                    break;
                }
                $payment = min($left, $invoice->remaining());
                $this->paymentService->applyLocked($invoice, $payment, PaymentMethod::Deposit->value, now()->toDateString(), 'Trừ tiền cọc khi tất toán', $actor);
                $left -= $payment;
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

            if (!empty($data['lock_accounts'])) {
                $this->blockHouseholdAccounts($contract);
            }

            DB::commit();

            $summary = "Đã tất toán: trừ nợ {$this->vnd($debtDeducted)}, hư hỏng {$this->vnd($damageDeducted)}, hoàn lại khách {$this->vnd($refund)}.";

            return ['status' => true, 'message' => $summary.($shortfall > 0 ? " Cọc không đủ, khách còn thiếu {$this->vnd($shortfall)}." : '')];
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
        if (!ContractStatus::isEnded($contract->status)) {
            throw new BusinessException('Chỉ tất toán sau khi trả phòng (hợp đồng đã kết thúc).', 'contract_active');
        }
        if ($this->settlementRepository->findByContract($contract->id)) {
            throw new BusinessException('Hợp đồng này đã tất toán rồi.', 'already_settled');
        }
        if ($this->invoiceRepository->hasDraftForContract($contract->id)) {
            throw new BusinessException('Còn hóa đơn nháp chưa phát hành. Hãy phát hành hoặc hủy trước khi tất toán.', 'has_draft');
        }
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
     * Khóa tài khoản cả hộ (trừ admin) sau khi tất toán xong.
     *
     * @param Contract $contract
     * @return void
     */
    private function blockHouseholdAccounts(Contract $contract): void
    {
        foreach ($this->linkRepository->getAllLinks($contract->id) as $link) {
            $user = $link->tenant?->user;
            if ($user && !$user->isAdmin()) {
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
