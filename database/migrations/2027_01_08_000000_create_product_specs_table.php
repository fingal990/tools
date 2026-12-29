<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * LED 显示屏参数（与商品一对一）。参与报价计算、筛选和对比的是固定字段，
 * 其余说明性参数放在 extra（[{label, value}] 列表）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_specs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('model', 100)->nullable();
            $table->decimal('pixel_pitch', 6, 3)->nullable()->index();
            $table->string('led_type', 50)->nullable();
            $table->string('encapsulation', 10)->nullable()->index();
            $table->string('environment', 10)->nullable()->index();
            $table->unsignedSmallInteger('module_width')->nullable();
            $table->unsignedSmallInteger('module_height')->nullable();
            $table->unsignedSmallInteger('cabinet_width')->nullable();
            $table->unsignedSmallInteger('cabinet_height')->nullable();
            $table->decimal('cabinet_weight', 7, 2)->nullable();
            $table->unsignedSmallInteger('max_power')->nullable();
            $table->unsignedSmallInteger('avg_power')->nullable();
            $table->string('brightness', 100)->nullable();
            $table->string('refresh_rate', 100)->nullable();
            $table->string('ip_rating', 50)->nullable();
            $table->string('service_access', 150)->nullable();
            $table->json('extra')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_specs');
    }
};
