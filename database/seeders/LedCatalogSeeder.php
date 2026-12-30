<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\SpecTemplate;
use Illuminate\Database\Seeder;

/**
 * LED display category tree (rental, fixed, transparent, poster, modules and accessories).
 * Safe to run again: categories are matched by slug. Top-level categories get the preset
 * parameter templates (LED 箱体 / 模组及配件) when they have none yet; sub-categories inherit them.
 *
 *   php artisan db:seed --class=LedCatalogSeeder
 */
class LedCatalogSeeder extends Seeder
{
    /**
     * slug => [English, Chinese, children].
     *
     * @var array<string, array{0: string, 1: string, 2?: array<string, array{0: string, 1: string}>}>
     */
    public const TREE = [
        'rental-led-display' => ['Rental LED Display', '租赁屏', [
            'indoor-rental-led-display' => ['Indoor Rental LED Display', '室内租赁屏'],
            'outdoor-rental-led-display' => ['Outdoor Rental LED Display', '室外租赁屏'],
        ]],
        'fixed-installation-led-display' => ['Fixed Installation LED Display', '固装屏', [
            'indoor-fixed-led-display' => ['Indoor Fixed LED Display', '室内固装屏'],
            'outdoor-fixed-led-display' => ['Outdoor Fixed LED Display', '室外固装屏'],
        ]],
        'transparent-led-display' => ['Transparent LED Display', '透明屏'],
        'led-poster-display' => ['LED Poster Display', '海报屏'],
        'led-modules-accessories' => ['LED Modules & Accessories', '模组及配件', [
            'led-modules' => ['LED Modules', 'LED 模组'],
            'led-power-supplies' => ['Power Supplies', '电源'],
            'led-control-cards' => ['Control Cards & Video Processors', '控制卡与视频处理器'],
            'led-cables' => ['Cables', '线材'],
            'led-flight-cases' => ['Flight Cases', '航空箱'],
        ]],
    ];

    /**
     * Top-level slug => preset template key.
     *
     * @var array<string, string>
     */
    public const TEMPLATES = [
        'rental-led-display' => SpecTemplate::LED_CABINET,
        'fixed-installation-led-display' => SpecTemplate::LED_CABINET,
        'transparent-led-display' => SpecTemplate::LED_CABINET,
        'led-poster-display' => SpecTemplate::LED_CABINET,
        'led-modules-accessories' => SpecTemplate::MODULE_ACCESSORY,
    ];

    public function run(): void
    {
        $templates = SpecTemplate::query()->whereNotNull('key')->pluck('id', 'key');
        $position = 0;

        foreach (self::TREE as $slug => $node) {
            $parent = $this->category($slug, $node[0], $node[1], null, $position++);

            $templateId = $templates->get(self::TEMPLATES[$slug] ?? '');

            if ($templateId && $parent->spec_template_id === null) {
                $parent->update(['spec_template_id' => $templateId]);
            }

            foreach ($node[2] ?? [] as $childSlug => [$name, $nameZh]) {
                $this->category($childSlug, $name, $nameZh, $parent->id, $position++);
            }
        }
    }

    private function category(string $slug, string $name, string $nameZh, ?int $parentId, int $sort): Category
    {
        return Category::query()->firstOrCreate(['slug' => $slug], [
            'name' => $name,
            'name_zh' => $nameZh,
            'parent_id' => $parentId,
            'sort_order' => $sort,
            'is_active' => true,
            'meta_title' => $name,
        ]);
    }
}
