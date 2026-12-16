<?php

use App\Enums\Invoice\InvoiceStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->nullable()->unique();
            // Phiếu thu gắn hợp đồng (không gắn phòng): đổi hộ thì công nợ đi theo hộ cũ. room_id chỉ để lọc / báo cáo.
            $table->unsignedBigInteger('contract_id')->index();
            $table->unsignedBigInteger('room_id')->index();
            // Kỳ YYYY-MM, không unique vì phiếu thu đã hủy phải cho lập lại, service khóa hợp đồng để chặn trùng.
            $table->string('period', 7);
            // Khoảng ngày thực tính tiền (tháng ở lẻ: vào giữa tháng, trả phòng giữa tháng).
            $table->date('period_start');
            $table->date('period_end');
            $table->date('due_date');
            $table->string('status', 20)->default(InvoiceStatus::Draft->value)->index();
            // Tiền VND số nguyên.
            $table->bigInteger('total')->default(0);
            $table->unsignedBigInteger('paid_amount')->default(0);
            $table->text('note')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 500)->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->index(['contract_id', 'period']);
            $table->index(['period', 'status']);
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('invoice_id')->index();
            $table->string('type', 20);
            $table->string('description');
            // Diễn giải số liệu: "Chỉ số 120 → 210", "2 người × 30.000 đ".
            $table->string('detail')->nullable();
            $table->decimal('quantity', 12, 3)->default(1);
            $table->string('unit', 30)->nullable();
            // Có thể âm (giảm trừ).
            $table->bigInteger('unit_price')->default(0);
            $table->bigInteger('amount')->default(0);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
    }
};
