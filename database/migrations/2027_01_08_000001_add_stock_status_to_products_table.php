<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 库存状态：现货（in_stock）或按订单生产（made_to_order，不限数量、不扣库存）。
 * order_items.stock_reserved 记录下单时是否扣了库存，取消订单时只退回扣过的。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('stock_status', 20)->default('in_stock')->after('quantity');
            $table->string('lead_time', 150)->nullable()->after('stock_status');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->boolean('stock_reserved')->default(true)->after('line_total');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('stock_reserved');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['stock_status', 'lead_time']);
        });
    }
};
