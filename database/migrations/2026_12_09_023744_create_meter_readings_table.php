<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meter_readings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('room_meter_id')->index();
            // Kỳ chốt dạng YYYY-MM.
            $table->string('period', 7);
            // previous_reading / consumption là bản chụp lúc chốt để hóa đơn đã phát hành không đổi theo.
            $table->decimal('previous_reading', 12, 3);
            $table->decimal('reading', 12, 3);
            $table->decimal('consumption', 12, 3);
            // Ảnh đồng hồ làm bằng chứng, lưu ở disk private.
            $table->string('image_path')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->unique(['room_meter_id', 'period']);
            $table->index('period');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meter_readings');
    }
};
