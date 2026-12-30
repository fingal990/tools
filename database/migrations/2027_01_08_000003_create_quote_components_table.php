<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 报价配套清单：每个箱体商品配几个电源、接收卡、线材、航空箱等，在线报价器按它核算。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quote_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('name_zh')->nullable();
            $table->foreignId('component_product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('quantity_rule', 20);
            $table->unsignedInteger('rule_value')->nullable();
            $table->string('price_mode', 20);
            $table->string('unit', 20)->default('pcs');
            $table->string('note', 500)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_components');
    }
};
