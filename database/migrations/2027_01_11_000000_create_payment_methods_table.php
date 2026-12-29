<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 后台 系统设置 → 支付方式：每种支付方式的开关、模式、密钥（APP_KEY 加密）和选项。
 * 没有记录的支付方式按 .env 配置工作，和升级前一样。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->string('code', 20)->primary();
            $table->boolean('is_enabled')->default(true);
            $table->string('mode', 10)->nullable();
            // Eloquent encrypted:array（密文），不要直接读写这一列
            $table->text('credentials')->nullable();
            $table->json('options')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_methods');
    }
};
