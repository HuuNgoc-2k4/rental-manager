<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            // Đổi phòng: hợp đồng cũ kết thúc, hợp đồng mới trỏ về hợp đồng cũ để giữ chuỗi lịch sử.
            $table->unsignedBigInteger('previous_contract_id')->nullable()->index()->after('room_id');
        });
    }

    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropColumn('previous_contract_id');
        });
    }
};
