<?php

namespace App\Support\Admin;

use App\Models\Product;
use App\Models\SpecTemplate;

/**
 * 新建商品分步向导的步骤。每一步保存自己的区块（ProductRequest::SECTIONS）；模板不需要报价配套时跳过第 5 步。
 * products.setup_step 是还没完成的下一步，null 表示已完成。
 */
final class ProductSetup
{
    public const FIRST = 1;

    public const LAST = 6;

    /**
     * 步骤号 => [名称, 说明, 区块]。
     */
    public const STEPS = [
        1 => ['类型与分类', '选择商品放在哪些分类里、是哪种商品类型，再填写名称和 SKU。商品类型决定第 3 步要填哪些参数，以及有没有「报价配套」这一步。', ['basic', 'organize']],
        2 => ['图片与描述', '上传商品图片，填写简短描述和详细描述，顾客在前台商品页上看到这些内容。', ['media', 'description']],
        3 => ['参数', '按商品类型填写参数，显示在前台商品页的参数表里。', ['specs']],
        4 => ['价格与库存', '填写销售价格和库存。商品有不同尺寸、功率或颜色时，可以添加规格。', ['pricing', 'inventory', 'variants']],
        5 => ['报价配套', '列出在线报价器要和这个商品一起核算的配件。没有配件时可以不填。', ['quote']],
        6 => ['SEO 与上架', '填写搜索引擎里显示的标题和描述（可以留空），检查资料是否齐全，然后选择上架或暂不上架。', ['seo', 'status']],
    ];

    /**
     * 这个模板要走的步骤。
     *
     * @return list<int>
     */
    public static function steps(?SpecTemplate $template): array
    {
        $usesQuote = $template === null || $template->uses_quote_components;

        return array_values(array_filter(array_keys(self::STEPS), fn (int $step) => $step !== 5 || $usesQuote));
    }

    /**
     * @return list<string>
     */
    public static function sections(int $step): array
    {
        return self::STEPS[$step][2] ?? [];
    }

    public static function next(int $step, ?SpecTemplate $template): ?int
    {
        foreach (self::steps($template) as $candidate) {
            if ($candidate > $step) {
                return $candidate;
            }
        }

        return null;
    }

    public static function previous(int $step, ?SpecTemplate $template): ?int
    {
        $previous = null;

        foreach (self::steps($template) as $candidate) {
            if ($candidate >= $step) {
                break;
            }

            $previous = $candidate;
        }

        return $previous;
    }

    /**
     * 能直接打开的步骤：已经到过的（向导完成后都可以）。
     */
    public static function reachable(Product $product, int $step): bool
    {
        return in_array($step, self::steps($product->specTemplate), true)
            && ($product->setup_step === null || $step <= $product->setup_step);
    }

    /**
     * 上架前的检查：[名称, 是否完成, 在哪一步填写]。
     *
     * @return list<array{label: string, done: bool, step: int}>
     */
    public static function checklist(Product $product): array
    {
        $product->loadMissing(['spec', 'categories', 'variants', 'specTemplate']);
        $inStock = ! $product->tracksStock()
            || ($product->variants->isNotEmpty() ? $product->variants->sum('quantity') > 0 : $product->quantity > 0);

        return array_values(array_filter([
            ['label' => '所属分类', 'done' => $product->categories->isNotEmpty(), 'step' => 1],
            ['label' => '至少一张商品图片', 'done' => ($product->images ?? []) !== [], 'step' => 2],
            ['label' => '商品描述', 'done' => filled(strip_tags((string) $product->description)), 'step' => 2],
            $product->specTemplate?->uses_led_specs ? ['label' => '点间距和箱体尺寸', 'done' => (bool) $product->spec?->isCabinet(), 'step' => 3] : null,
            ['label' => '销售价格', 'done' => $product->price > 0, 'step' => 4],
            ['label' => '有库存或按订单生产', 'done' => $inStock, 'step' => 4],
        ]));
    }
}
