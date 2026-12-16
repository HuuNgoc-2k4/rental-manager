<?php

namespace App\Services\Manage;

use App\Enums\Reminder\ReminderType;
use App\Mail\ReminderMail;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\Reminder;
use App\Models\Tenant;
use App\Repositories\Interfaces\ContractRepositoryInterface;
use App\Repositories\Interfaces\InvoiceRepositoryInterface;
use App\Repositories\Interfaces\ReminderRepositoryInterface;
use App\Services\BaseService;
use App\Services\Telegram\TelegramService;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Nhắc tự động qua email và Telegram cho chủ hộ: phiếu thu sắp đến hạn, phiếu thu quá hạn (lặp mỗi tuần), hợp đồng sắp hết hạn.
 * Mỗi nhắc có khóa chống trùng nên chạy lại cùng ngày (hoặc bấm tay) không gửi hai lần.
 */
class ReminderService extends BaseService
{
    /** Nhắc trước hạn thu bấy nhiêu ngày. */
    public const DUE_SOON_DAYS = 3;

    /** Phiếu thu quá hạn được nhắc lại sau mỗi bấy nhiêu ngày. */
    public const OVERDUE_REPEAT_DAYS = 7;

    /** Mốc nhắc hợp đồng sắp hết hạn (ngày còn lại), giảm dần. */
    public const EXPIRING_DAYS = [30, 7];

    /** Ngày nghiệp vụ tính theo giờ Việt Nam (app timezone là UTC). */
    public const BUSINESS_TIMEZONE = 'Asia/Ho_Chi_Minh';

    /**
     * @param Reminder $model
     * @param ReminderRepositoryInterface $reminderRepository
     * @param InvoiceRepositoryInterface $invoiceRepository
     * @param ContractRepositoryInterface $contractRepository
     * @param InvoiceService $invoiceService
     * @param TelegramService $telegramService
     */
    public function __construct(
        Reminder $model,
        protected ReminderRepositoryInterface $reminderRepository,
        protected InvoiceRepositoryInterface $invoiceRepository,
        protected ContractRepositoryInterface $contractRepository,
        protected InvoiceService $invoiceService,
        protected TelegramService $telegramService
    ) {
        parent::__construct($model);
    }

    /**
     * @param array{type?: string|null, status?: string|null} $filters
     * @return LengthAwarePaginator
     */
    public function getLog(array $filters): LengthAwarePaginator
    {
        return $this->reminderRepository->paginateLog($filters);
    }

    /**
     * Quét và gửi mọi nhắc đến hạn.
     *
     * @param Carbon|null $now Mốc thời gian (để test), mặc định là bây giờ
     * @return array{sent: int, failed: int, skipped: int}
     */
    public function run(?Carbon $now = null): array
    {
        $today = ($now ?? Carbon::now())->copy()->setTimezone(self::BUSINESS_TIMEZONE)->startOfDay();
        $result = ['sent' => 0, 'failed' => 0, 'skipped' => 0];

        foreach ([...$this->collectInvoiceReminders($today), ...$this->collectContractReminders($today)] as $candidate) {
            $outcome = $this->deliver($candidate);
            if ($outcome !== null) {
                $result[$outcome]++;
            }
        }

        return $result;
    }

    /**
     * @param array{sent: int, failed: int, skipped: int} $result
     * @return string
     */
    public function summarize(array $result): string
    {
        $text = "Đã gửi {$result['sent']} nhắc";
        if ($result['failed'] > 0) {
            $text .= ", {$result['failed']} lỗi";
        }
        if ($result['skipped'] > 0) {
            $text .= ", bỏ qua {$result['skipped']} (chủ hộ chưa có email hoặc Telegram)";
        }

        return $text.'.';
    }

    /**
     * @param Carbon $today
     * @return array<int, array<string, mixed>>
     */
    private function collectInvoiceReminders(Carbon $today): array
    {
        $candidates = [];

        foreach ($this->invoiceRepository->getOutstanding() as $invoice) {
            $due = Carbon::parse($invoice->due_date->toDateString(), self::BUSINESS_TIMEZONE);
            $daysLeft = (int) $today->diffInDays($due, false);
            $remaining = $this->vnd($invoice->remaining());
            $label = "{$invoice->code} (phòng {$invoice->room->name}, kỳ {$invoice->periodLabel()})";

            if ($daysLeft < 0) {
                $overdueDays = -$daysLeft;
                $bucket = intdiv($overdueDays - 1, self::OVERDUE_REPEAT_DAYS);
                $candidates[] = $this->candidate(ReminderType::Overdue, "overdue:{$invoice->id}:{$bucket}", $invoice->contract, $invoice,
                    "Phiếu thu {$invoice->code} đã quá hạn {$overdueDays} ngày",
                    "Phiếu thu {$label} còn nợ {$remaining}, hạn thu {$due->format('d/m/Y')} (đã quá hạn {$overdueDays} ngày). Vui lòng thanh toán sớm.");
            } elseif ($daysLeft <= self::DUE_SOON_DAYS) {
                $when = $daysLeft === 0 ? 'hôm nay' : "sau {$daysLeft} ngày";
                $candidates[] = $this->candidate(ReminderType::DueSoon, "due_soon:{$invoice->id}", $invoice->contract, $invoice,
                    "Phiếu thu {$invoice->code} sắp đến hạn",
                    "Phiếu thu {$label} còn nợ {$remaining}, hạn thu {$due->format('d/m/Y')} ({$when}).");
            }
        }

        return $candidates;
    }

    /**
     * @param Carbon $today
     * @return array<int, array<string, mixed>>
     */
    private function collectContractReminders(Carbon $today): array
    {
        $candidates = [];
        $horizon = max(self::EXPIRING_DAYS);

        foreach ($this->contractRepository->getExpiringBetween($today->toDateString(), $today->copy()->addDays($horizon)->toDateString()) as $contract) {
            $end = Carbon::parse($contract->end_date->toDateString(), self::BUSINESS_TIMEZONE);
            $daysLeft = (int) $today->diffInDays($end, false);
            // Chỉ nhắc mốc nhỏ nhất còn phủ được số ngày còn lại: vào ngày thứ 5 chỉ nhắc mốc 7, không nhắc cả mốc 30.
            $milestone = collect(self::EXPIRING_DAYS)->filter(fn ($days) => $daysLeft <= $days)->min();

            $candidates[] = $this->candidate(ReminderType::ContractExpiring, "contract_expiring:{$contract->id}:{$end->format('Ymd')}:{$milestone}", $contract, null,
                "Hợp đồng phòng {$contract->room->name} sắp hết hạn",
                "Hợp đồng thuê phòng {$contract->room->name} sẽ hết hạn ngày {$end->format('d/m/Y')} (còn {$daysLeft} ngày). Vui lòng liên hệ chủ nhà nếu muốn gia hạn.");
        }

        return $candidates;
    }

    /**
     * @param ReminderType $type
     * @param string $key
     * @param Contract $contract
     * @param Invoice|null $invoice
     * @param string $subject
     * @param string $body
     * @return array<string, mixed>
     */
    private function candidate(ReminderType $type, string $key, Contract $contract, ?Invoice $invoice, string $subject, string $body): array
    {
        return compact('type', 'key', 'contract', 'invoice', 'subject', 'body');
    }

    /**
     * Gửi một nhắc qua mọi kênh chủ hộ có (email, Telegram), mỗi kênh một dòng nhật ký.
     * Trả null nếu đã gửi trước đó (bỏ qua im lặng), sent nếu ít nhất một kênh gửi được.
     *
     * @param array<string, mixed> $candidate
     * @return string|null sent|failed|skipped
     */
    private function deliver(array $candidate): ?string
    {
        /** @var Contract $contract */
        $contract = $candidate['contract'];
        $tenant = $contract->contractTenants->first()?->tenant;
        $channels = $tenant ? $this->channelsOf($tenant) : [];

        if (!$tenant || !$channels) {
            return 'skipped';
        }
        if ($this->reminderRepository->wasSent($candidate['key'], $tenant->id)) {
            return null;
        }

        /** @var Invoice|null $invoice */
        $invoice = $candidate['invoice'];
        $body = $candidate['body'].($invoice ? $this->paymentNote($invoice) : '');
        $pdf = $invoice ? $this->renderPdf($invoice) : null;

        $log = [
            'dedupe_key' => $candidate['key'],
            'type' => $candidate['type']->value,
            'invoice_id' => $invoice?->id,
            'contract_id' => $contract->id,
            'tenant_id' => $tenant->id,
            'subject' => $candidate['subject']
        ];

        $anySent = false;
        foreach ($channels as $channel => $recipient) {
            try {
                if ($channel === Reminder::CHANNEL_TELEGRAM) {
                    $this->telegramService->send($recipient, $candidate['subject']."\n\n".$body, $pdf);
                } else {
                    Mail::to($recipient)->send(new ReminderMail($candidate['subject'], $tenant->full_name, $body, $pdf));
                }
                $this->reminderRepository->create($log + ['channel' => $channel, 'recipient' => $recipient, 'status' => Reminder::STATUS_SENT]);
                $anySent = true;
            } catch (\Throwable $e) {
                Log::error("Send reminder error ({$channel}): ".$e->getMessage());
                $this->reminderRepository->create($log + [
                    'channel' => $channel,
                    'recipient' => $recipient,
                    'status' => Reminder::STATUS_FAILED,
                    'error' => "Không gửi được qua {$channel}, xem log hệ thống."
                ]);
            }
        }

        return $anySent ? 'sent' : 'failed';
    }

    /**
     * Kênh nhận của khách: email, và Telegram khi đã cài bot token và có chat ID.
     *
     * @param Tenant $tenant
     * @return array<string, string> channel => recipient
     */
    private function channelsOf(Tenant $tenant): array
    {
        $channels = [];
        $email = $this->emailOf($tenant);
        if ($email) {
            $channels[Reminder::CHANNEL_EMAIL] = $email;
        }
        if ($tenant->telegram_chat_id && $this->telegramService->isConfigured()) {
            $channels[Reminder::CHANNEL_TELEGRAM] = $tenant->telegram_chat_id;
        }

        return $channels;
    }

    /**
     * Dòng hướng dẫn chuyển khoản (tài khoản nhận tiền + nội dung) để khách trả ngay không cần mở phiếu thu.
     *
     * @param Invoice $invoice
     * @return string rỗng nếu chưa cài tài khoản nhận tiền
     */
    private function paymentNote(Invoice $invoice): string
    {
        $qr = $this->invoiceService->getPaymentQr($invoice);

        return $qr
            ? "\n\nChuyển khoản: {$qr['bank_name']} - {$qr['account_number']} ({$qr['account_name']}), nội dung: {$qr['content']}. Phiếu thu đính kèm có mã QR."
            : '';
    }

    /**
     * Phiếu thu PDF đính kèm, lỗi dựng PDF không được chặn việc nhắc.
     *
     * @param Invoice $invoice
     * @return array{content: string, file_name: string}|null
     */
    private function renderPdf(Invoice $invoice): ?array
    {
        try {
            return $this->invoiceService->exportPdf($invoice);
        } catch (\Throwable $e) {
            Log::error('Render reminder invoice pdf error: '.$e->getMessage());

            return null;
        }
    }

    /**
     * @param Tenant $tenant
     * @return string|null
     */
    private function emailOf(Tenant $tenant): ?string
    {
        return $tenant->email ?: $tenant->user?->email;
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
