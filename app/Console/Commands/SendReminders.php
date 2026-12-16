<?php

namespace App\Console\Commands;

use App\Services\Manage\ReminderService;
use Illuminate\Console\Command;

class SendReminders extends Command
{
    protected $signature = 'reminders:send';

    protected $description = 'Gửi email và Telegram nhắc phiếu thu sắp đến hạn / quá hạn và hợp đồng sắp hết hạn';

    /**
     * @param ReminderService $reminderService
     * @return int
     */
    public function handle(ReminderService $reminderService): int
    {
        $this->info($reminderService->summarize($reminderService->run()));

        return self::SUCCESS;
    }
}
