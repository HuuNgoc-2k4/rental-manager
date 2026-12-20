<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meter_readings', function (Blueprint $table) {
            // Số mô hình đọc từ ảnh, chỉ để đối chiếu với `reading` (số người xác nhận). Không bao giờ dùng để tính tiền.
            $table->decimal('suggested_reading', 12, 3)->nullable()->after('reading');
        });
    }

    public function down(): void
    {
        Schema::table('meter_readings', function (Blueprint $table) {
            $table->dropColumn('suggested_reading');
        });
    }
};
