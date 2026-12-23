<?php

use App\Services\Manage\ReminderService;
use App\Services\Manage\SepayService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Chạy 8h sáng giờ Việt Nam (app timezone là UTC). Cần cron VPS: * * * * * php artisan schedule:run
Schedule::command('reminders:send')->dailyAt('08:00')->timezone(ReminderService::BUSINESS_TIMEZONE)->withoutOverlapping();
// Kéo giao dịch chuyển khoản mới từ SePay mỗi 2 phút (tự bỏ qua nếu chưa cấu hình SEPAY_API_TOKEN).
// Đã cấu hình SEPAY_WEBHOOK_SECRET thì SePay tự đẩy giao dịch về, không kéo nữa.
Schedule::command('sepay:sync')->everyTwoMinutes()->withoutOverlapping()->skip(fn () => app(SepayService::class)->isWebhookConfigured());
