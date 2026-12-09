<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_accounts', function (Blueprint $table) {
            $table->id();
            // null = tài khoản dùng chung cho mọi khu chưa có tài khoản riêng; một khu chỉ có một dòng (service giữ ràng buộc này)
            $table->unsignedBigInteger('property_id')->nullable()->index();
            // Khóa trong config/vietqr.php (ngân hàng hoặc ví điện tử)
            $table->string('provider_code', 20);
            $table->string('account_number', 30);
            $table->string('account_name', 100);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_accounts');
    }
};
