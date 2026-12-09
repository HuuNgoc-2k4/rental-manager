<?php

use App\Services\Manage\ReminderService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Chạy 8h sáng giờ Việt Nam (app timezone là UTC). Cần cron VPS: * * * * * php artisan schedule:run
Schedule::command('reminders:send')->dailyAt('08:00')->timezone(ReminderService::BUSINESS_TIMEZONE)->withoutOverlapping();
