<?php

namespace App\Services\Manage;

use App\Enums\Invoice\InvoiceStatus;
use App\Enums\Payment\PaymentMethod;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Repositories\Interfaces\InvoiceRepositoryInterface;
use App\Repositories\Interfaces\PaymentRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Đối soát giao dịch chuyển khoản tự động qua SePay (hỗ trợ cả kéo giao dịch User API v2 và nhận Webhook).
 * Hai luồng dùng chung một bộ lọc mã phiếu thu, chống ghi trùng qua external_ref và khóa dòng phiếu thu.
 */
class SepayService
{
    /** Đã cấu hình Webhook: SePay tự đẩy giao dịch về, không cần khách hay admin bấm xác nhận. */
    const MODE_WEBHOOK = 'webhook';

    /** Chưa có Webhook, chỉ có API Token: cron kéo định kỳ, khách bấm xác nhận để kiểm tra ngay. */
    const MODE_API = 'api';

    /** Chưa cấu hình SePay: admin ghi nhận thanh toán bằng tay. */
    const MODE_OFF = 'off';

    /** Số giao dịch tiền vào lấy mỗi lần đồng bộ qua API v2. */
    const DEFAULT_PER_PAGE = 50;

    /** Thời gian chờ tối thiểu giữa hai lần bấm xác nhận thanh toán cho cùng một phiếu thu (giây). */
    const VERIFY_COOLDOWN_SECONDS = 5;

    /** Độ dài tối đa của cột payments.external_ref. */
    const MAX_EXTERNAL_REF_LENGTH = 100;

    /** Lý do một khoản tiền vào không gạch được phiếu thu nào, cần đối chiếu tay. */
    const UNMATCHED_REASONS = ['account_mismatch', 'missing_identifier', 'no_invoice_code', 'invoice_not_payable'];

    /** Lỗi kỹ thuật khi ghi biên lai, webhook phải báo thất bại để SePay gửi lại. */
    const REASON_ERROR = 'error';

    /** Khớp mã phiếu thu dạng HD2026110001 (VietQR bỏ dấu gạch) hoặc HD202611-0001. */
    const INVOICE_CODE_PATTERN = '/HD(\d{6})[- ]?(\d{4})/i';

    /**
     * @param InvoiceRepositoryInterface $invoiceRepository
     * @param PaymentRepositoryInterface $paymentRepository
     * @param PaymentAccountService $accountService
     * @param PaymentService $paymentService
     */
    public function __construct(
        protected InvoiceRepositoryInterface $invoiceRepository,
        protected PaymentRepositoryInterface $paymentRepository,
        protected PaymentAccountService $accountService,
        protected PaymentService $paymentService
    ) {}

    /**
     * Kiểm tra đã cấu hình API Token SePay để kéo giao dịch hay chưa.
     *
     * @return bool
     */
    public function isConfigured(): bool
    {
        return filled(config('services.sepay.api_token'));
    }

    /**
     * Kiểm tra đã cấu hình khóa xác thực Webhook SePay hay chưa.
     *
     * @return bool
     */
    public function isWebhookConfigured(): bool
    {
        return filled(config('services.sepay.webhook_secret'));
    }

    /**
     * Chế độ đối soát đang chạy, có Webhook thì Webhook luôn là chính. Nút xác nhận chuyển khoản chỉ có ở MODE_API.
     *
     * @return string
     */
    public function mode(): string
    {
        return match (true) {
            $this->isWebhookConfigured() => self::MODE_WEBHOOK,
            $this->isConfigured() => self::MODE_API,
            default => self::MODE_OFF
        };
    }

    /**
     * Xác thực header `Authorization: Apikey <secret>` do SePay gửi lên Webhook.
     *
     * @param string|null $authorizationHeader
     * @return bool
     */
    public function verifyWebhookAuth(?string $authorizationHeader): bool
    {
        $secret = (string) config('services.sepay.webhook_secret');
        if ($secret === '' || !filled($authorizationHeader)) {
            return false;
        }

        return hash_equals('Apikey '.$secret, trim($authorizationHeader));
    }

    /**
     * Tách mã phiếu thu chuẩn (HDYYYYMM-NNNN) từ nội dung chuyển khoản ngân hàng.
     *
     * @param string $content
     * @return string|null
     */
    public function extractInvoiceCode(string $content): ?string
    {
        if (!preg_match(self::INVOICE_CODE_PATTERN, $content, $matches)) {
            return null;
        }

        return 'HD'.$matches[1].'-'.$matches[2];
    }

    /**
     * Kéo danh sách giao dịch tiền vào gần nhất từ SePay User API v2 và tự động gạch nợ phiếu thu khớp mã.
     *
     * @param User|null $actor
     * @return array{status: bool, message: string, matched: int, skipped: int}
     */
    public function syncRecentTransactions(?User $actor = null): array
    {
        $fetched = $this->fetchIncomingTransactions();
        if (!$fetched['status']) {
            return ['status' => false, 'message' => $fetched['message'], 'matched' => 0, 'skipped' => 0];
        }

        $matched = 0;
        $skipped = 0;

        foreach ($fetched['transactions'] as $tx) {
            $result = $this->processTransaction($tx, $actor);

            if ($result['matched']) {
                $matched++;
            } else {
                $skipped++;
            }
        }

        $message = $matched > 0
            ? "Đã tự động gạch nợ {$matched} giao dịch từ SePay."
            : 'Không có giao dịch chuyển khoản mới nào khớp phiếu thu.';

        return ['status' => true, 'message' => $message, 'matched' => $matched, 'skipped' => $skipped];
    }

    /**
     * Kiểm tra giao dịch trên SePay cho đúng một phiếu thu (có giới hạn 5 giây mỗi lần kiểm tra).
     *
     * @param Invoice $invoice
     * @param User|null $actor
     * @return array{status: bool, paid: bool, matched: int, received_amount: int, cooldown: int, http_status: int, message: string, invoice: array<string, mixed>}
     */
    public function verifyInvoicePayment(Invoice $invoice, ?User $actor = null): array
    {
        $invoice->refresh();

        if (InvoiceStatus::isPaid($invoice->status) || $invoice->remaining() <= 0) {
            return $this->verifyResponse(true, true, 0, 0, 0, 200, 'Phiếu thu này đã thanh toán đủ.', $invoice);
        }

        if (!InvoiceStatus::isIssued($invoice->status)) {
            return $this->verifyResponse(false, false, 0, 0, 0, 422, 'Phiếu thu hiện không ở trạng thái chờ thanh toán.', $invoice);
        }

        $throttleKey = $this->verifyThrottleKey($invoice->id);
        if (RateLimiter::tooManyAttempts($throttleKey, 1)) {
            $wait = max(1, RateLimiter::availableIn($throttleKey));

            return $this->verifyResponse(false, false, 0, 0, $wait, 429, "Vui lòng đợi {$wait} giây trước khi xác nhận lại.", $invoice);
        }

        $mode = $this->mode();
        if ($mode === self::MODE_WEBHOOK) {
            return $this->verifyResponse(false, false, 0, 0, 0, 422, 'Hệ thống tự cập nhật khi nhận được tiền, không cần xác nhận. Vui lòng tải lại trang để xem.', $invoice);
        }
        if ($mode === self::MODE_OFF) {
            return $this->verifyResponse(false, false, 0, 0, 0, 503, 'Hệ thống chưa bật kiểm tra tự động qua SePay.', $invoice);
        }

        // Tính cooldown 5 giây từ lúc gọi API để tránh spam yêu cầu lên SePay.
        RateLimiter::hit($throttleKey, self::VERIFY_COOLDOWN_SECONDS);

        $fetched = $this->fetchIncomingTransactions();
        if (!$fetched['status']) {
            return $this->verifyResponse(false, false, 0, 0, self::VERIFY_COOLDOWN_SECONDS, 502, $fetched['message'], $invoice);
        }

        $matched = 0;
        $receivedAmount = 0;

        foreach ($fetched['transactions'] as $tx) {
            if ($this->extractInvoiceCode($tx['content']) !== $invoice->code) {
                continue;
            }

            $result = $this->processTransaction($tx, $actor);
            if ($result['matched'] && isset($result['payment'])) {
                $matched++;
                $receivedAmount += $result['payment']->amount;
            }
        }

        $invoice->refresh();

        if (InvoiceStatus::isPaid($invoice->status) || $invoice->remaining() <= 0) {
            RateLimiter::clear($throttleKey);

            return $this->verifyResponse(
                true,
                true,
                $matched,
                $receivedAmount,
                0,
                200,
                'Đã nhận được tiền chuyển khoản, phiếu thu đã cập nhật sang Đã thu đủ.',
                $invoice
            );
        }

        if ($matched > 0) {
            $receivedFormatted = number_format($receivedAmount, 0, ',', '.').' đ';
            $remainingFormatted = number_format($invoice->remaining(), 0, ',', '.').' đ';

            return $this->verifyResponse(
                true,
                false,
                $matched,
                $receivedAmount,
                self::VERIFY_COOLDOWN_SECONDS,
                200,
                "Đã nhận {$receivedFormatted}, phiếu thu còn thiếu {$remainingFormatted}.",
                $invoice
            );
        }

        return $this->verifyResponse(
            true,
            false,
            0,
            0,
            self::VERIFY_COOLDOWN_SECONDS,
            200,
            'Chưa tìm thấy giao dịch khớp phiếu thu này. Nếu bạn vừa chuyển, vui lòng đợi vài giây rồi bấm Xác nhận lại.',
            $invoice
        );
    }

    /**
     * Số giây còn lại của cooldown xác nhận cho một phiếu thu (0 nếu bấm được ngay).
     *
     * @param int $invoiceId
     * @return int
     */
    public function verifyCooldownRemaining(int $invoiceId): int
    {
        $key = $this->verifyThrottleKey($invoiceId);

        return RateLimiter::tooManyAttempts($key, 1) ? max(0, RateLimiter::availableIn($key)) : 0;
    }

    /**
     * Kéo danh sách giao dịch tiền vào gần nhất từ SePay User API v2 và chuẩn hóa định dạng.
     *
     * @return array{status: bool, message: string, transactions: array<int, array{id: string, transfer_type: string, amount: int, account_number: string, content: string, transaction_date: string, reference: string}>}
     */
    private function fetchIncomingTransactions(): array
    {
        if (!$this->isConfigured()) {
            return ['status' => false, 'message' => 'Chưa cấu hình SEPAY_API_TOKEN trong .env.', 'transactions' => []];
        }

        $endpoint = rtrim((string) config('services.sepay.base_url', 'https://userapi.sepay.vn/v2'), '/').'/transactions';

        try {
            $response = Http::withToken((string) config('services.sepay.api_token'))
                ->acceptJson()
                ->timeout((int) config('services.sepay.timeout', 15))
                ->get($endpoint, [
                    'transfer_type' => 'in',
                    'per_page' => self::DEFAULT_PER_PAGE
                ]);
        } catch (ConnectionException $e) {
            Log::warning('SePay API unreachable: '.$e->getMessage());

            return ['status' => false, 'message' => 'Không kết nối được SePay, vui lòng thử lại sau.', 'transactions' => []];
        }

        if (!$response->successful()) {
            Log::warning('SePay API error', ['status' => $response->status(), 'body' => $response->json()]);

            $message = $response->status() === 401
                ? 'API Token SePay không hợp lệ hoặc đã hết hạn.'
                : 'SePay phản hồi lỗi, vui lòng thử lại sau.';

            return ['status' => false, 'message' => $message, 'transactions' => []];
        }

        $transactions = [];
        foreach ($response->json('data', []) as $item) {
            if (!is_array($item)) {
                continue;
            }

            $transactions[] = [
                'id' => (string) ($item['id'] ?? ''),
                'transfer_type' => strtolower((string) ($item['transfer_type'] ?? '')),
                'amount' => (int) round((float) ($item['amount_in'] ?? 0)),
                'account_number' => (string) ($item['account_number'] ?? ''),
                'content' => (string) ($item['transaction_content'] ?? ''),
                'transaction_date' => (string) ($item['transaction_date'] ?? ''),
                'reference' => (string) ($item['reference_number'] ?? '')
            ];
        }

        return ['status' => true, 'message' => '', 'transactions' => $transactions];
    }

    /**
     * @param int $invoiceId
     * @return string
     */
    private function verifyThrottleKey(int $invoiceId): string
    {
        return 'sepay:verify:invoice:'.$invoiceId;
    }

    /**
     * @param bool $status
     * @param bool $paid
     * @param int $matched
     * @param int $receivedAmount
     * @param int $cooldown
     * @param int $httpStatus
     * @param string $message
     * @param Invoice $invoice
     * @return array{status: bool, paid: bool, matched: int, received_amount: int, cooldown: int, http_status: int, message: string, invoice: array<string, mixed>}
     */
    private function verifyResponse(bool $status, bool $paid, int $matched, int $receivedAmount, int $cooldown, int $httpStatus, string $message, Invoice $invoice): array
    {
        return [
            'status' => $status,
            'paid' => $paid,
            'matched' => $matched,
            'received_amount' => $receivedAmount,
            'cooldown' => $cooldown,
            'http_status' => $httpStatus,
            'message' => $message,
            'invoice' => [
                'id' => $invoice->id,
                'code' => $invoice->code,
                'status' => $invoice->status,
                'total' => $invoice->total,
                'paid_amount' => $invoice->paid_amount,
                'remaining' => $invoice->remaining()
            ]
        ];
    }

    /**
     * Xử lý payload giao dịch đẩy tới từ Webhook SePay.
     *
     * @param array<string, mixed> $payload
     * @return array{matched: bool, reason: string, payment?: Payment}
     */
    public function processWebhook(array $payload): array
    {
        $result = $this->processTransaction([
            'id' => (string) ($payload['id'] ?? ''),
            'transfer_type' => strtolower((string) ($payload['transferType'] ?? '')),
            'amount' => (int) round((float) ($payload['transferAmount'] ?? 0)),
            'account_number' => (string) ($payload['accountNumber'] ?? ''),
            'sub_account' => (string) ($payload['subAccount'] ?? ''),
            'content' => (string) ($payload['content'] ?? ''),
            'transaction_date' => (string) ($payload['transactionDate'] ?? ''),
            'reference' => (string) ($payload['referenceCode'] ?? '')
        ], null);

        // Tiền đã vào tài khoản nhưng không gạch được phiếu nào: để lại dấu vết để đối chiếu tay.
        if (in_array($result['reason'], self::UNMATCHED_REASONS, true)) {
            Log::warning('SePay webhook unmatched transaction', [
                'reason' => $result['reason'],
                'id' => $payload['id'] ?? null,
                'reference' => $payload['referenceCode'] ?? null,
                'amount' => $payload['transferAmount'] ?? null
            ]);
        }

        return $result;
    }

    /**
     * Đối soát một giao dịch đã chuẩn hóa vào phiếu thu tương ứng.
     *
     * @param array{id: string, transfer_type: string, amount: int, account_number: string, sub_account?: string, content: string, transaction_date: string, reference: string} $tx
     * @param User|null $actor
     * @return array{matched: bool, reason: string, payment?: Payment}
     */
    private function processTransaction(array $tx, ?User $actor = null): array
    {
        if ($tx['transfer_type'] !== 'in' || $tx['amount'] <= 0) {
            return ['matched' => false, 'reason' => 'ignored_transaction'];
        }

        if (!$this->matchesConfiguredAccount($tx['account_number'], $tx['sub_account'] ?? '')) {
            return ['matched' => false, 'reason' => 'account_mismatch'];
        }

        $externalRef = $this->buildExternalRef($tx['id'], $tx['reference']);
        if ($externalRef === null) {
            return ['matched' => false, 'reason' => 'missing_identifier'];
        }

        if ($this->paymentRepository->existsByExternalRef($externalRef)) {
            return ['matched' => false, 'reason' => 'duplicate'];
        }

        $invoiceCode = $this->extractInvoiceCode($tx['content']);
        if ($invoiceCode === null) {
            return ['matched' => false, 'reason' => 'no_invoice_code'];
        }

        $invoice = $this->invoiceRepository->findByCode($invoiceCode);
        if (!$invoice || !InvoiceStatus::isIssued($invoice->status) || $invoice->remaining() <= 0) {
            return ['matched' => false, 'reason' => 'invoice_not_payable'];
        }

        try {
            DB::beginTransaction();

            $locked = $this->invoiceRepository->findForUpdate($invoice->id);
            if ($this->paymentRepository->existsByExternalRef($externalRef)) {
                DB::rollBack();

                return ['matched' => false, 'reason' => 'duplicate'];
            }
            if (!InvoiceStatus::isIssued($locked->status) || $locked->remaining() <= 0) {
                DB::rollBack();

                return ['matched' => false, 'reason' => 'invoice_not_payable'];
            }

            $remaining = $locked->remaining();
            $applyAmount = min($tx['amount'], $remaining);
            $note = $this->buildNote($tx['reference'] !== '' ? $tx['reference'] : $tx['id'], $tx['amount'] - $applyAmount);
            $paidAt = $this->resolvePaidAt($tx['transaction_date']);

            $payment = $this->paymentService->applyLocked(
                $locked,
                $applyAmount,
                PaymentMethod::Transfer->value,
                $paidAt,
                $note,
                $actor,
                $externalRef
            );

            DB::commit();

            return ['matched' => true, 'reason' => 'matched', 'payment' => $payment];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('SePay process transaction error: '.$e->getMessage(), ['external_ref' => $externalRef]);

            return ['matched' => false, 'reason' => self::REASON_ERROR];
        }
    }

    /**
     * Chỉ nhận giao dịch vào đúng số tài khoản đang cài (nếu đã cài tài khoản nhận tiền).
     * Tài khoản đang cài có thể là tài khoản ảo (VA), khi đó SePay gửi số VA ở subAccount.
     *
     * @param string $incomingAccount
     * @param string $subAccount
     * @return bool
     */
    private function matchesConfiguredAccount(string $incomingAccount, string $subAccount): bool
    {
        $configured = $this->accountService->getAccount();
        if (!$configured || $incomingAccount === '') {
            return true;
        }

        $normalize = fn (string $account) => preg_replace('/\s+/', '', strtoupper($account));

        return in_array($normalize($configured->account_number), [$normalize($incomingAccount), $normalize($subAccount)], true);
    }

    /**
     * Ưu tiên dùng mã tham chiếu ngân hàng để Webhook và API v2 không ghi trùng cùng một giao dịch.
     *
     * @param string $id
     * @param string $reference
     * @return string|null
     */
    private function buildExternalRef(string $id, string $reference): ?string
    {
        $cleanRef = trim($reference);
        if ($cleanRef !== '') {
            return mb_substr('sepay:ref:'.$cleanRef, 0, self::MAX_EXTERNAL_REF_LENGTH);
        }

        $cleanId = trim($id);
        if ($cleanId !== '') {
            return mb_substr('sepay:id:'.$cleanId, 0, self::MAX_EXTERNAL_REF_LENGTH);
        }

        return null;
    }

    /**
     * Tạo ghi chú gọn gàng cho biên lai đối soát tự động.
     *
     * @param string $refCode
     * @param int $overpaid
     * @return string
     */
    private function buildNote(string $refCode, int $overpaid): string
    {
        $note = $refCode !== '' ? "SePay tự động, mã GD {$refCode}" : 'SePay tự động';
        if ($overpaid > 0) {
            $note .= ', khách chuyển dư '.number_format($overpaid, 0, ',', '.').' đ';
        }

        return mb_substr($note, 0, 500);
    }

    /**
     * Chuyển ngày giao dịch từ SePay (giờ Việt Nam) sang Y-m-d hợp lệ với ngày hiện tại của ứng dụng.
     *
     * @param string $transactionDate
     * @return string
     */
    private function resolvePaidAt(string $transactionDate): string
    {
        $today = now()->toDateString();
        if (trim($transactionDate) === '') {
            return $today;
        }

        try {
            $parsed = Carbon::parse($transactionDate, ReminderService::BUSINESS_TIMEZONE)->toDateString();

            return $parsed > $today ? $today : $parsed;
        } catch (\Exception) {
            return $today;
        }
    }
}
