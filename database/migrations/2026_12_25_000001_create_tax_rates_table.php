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
        Schema::create('tax_rates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->char('country_code', 2);
            // Null means the whole country. A state-specific rate wins over it.
            $table->string('state', 100)->nullable();
            // Percent, e.g. 20.000 for 20 %.
            $table->decimal('rate', 6, 3);
            $table->boolean('applies_to_shipping')->default(true);
            $table->timestamps();
            $table->unique(['country_code', 'state']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tax_rates');
    }
};
