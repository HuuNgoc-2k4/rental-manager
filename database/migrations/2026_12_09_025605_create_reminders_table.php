<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reminders', function (Blueprint $table) {
            $table->id();
            // Khóa chống gửi trùng, ví dụ "overdue:12:0" (phiếu thu 12, đợt nhắc đầu). Chỉ dòng status=sent mới chặn gửi lại.
            $table->string('dedupe_key', 80)->index();
            $table->string('type', 30);
            $table->unsignedBigInteger('invoice_id')->nullable()->index();
            $table->unsignedBigInteger('contract_id')->index();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->string('channel', 20)->default('email');
            $table->string('recipient', 150)->nullable();
            $table->string('status', 20);
            $table->string('subject', 200);
            $table->string('error', 500)->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminders');
    }
};
