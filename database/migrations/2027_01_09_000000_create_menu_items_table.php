<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 前台主导航菜单（最多三级）。建表后写入和升级前一样的默认菜单，前台外观不变：
 * Products、全部顶级分类（含子分类）、Projects、Get a Quote、Blog、勾选了「顶部导航」的页面。
 * target_id 不加外键：目标删除或下架时菜单项在前台自动隐藏。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('menu_items')->cascadeOnDelete();
            $table->string('type', 20);
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('route_key', 20)->nullable();
            $table->string('label', 100)->nullable();
            $table->string('label_zh', 100)->nullable();
            $table->string('url', 500)->nullable();
            $table->boolean('open_new_tab')->default(false);
            $table->boolean('auto_children')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['parent_id', 'sort_order']);
        });

        $now = now();
        // 「自动组」展开成多个同级项：全部启用的顶级分类（含子分类）、勾选了顶部导航的页面，
        // 以后新建的分类和页面自动出现，和升级前一样。
        $rows = [
            ['type' => 'route', 'route_key' => 'products'],
            ['type' => 'group', 'route_key' => 'categories'],
            ['type' => 'route', 'route_key' => 'projects'],
            ['type' => 'route', 'route_key' => 'quote'],
            ['type' => 'route', 'route_key' => 'blog'],
            ['type' => 'group', 'route_key' => 'header_pages'],
        ];

        DB::table('menu_items')->insert(array_map(fn (array $row, int $i) => [
            ...$row, 'is_active' => true, 'sort_order' => $i, 'created_at' => $now, 'updated_at' => $now,
        ], $rows, array_keys($rows)));
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_items');
    }
};
