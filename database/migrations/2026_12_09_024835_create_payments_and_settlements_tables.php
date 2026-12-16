<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->nullable()->unique();
            $table->unsignedBigInteger('invoice_id')->index();
            $table->unsignedBigInteger('contract_id')->index();
            // Tiền VND số nguyên dương, thu nhầm thì hủy phiếu (voided_at), không xóa dòng.
            $table->unsignedBigInteger('amount');
            $table->string('method', 20);
            $table->date('paid_at');
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('received_by');
            $table->timestamp('voided_at')->nullable();
            $table->unsignedBigInteger('voided_by')->nullable();
            $table->string('void_reason', 500)->nullable();
            $table->timestamps();

            $table->index('paid_at');
        });

        Schema::create('deposit_settlements', function (Blueprint $table) {
            $table->id();
            // Mỗi hợp đồng tất toán đúng một lần.
            $table->unsignedBigInteger('contract_id')->unique();
            $table->unsignedBigInteger('deposit_amount');
            // Phần cọc trừ vào phiếu thu còn nợ (đã sinh biên lai method=deposit).
            $table->unsignedBigInteger('debt_deducted')->default(0);
            $table->unsignedBigInteger('damage_amount')->default(0);
            $table->unsignedBigInteger('damage_deducted')->default(0);
            $table->string('damage_note', 500)->nullable();
            $table->unsignedBigInteger('refund_amount')->default(0);
            // Còn nợ + hư hỏng vượt quá tiền cọc: khách vẫn phải trả thêm.
            $table->unsignedBigInteger('shortfall')->default(0);
            $table->timestamp('settled_at');
            $table->unsignedBigInteger('settled_by');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deposit_settlements');
        Schema::dropIfExists('payments');
    }
};
