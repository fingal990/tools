<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 首页轮播图。starts_at / ends_at 为空表示不限时间。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('title_zh')->nullable();
            $table->string('subtitle', 500)->nullable();
            $table->string('subtitle_zh', 500)->nullable();
            $table->string('button_text', 60)->nullable();
            $table->string('button_text_zh', 60)->nullable();
            $table->string('link', 500)->nullable();
            $table->string('image');
            $table->string('mobile_image')->nullable();
            $table->string('image_alt')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('banners');
    }
};
