<?php

namespace App\Console\Commands;

use App\Services\Manage\PaymentAccountService;
use Database\Seeders\ReportDemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Đưa hệ thống về đúng trạng thái đầu buổi demo (docs/kich-ban-demo.md). Xóa toàn bộ dữ liệu, chỉ giữ lại tài khoản nhận tiền.
 */
class ResetDemo extends Command
{
    /** Thư mục ảnh gắn với dữ liệu bị xóa: CCCD và ảnh đồng hồ. */
    private const IMAGE_DIRECTORIES = ['tenants', 'meter-readings'];

    protected $signature = 'demo:reset {--force : Xóa luôn, không hỏi lại}';

    protected $description = 'Xóa TOÀN BỘ dữ liệu và dựng lại bộ dữ liệu demo ban đầu';

    /**
     * @param PaymentAccountService $accountService
     * @return int
     */
    public function handle(PaymentAccountService $accountService): int
    {
        // 1. Hỏi lại, nêu rõ database sắp xóa
        $database = DB::getDatabaseName();
        $this->warn("Toàn bộ dữ liệu trong database \"{$database}\" (".config('app.env').') và ảnh CCCD, ảnh đồng hồ sẽ bị xóa, không khôi phục được.');
        if (!$this->option('force') && !$this->confirm('Tiếp tục?')) {
            $this->line('Đã dừng, dữ liệu giữ nguyên.');

            return self::FAILURE;
        }

        // 2. Giữ lại tài khoản nhận tiền thật để mã QR dùng được ngay, không phải cài lại sau mỗi buổi demo
        $account = Schema::hasTable('payment_accounts')
            ? $accountService->getAccount()?->only(['provider_code', 'account_number', 'account_name'])
            : null;

        // 3. Dựng lại database và dữ liệu demo
        if ($this->call('migrate:fresh', ['--force' => true]) !== self::SUCCESS) {
            return self::FAILURE;
        }
        foreach (self::IMAGE_DIRECTORIES as $directory) {
            Storage::disk()->deleteDirectory($directory);
        }
        if ($this->call('db:seed', ['--class' => ReportDemoSeeder::class, '--force' => true]) !== self::SUCCESS) {
            return self::FAILURE;
        }
        if ($account && !$accountService->save($account)['status']) {
            $this->warn("Chưa khôi phục được tài khoản nhận tiền {$account['account_number']}, hãy cài lại ở Cài đặt.");
        }

        $this->info('Đã về trạng thái đầu buổi demo. Đăng nhập admin@gmail.com, mật khẩu "password".');

        return self::SUCCESS;
    }
}
