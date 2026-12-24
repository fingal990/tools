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
        Schema::create('shipping_zones', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // ISO 3166-1 alpha-2 codes, e.g. ["DE","FR"].
            $table->json('countries')->nullable();
            // Catch-all zone for countries that are in no other zone.
            $table->boolean('is_rest_of_world')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('shipping_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipping_zone_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            // Shown to customers, e.g. "5-10 business days".
            $table->string('description')->nullable();
            // Money in cents. Price = base_price + price_per_kg × started kilograms.
            $table->unsignedInteger('base_price')->default(0);
            $table->unsignedInteger('price_per_kg')->default(0);
            // Free when the cart subtotal reaches this amount.
            $table->unsignedInteger('free_over')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shipping_methods');
        Schema::dropIfExists('shipping_zones');
    }
};
