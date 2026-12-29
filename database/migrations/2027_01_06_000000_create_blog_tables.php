<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 博客：一级分类、文章（中英文、定时发布、浏览量）和文章关联的商品。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blog_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_zh')->nullable();
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->text('description_zh')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('blog_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blog_category_id')->nullable()->constrained('blog_categories')->nullOnDelete();
            $table->string('title');
            $table->string('title_zh')->nullable();
            $table->string('slug')->unique();
            $table->text('excerpt')->nullable();
            $table->text('excerpt_zh')->nullable();
            $table->longText('content')->nullable();
            $table->longText('content_zh')->nullable();
            $table->string('cover_image')->nullable();
            $table->string('meta_description', 500)->nullable();
            $table->string('meta_description_zh', 500)->nullable();
            $table->boolean('is_published')->default(false);
            $table->dateTime('published_at')->nullable()->index();
            $table->unsignedBigInteger('view_count')->default(0);
            $table->timestamps();

            $table->index(['is_published', 'published_at']);
        });

        Schema::create('blog_post_product', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blog_post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);

            $table->unique(['blog_post_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_post_product');
        Schema::dropIfExists('blog_posts');
        Schema::dropIfExists('blog_categories');
    }
};
