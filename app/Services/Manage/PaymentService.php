<?php

namespace App\Services\Manage;

use App\Enums\Invoice\InvoiceStatus;
use App\Enums\Payment\PaymentMethod;
use App\Exceptions\BusinessException;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Repositories\Interfaces\DepositSettlementRepositoryInterface;
use App\Repositories\Interfaces\InvoiceRepositoryInterface;
use App\Repositories\Interfaces\PaymentRepositoryInterface;
use App\Services\BaseService;
use App\Services\Pdf\PdfService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Biên lai từng phần cho phiếu thu đã chốt. invoices.paid_amount là tổng các phiếu còn hiệu lực, cập nhật cùng transaction
 * với phiếu (khóa dòng phiếu thu) nên không thu quá số nợ dù bấm hai lần. Biên lai nhầm thì hủy (giữ lại), không xóa.
 */
class PaymentService extends BaseService
{
    /**
     * @param Payment $model
     * @param PaymentRepositoryInterface $paymentRepository
     * @param InvoiceRepositoryInterface $invoiceRepository
     * @param DepositSettlementRepositoryInterface $settlementRepository
     * @param PdfService $pdfService
     */
    public function __construct(
        Payment $model,
        protected PaymentRepositoryInterface $paymentRepository,
        protected InvoiceRepositoryInterface $invoiceRepository,
        protected DepositSettlementRepositoryInterface $settlementRepository,
        protected PdfService $pdfService
    ) {
        parent::__construct($model);
    }

    /**
     * Lập biên lai cho phiếu thu.
     *
     * @param Invoice $invoice
     * @param array $data amount, method, paid_at, note
     * @param User $actor
     * @return array{status: bool, message: string, payment?: Payment}
     */
    public function record(Invoice $invoice, array $data, User $actor): array
    {
        try {
            DB::beginTransaction();

            $locked = $this->invoiceRepository->findForUpdate($invoice->id);
            $payment = $this->applyLocked($locked, (int) $data['amount'], $data['method'], $data['paid_at'], $data['note'] ?? null, $actor);

            DB::commit();

            return ['status' => true, 'message' => "Đã thu {$this->vnd($payment->amount)} cho phiếu thu {$locked->code}.", 'payment' => $payment];
        } catch (BusinessException $e) {
            DB::rollBack();

            return ['status' => false, 'message' => $e->getMessage()];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Record payment error: '.$e->getMessage());

            return ['status' => false, 'message' => 'Có lỗi xảy ra khi lập biên lai.'];
        }
    }

    /**
     * Ghi biên lai trên phiếu thu ĐÃ KHÓA dòng (gọi trong transaction của người gọi, tất toán cọc và SePay cũng dùng đường này).
     *
     * @param Invoice $locked
     * @param int $amount
     * @param string $method
     * @param string $paidAt Y-m-d
     * @param string|null $note
     * @param User|null $actor
     * @param string|null $externalRef
     * @return Payment
     *
     * @throws BusinessException
     */
    public function applyLocked(Invoice $locked, int $amount, string $method, string $paidAt, ?string $note, ?User $actor = null, ?string $externalRef = null): Payment
    {
        if (InvoiceStatus::isDraft($locked->status)) {
            throw new BusinessException('Phiếu thu chưa chốt, chưa thu tiền được.', 'invoice_draft');
        }
        if (InvoiceStatus::isVoid($locked->status)) {
            throw new BusinessException('Phiếu thu đã hủy, không thu tiền được.', 'invoice_void');
        }
        if ($locked->remaining() <= 0) {
            throw new BusinessException('Phiếu thu này đã thu đủ.', 'invoice_paid');
        }
        if ($amount <= 0) {
            throw new BusinessException('Số tiền thu phải lớn hơn 0.', 'invalid_amount');
        }
        if ($amount > $locked->remaining()) {
            throw new BusinessException('Số tiền thu ('.$this->vnd($amount).') lớn hơn số còn nợ ('.$this->vnd($locked->remaining()).').', 'overpayment');
        }

        $payment = $this->paymentRepository->create([
            'external_ref' => filled($externalRef) ? trim($externalRef) : null,
            'invoice_id' => $locked->id,
            'contract_id' => $locked->contract_id,
            'amount' => $amount,
            'method' => $method,
            'paid_at' => $paidAt,
            'note' => filled($note) ? trim($note) : null,
            'received_by' => $actor?->id
        ]);
        $this->paymentRepository->update($payment, ['code' => 'PT'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT)]);

        $paid = $locked->paid_amount + $amount;
        $this->invoiceRepository->update($locked, [
            'paid_amount' => $paid,
            'status' => ($paid >= $locked->total ? InvoiceStatus::Paid : InvoiceStatus::Issued)->value
        ]);

        return $payment;
    }

    /**
     * Hủy biên lai nhầm: trả lại số nợ cho phiếu thu. Khoản trừ cọc và hợp đồng đã tất toán thì không hủy lẻ.
     *
     * @param Payment $payment
     * @param string $reason
     * @param User $actor
     * @return array{status: bool, message: string}
     */
    public function void(Payment $payment, string $reason, User $actor): array
    {
        try {
            DB::beginTransaction();

            $locked = $this->paymentRepository->findForUpdate($payment->id);
            if ($locked->isVoided()) {
                throw new BusinessException('Biên lai này đã hủy.', 'already_void');
            }
            if (PaymentMethod::isDeposit($locked->method)) {
                throw new BusinessException('Khoản trừ cọc sinh ra khi tất toán, không hủy lẻ được.', 'deposit_payment');
            }
            if ($this->settlementRepository->findByContract($locked->contract_id)) {
                throw new BusinessException('Hợp đồng đã tất toán cọc nên không hủy được biên lai.', 'contract_settled');
            }

            $invoice = $this->invoiceRepository->findForUpdate($locked->invoice_id);
            $paid = max(0, $invoice->paid_amount - $locked->amount);
            $this->invoiceRepository->update($invoice, [
                'paid_amount' => $paid,
                'status' => InvoiceStatus::Issued->value
            ]);
            $this->paymentRepository->update($locked, ['voided_at' => now(), 'voided_by' => $actor->id, 'void_reason' => trim($reason)]);

            DB::commit();

            return ['status' => true, 'message' => "Đã hủy biên lai {$locked->code}, phiếu thu {$invoice->code} còn nợ lại {$this->vnd($invoice->remaining())}."];
        } catch (BusinessException $e) {
            DB::rollBack();

            return ['status' => false, 'message' => $e->getMessage()];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Void payment error: '.$e->getMessage());

            return ['status' => false, 'message' => 'Có lỗi xảy ra khi hủy biên lai.'];
        }
    }

    /**
     * @param Payment $payment
     * @return array{content: string, file_name: string}
     *
     * @throws BusinessException
     */
    public function exportReceipt(Payment $payment): array
    {
        if ($payment->isVoided()) {
            throw new BusinessException('Biên lai đã hủy, không xuất PDF.', 'payment_void');
        }

        $payment->load(['invoice.room.property', 'invoice.contract.document', 'invoice.contract.contractTenants' => fn ($q) => $q->where('is_primary', true), 'invoice.contract.contractTenants.tenant', 'receiver']);
        $html = view('payments.receipt', ['payment' => $payment, 'fontFamily' => PdfService::FONT])->render();

        return [
            'content' => $this->pdfService->render($html, 'Biên lai '.$payment->code),
            'file_name' => 'phieu-thu-'.$payment->code.'.pdf'
        ];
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
