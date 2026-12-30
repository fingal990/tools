<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 一级菜单的下拉样式（list 普通下拉 / mega 分类大菜单），并把顶部那一排分类收进 Products：
 * 有一级的「全部顶级分类」自动组时删掉它，Products 改成「自动显示全部商品分类」+ 分类大菜单
 * （没有 Products 时在原位置新建一个）。菜单被改过、没有这个自动组时只加列。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->string('dropdown', 10)->default('list')->after('auto_children');
        });

        $group = $this->topLevel()->where('type', 'group')->where('route_key', 'categories')->orderBy('sort_order')->orderBy('id')->first();

        if ($group === null) {
            return;
        }

        $products = $this->topLevel()->where('type', 'route')->where('route_key', 'products')->orderBy('sort_order')->orderBy('id')->first();
        // 自动组停用时前台本来就不显示分类，转换后也不显示
        $changes = ['auto_children' => (bool) $group->is_active, 'dropdown' => 'mega', 'updated_at' => now()];

        if ($products !== null) {
            DB::table('menu_items')->where('id', $products->id)->update($changes);
        } else {
            DB::table('menu_items')->insert([
                ...$changes,
                'type' => 'route',
                'route_key' => 'products',
                'is_active' => true,
                'open_new_tab' => false,
                'sort_order' => $group->sort_order,
                'created_at' => now(),
            ]);
        }

        DB::table('menu_items')->where('id', $group->id)->delete();
    }

    public function down(): void
    {
        $products = $this->topLevel()->where('type', 'route')->where('route_key', 'products')
            ->where('auto_children', true)->where('dropdown', 'mega')->orderBy('sort_order')->orderBy('id')->first();

        if ($products !== null) {
            // 自动组放回 Products 后面
            $this->topLevel()->where('sort_order', '>', $products->sort_order)->increment('sort_order');

            DB::table('menu_items')->insert([
                'type' => 'group',
                'route_key' => 'categories',
                'is_active' => true,
                'open_new_tab' => false,
                'auto_children' => false,
                'sort_order' => $products->sort_order + 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('menu_items')->where('id', $products->id)->update(['auto_children' => false, 'updated_at' => now()]);
        }

        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropColumn('dropdown');
        });
    }

    private function topLevel(): Builder
    {
        return DB::table('menu_items')->whereNull('parent_id');
    }
};
