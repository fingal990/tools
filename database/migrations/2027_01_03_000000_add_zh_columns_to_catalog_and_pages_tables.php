<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('name_zh')->nullable()->after('name');
            $table->text('description_zh')->nullable()->after('description');
            $table->string('meta_title_zh')->nullable()->after('meta_title');
            $table->string('meta_description_zh', 500)->nullable()->after('meta_description');
        });

        Schema::table('brands', function (Blueprint $table) {
            $table->string('name_zh')->nullable()->after('name');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->string('name_zh')->nullable()->after('name');
            $table->string('short_description_zh', 500)->nullable()->after('short_description');
            $table->longText('description_zh')->nullable()->after('description');
            $table->string('meta_title_zh')->nullable()->after('meta_title');
            $table->string('meta_description_zh', 500)->nullable()->after('meta_description');
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->string('name_zh')->nullable()->after('name');
        });

        Schema::table('pages', function (Blueprint $table) {
            $table->string('title_zh')->nullable()->after('title');
            $table->longText('content_zh')->nullable()->after('content');
            $table->string('meta_description_zh', 500)->nullable()->after('meta_description');
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn(['name_zh', 'description_zh', 'meta_title_zh', 'meta_description_zh']);
        });

        Schema::table('brands', function (Blueprint $table) {
            $table->dropColumn(['name_zh']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['name_zh', 'short_description_zh', 'description_zh', 'meta_title_zh', 'meta_description_zh']);
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropColumn(['name_zh']);
        });

        Schema::table('pages', function (Blueprint $table) {
            $table->dropColumn(['title_zh', 'content_zh', 'meta_description_zh']);
        });
    }
};
