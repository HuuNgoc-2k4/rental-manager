<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            // Mã giao dịch bên ngoài (vd: sepay:<id>) để chống ghi trùng khi nhận webhook / đồng bộ nhiều lần.
            $table->string('external_ref', 100)->nullable()->unique()->after('code');
            // Cho phép null khi khoản thu được ghi nhận tự động từ webhook hoặc cron (không có phiên đăng nhập).
            $table->unsignedBigInteger('received_by')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['external_ref']);
            $table->dropColumn('external_ref');
            $table->unsignedBigInteger('received_by')->nullable(false)->change();
        });
    }
};
