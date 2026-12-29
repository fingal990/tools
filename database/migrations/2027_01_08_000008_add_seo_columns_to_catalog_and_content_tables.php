<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 独立 SEO 设置（TDK）：商品、分类、页面、博客文章补上 Keywords；页面和博客文章补上 SEO 标题；
 * 商品图片的 Alt 文字（image_alts 与 images 顺序一一对应）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('image_alts')->nullable()->after('images');
            $table->string('meta_keywords', 500)->nullable()->after('meta_title_zh');
            $table->string('meta_keywords_zh', 500)->nullable()->after('meta_keywords');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->string('meta_keywords', 500)->nullable()->after('meta_title_zh');
            $table->string('meta_keywords_zh', 500)->nullable()->after('meta_keywords');
        });

        foreach (['pages', 'blog_posts'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->string('meta_title')->nullable()->after('content_zh');
                $table->string('meta_title_zh')->nullable()->after('meta_title');
                $table->string('meta_keywords', 500)->nullable()->after('meta_title_zh');
                $table->string('meta_keywords_zh', 500)->nullable()->after('meta_keywords');
            });
        }
    }

    public function down(): void
    {
        foreach (['pages', 'blog_posts'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn(['meta_title', 'meta_title_zh', 'meta_keywords', 'meta_keywords_zh']);
            });
        }

        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn(['meta_keywords', 'meta_keywords_zh']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['image_alts', 'meta_keywords', 'meta_keywords_zh']);
        });
    }
};
