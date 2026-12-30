<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 参数模板：一组按分组排列的参数定义，分类和商品选用模板后，商品编辑页按模板显示参数输入框。
 * 模板的两个开关决定商品编辑页显示哪些区块：LED 核心参数（点间距、箱体尺寸等固定字段）和报价配套。
 * 这里同时写入三个预设模板（key 固定，后面的迁移和 Seeder 用 key 找它们）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spec_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->nullable()->unique();
            $table->string('name', 100);
            $table->string('description', 500)->nullable();
            $table->boolean('uses_led_specs')->default(false);
            $table->boolean('uses_quote_components')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('spec_template_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('spec_template_id')->constrained()->cascadeOnDelete();
            $table->string('group', 60)->nullable();
            $table->string('label', 100);
            $table->string('label_zh', 100)->nullable();
            $table->string('type', 10)->default('text');
            $table->string('unit', 20)->nullable();
            $table->json('options')->nullable();
            $table->string('placeholder', 150)->nullable();
            $table->boolean('show_in_compare')->default(true);
            $table->boolean('is_filterable')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $this->seedPresets();
    }

    public function down(): void
    {
        Schema::dropIfExists('spec_template_fields');
        Schema::dropIfExists('spec_templates');
    }

    private function seedPresets(): void
    {
        $now = now();
        $field = fn (string $group, string $label, string $zh, array $extra = []) => [
            'group' => $group, 'label' => $label, 'label_zh' => $zh, 'type' => 'text', 'unit' => null, 'options' => null,
            'placeholder' => null, 'show_in_compare' => true, 'is_filterable' => false, ...$extra,
        ];
        $select = fn (array $options) => ['type' => 'select', 'options' => json_encode($options, JSON_UNESCAPED_UNICODE), 'is_filterable' => true];

        $presets = [
            [
                'key' => 'led_cabinet', 'name' => 'LED 箱体', 'uses_led_specs' => true, 'uses_quote_components' => true,
                'description' => '租赁屏、固装屏等整箱销售的显示屏。填写点间距和箱体尺寸后可以用在线报价器自动核算。',
                'fields' => [
                    $field('结构', 'Cabinet material', '箱体材质', $select(['Die-casting aluminium', 'Aluminium', 'Iron', 'Magnesium alloy'])),
                    $field('电气', 'Screen input voltage', '屏体输入电压', ['placeholder' => '110-220V, 50/60Hz AC input']),
                    $field('电气', 'Module max power consumption', '模组最大功耗', ['placeholder' => '< 5V 7.5A']),
                    $field('控制', 'Control system', '控制系统', $select(['Novastar', 'Colorlight', 'Huidu', 'Linsn', 'Other'])),
                    $field('控制', 'Default receiving card', '默认接收卡', ['placeholder' => 'Huidu HD-R708']),
                    $field('显示', 'Grey scale', '灰度等级', ['placeholder' => '14-16 bit']),
                    $field('显示', 'Viewing angle', '可视角度', ['placeholder' => 'H 160° / V 140°']),
                    $field('显示', 'Pixel out of control rate', '失控率', ['placeholder' => '≤0.1‰']),
                    $field('环境', 'Working temperature / humidity', '工作温度 / 湿度', ['placeholder' => '-10℃ ~ +50℃ / 10%~85%']),
                    $field('环境', 'Lifespan', '使用寿命', ['type' => 'number', 'unit' => 'hours', 'placeholder' => '100000']),
                ],
            ],
            [
                'key' => 'module_accessory', 'name' => '模组及配件', 'uses_led_specs' => false, 'uses_quote_components' => false,
                'description' => '模组、接收卡、电源、线材、航空箱等配件。不显示 LED 核心参数和报价配套。',
                'fields' => [
                    $field('基本', 'Compatible with', '适用型号', ['placeholder' => 'P3.91 / P4.81 rental cabinets']),
                    $field('基本', 'Material', '材质'),
                    $field('基本', 'Input voltage', '输入电压', ['placeholder' => 'AC 100-240V']),
                    $field('基本', 'Dimensions', '尺寸', ['placeholder' => '250 x 250 mm']),
                    $field('基本', 'Package', '包装', ['placeholder' => 'Carton, 20 pcs per box']),
                ],
            ],
            [
                'key' => 'other', 'name' => '其他', 'uses_led_specs' => false, 'uses_quote_components' => false,
                'description' => '其他商品，只填附加参数。',
                'fields' => [],
            ],
        ];

        foreach ($presets as $position => $preset) {
            $fields = $preset['fields'];
            unset($preset['fields']);

            $templateId = DB::table('spec_templates')->insertGetId([...$preset, 'sort_order' => $position, 'created_at' => $now, 'updated_at' => $now]);

            foreach ($fields as $index => $row) {
                DB::table('spec_template_fields')->insert([...$row, 'spec_template_id' => $templateId, 'sort_order' => $index, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }
};
