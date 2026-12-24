<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            // Uppercase. Null for automatic promotions that need no code.
            $table->string('code', 50)->nullable()->unique();
            $table->string('name');
            // percent, fixed or free_shipping.
            $table->string('type', 20);
            // Percent (1-100) or cents, depending on the type.
            $table->unsignedInteger('value')->default(0);
            $table->unsignedInteger('min_subtotal')->nullable();
            // Applied without a code when the cart qualifies.
            $table->boolean('is_automatic')->default(false);
            $table->boolean('once_per_customer')->default(false);
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('times_used')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('coupon_id')->nullable()->after('tax_rate')->constrained()->nullOnDelete();
            $table->string('coupon_code', 50)->nullable()->after('coupon_id');
            // Total discount in cents, including free shipping.
            $table->unsignedInteger('discount_total')->default(0)->after('subtotal');
        });

        Schema::table('products', function (Blueprint $table) {
            // Limited-time sale: percent off the product and all its variants.
            $table->unsignedTinyInteger('sale_percent')->nullable()->after('compare_at_price');
            $table->timestamp('sale_starts_at')->nullable()->after('sale_percent');
            $table->timestamp('sale_ends_at')->nullable()->after('sale_starts_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['sale_percent', 'sale_starts_at', 'sale_ends_at']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('coupon_id');
            $table->dropColumn(['coupon_code', 'discount_total']);
        });

        Schema::dropIfExists('coupons');
    }
};
