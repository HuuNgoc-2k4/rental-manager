<?php

namespace App\Console\Commands;

use App\Services\Manage\SepayService;
use Illuminate\Console\Command;

class SyncSepayPayments extends Command
{
    protected $signature = 'sepay:sync';

    protected $description = 'Đồng bộ giao dịch chuyển khoản mới từ SePay và tự động gạch nợ phiếu thu';

    /**
     * @param SepayService $sepayService
     * @return int
     */
    public function handle(SepayService $sepayService): int
    {
        if (!$sepayService->isConfigured()) {
            $this->line('Bỏ qua: chưa cấu hình SEPAY_API_TOKEN.');

            return self::SUCCESS;
        }

        $result = $sepayService->syncRecentTransactions();
        if (!$result['status']) {
            $this->error($result['message']);

            return self::FAILURE;
        }

        $this->info($result['message']);

        return self::SUCCESS;
    }
}
