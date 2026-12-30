<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 升级时把顶部那一排分类（「全部顶级分类」自动组）收进 Products 的分类大菜单；回滚时恢复。
 */
class MenuDropdownMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATION = 'database/migrations/2027_01_10_000000_add_dropdown_to_menu_items_table.php';

    /**
     * @return list<string>
     */
    private function topLevel(): array
    {
        return DB::table('menu_items')->whereNull('parent_id')->orderBy('sort_order')->orderBy('id')
            ->get()->map(fn ($row) => $row->type.':'.($row->route_key ?? $row->label))->all();
    }

    public function test_the_old_default_menu_moves_the_categories_into_products(): void
    {
        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);

        $this->assertFalse(Schema::hasColumn('menu_items', 'dropdown'));
        $before = $this->topLevel();
        $this->assertSame(['route:products', 'group:categories', 'route:projects', 'route:quote', 'route:blog', 'group:header_pages'], $before);

        Artisan::call('migrate', ['--path' => self::MIGRATION]);

        $this->assertSame(['route:products', 'route:projects', 'route:quote', 'route:blog', 'group:header_pages'], $this->topLevel());
        $products = DB::table('menu_items')->where('route_key', 'products')->sole();
        $this->assertSame('mega', $products->dropdown);
        $this->assertTrue((bool) $products->auto_children);
        $this->assertSame('list', DB::table('menu_items')->where('route_key', 'blog')->value('dropdown'));

        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);

        $this->assertSame($before, $this->topLevel());
        $this->assertFalse((bool) DB::table('menu_items')->where('route_key', 'products')->value('auto_children'));
        $this->assertFalse(Schema::hasColumn('menu_items', 'dropdown'));
    }

    public function test_products_is_created_where_the_category_group_was(): void
    {
        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);
        DB::table('menu_items')->where('route_key', 'products')->delete();

        Artisan::call('migrate', ['--path' => self::MIGRATION]);

        $this->assertSame(['route:products', 'route:projects', 'route:quote', 'route:blog', 'group:header_pages'], $this->topLevel());
        $this->assertSame('mega', DB::table('menu_items')->where('route_key', 'products')->value('dropdown'));
    }

    public function test_a_menu_changed_by_hand_is_left_alone(): void
    {
        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);
        DB::table('menu_items')->where('route_key', 'categories')->delete();
        DB::table('menu_items')->insert(['type' => 'link', 'label' => 'Catalog', 'url' => '/catalog.pdf', 'sort_order' => 9, 'is_active' => true]);
        $before = $this->topLevel();

        Artisan::call('migrate', ['--path' => self::MIGRATION]);

        $this->assertSame($before, $this->topLevel());
        $this->assertSame(['list'], DB::table('menu_items')->distinct()->pluck('dropdown')->all());
        $this->assertFalse((bool) DB::table('menu_items')->where('route_key', 'products')->value('auto_children'));
    }
}
