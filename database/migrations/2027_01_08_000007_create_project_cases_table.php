<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 工程案例（Project Case）：项目图集、应用场景、屏幕规格和用到的商品。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_cases', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('title_zh')->nullable();
            $table->string('slug')->unique();
            $table->string('location', 150)->nullable();
            $table->string('country', 2)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('application', 60)->nullable()->index();
            $table->string('screen_spec')->nullable();
            $table->string('cover')->nullable();
            $table->json('images')->nullable();
            $table->json('image_alts')->nullable();
            $table->text('summary')->nullable();
            $table->text('summary_zh')->nullable();
            $table->longText('content')->nullable();
            $table->longText('content_zh')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_title_zh')->nullable();
            $table->string('meta_keywords', 500)->nullable();
            $table->string('meta_keywords_zh', 500)->nullable();
            $table->string('meta_description', 500)->nullable();
            $table->string('meta_description_zh', 500)->nullable();
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        Schema::create('project_case_product', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);

            $table->unique(['project_case_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_case_product');
        Schema::dropIfExists('project_cases');
    }
};
