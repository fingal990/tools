<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 分类和商品选用参数模板；商品填写的模板参数值存在 product_spec_values。
 *
 * 已有数据：点间距和箱体宽高都填了的商品（报价器里的箱体）设为「LED 箱体」模板，其余商品不设模板
 * （编辑页和以前一样显示全部区块）；LedCatalogSeeder 建的分类按 slug 绑定预设模板（子分类沿用上级）。
 */
return new class extends Migration
{
    /** LedCatalogSeeder 的顶级分类 slug => 模板 key。 */
    private const CATEGORY_TEMPLATES = [
        'rental-led-display' => 'led_cabinet',
        'fixed-installation-led-display' => 'led_cabinet',
        'transparent-led-display' => 'led_cabinet',
        'led-poster-display' => 'led_cabinet',
        'led-modules-accessories' => 'module_accessory',
    ];

    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->foreignId('spec_template_id')->nullable()->after('parent_id')->constrained()->nullOnDelete();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('spec_template_id')->nullable()->after('brand_id')->constrained()->nullOnDelete();
        });

        Schema::create('product_spec_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('spec_template_field_id')->constrained()->cascadeOnDelete();
            $table->string('value');
            $table->timestamps();

            $table->unique(['product_id', 'spec_template_field_id']);
            $table->index(['spec_template_field_id', 'value']);
        });

        $templates = DB::table('spec_templates')->whereNotNull('key')->pluck('id', 'key');

        if ($cabinet = $templates->get('led_cabinet')) {
            $cabinets = DB::table('product_specs')
                ->where('pixel_pitch', '>', 0)->where('cabinet_width', '>', 0)->where('cabinet_height', '>', 0)
                ->pluck('product_id');

            foreach ($cabinets->chunk(500) as $ids) {
                DB::table('products')->whereIn('id', $ids->all())->whereNull('spec_template_id')->update(['spec_template_id' => $cabinet]);
            }
        }

        foreach (self::CATEGORY_TEMPLATES as $slug => $key) {
            if ($id = $templates->get($key)) {
                DB::table('categories')->where('slug', $slug)->whereNull('spec_template_id')->update(['spec_template_id' => $id]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_spec_values');

        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('spec_template_id');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('spec_template_id');
        });
    }
};
