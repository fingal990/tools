<?php

namespace Tests\Feature\Catalog;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 升级时：箱体商品（点间距和箱体宽高都有）设为「LED 箱体」模板，LED 分类按 slug 绑定预设模板；回滚时删掉这些列。
 */
class SpecTemplateMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATION = 'database/migrations/2027_01_13_000001_add_spec_templates_to_catalog_tables.php';

    public function test_existing_cabinets_and_led_categories_get_the_preset_templates(): void
    {
        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);
        $this->assertFalse(Schema::hasColumn('products', 'spec_template_id'));

        $now = now();
        $product = fn (string $sku) => DB::table('products')->insertGetId(['name' => $sku, 'slug' => strtolower($sku), 'sku' => $sku, 'price' => 100, 'quantity' => 0, 'images' => '[]', 'created_at' => $now, 'updated_at' => $now]);
        $cabinet = $product('CAB');
        $module = $product('MOD');
        $plain = $product('PSU');
        DB::table('product_specs')->insert([
            ['product_id' => $cabinet, 'pixel_pitch' => 4.81, 'cabinet_width' => 500, 'cabinet_height' => 500, 'created_at' => $now, 'updated_at' => $now],
            ['product_id' => $module, 'pixel_pitch' => 4.81, 'cabinet_width' => null, 'cabinet_height' => null, 'created_at' => $now, 'updated_at' => $now],
        ]);
        $category = fn (string $slug) => DB::table('categories')->insertGetId(['name' => $slug, 'slug' => $slug, 'sort_order' => 0, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $rental = $category('rental-led-display');
        $accessories = $category('led-modules-accessories');
        $custom = $category('my-category');

        Artisan::call('migrate', ['--path' => self::MIGRATION]);

        $templates = DB::table('spec_templates')->pluck('id', 'key');
        $this->assertSame($templates['led_cabinet'], DB::table('products')->where('id', $cabinet)->value('spec_template_id'));
        $this->assertNull(DB::table('products')->where('id', $module)->value('spec_template_id'));
        $this->assertNull(DB::table('products')->where('id', $plain)->value('spec_template_id'));
        $this->assertSame($templates['led_cabinet'], DB::table('categories')->where('id', $rental)->value('spec_template_id'));
        $this->assertSame($templates['module_accessory'], DB::table('categories')->where('id', $accessories)->value('spec_template_id'));
        $this->assertNull(DB::table('categories')->where('id', $custom)->value('spec_template_id'));

        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);
        $this->assertFalse(Schema::hasTable('product_spec_values'));
        $this->assertFalse(Schema::hasColumn('categories', 'spec_template_id'));
        $this->assertSame(3, DB::table('products')->count());
    }
}
