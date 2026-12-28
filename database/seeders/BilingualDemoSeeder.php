<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Seeder;

/**
 * Populates Chinese translations for existing catalog and CMS page records.
 */
class BilingualDemoSeeder extends Seeder
{
    public function run(): void
    {
        $categoryMap = [
            'Clothing' => ['name_zh' => '服装服饰', 'description_zh' => '精选高品质服饰与科技面料单品。'],
            'T-Shirts' => ['name_zh' => '短袖 T 恤', 'description_zh' => '舒适透气的日常与户外短袖系列。'],
            'Hoodies' => ['name_zh' => '连帽卫衣', 'description_zh' => '保暖挺括的科技棉连帽卫衣系列。'],
            'Jackets' => ['name_zh' => '机能夹克', 'description_zh' => '防风防水的多场景机能外套系列。'],
            'Accessories' => ['name_zh' => '数码配件', 'description_zh' => '高耐用度日常随行与办公配件。'],
            'Bags' => ['name_zh' => '背包箱包', 'description_zh' => '模块化收纳与轻量化通勤背包。'],
            'Hats' => ['name_zh' => '帽饰系列', 'description_zh' => '户外防晒与街头风格帽饰。'],
            'Home' => ['name_zh' => '智能家居', 'description_zh' => '提升空间光影与生活质感的家居好物。'],
            'Kitchen' => ['name_zh' => '厨房用品', 'description_zh' => '兼具设计与实用性的现代厨房器具。'],
            'Decor' => ['name_zh' => '空间装饰', 'description_zh' => '极简美学桌面与环境氛围装饰。'],
        ];

        Category::query()->each(function (Category $category) use ($categoryMap): void {
            $mapped = $categoryMap[$category->name] ?? null;

            $category->update([
                'name_zh' => $mapped['name_zh'] ?? ($category->name_zh ?: $category->name.'（中文）'),
                'description_zh' => $mapped['description_zh'] ?? ($category->description_zh ?: '精选优质商品分类，提供全球直发与售后保障。'),
            ]);
        });

        Brand::query()->each(function (Brand $brand, int $index): void {
            if (! $brand->name_zh) {
                $brand->update([
                    'name_zh' => $brand->name.' 科技',
                ]);
            }
        });

        $zhPrefixes = ['极光系列', '星辰 Pro', '量子版', '天枢系列', '矩阵 Max', '流光典藏'];
        $zhTypes = ['智能控光模块', '高显指照明套件', '工业级驱动电源', '全彩氛围灯带', '精密光学模组', '旗舰精选单品'];

        Product::query()->orderBy('id')->each(function (Product $product, int $index) use ($zhPrefixes, $zhTypes): void {
            $prefix = $zhPrefixes[$index % count($zhPrefixes)];
            $type = $zhTypes[$index % count($zhTypes)];

            $product->update([
                'name_zh' => $product->name_zh ?: "{$prefix} · {$type} #{$product->id}",
                'short_description_zh' => $product->short_description_zh ?: '采用高标准工艺与精密质检，支持全球物流直发与一年官方质保。',
                'description_zh' => $product->description_zh ?: "<p><strong>{$prefix} · {$type}</strong> 专为追求稳定性与高颜值的专业用户打造。</p><ul><li>严选核心元器件，性能稳定可靠</li><li>支持多国电压与全球快速配送</li><li>提供完善的技术支持与售后服务</li></ul>",
            ]);
        });

        ProductVariant::query()->each(function (ProductVariant $variant): void {
            $nameZh = str_replace('Size ', '尺码 ', $variant->name);
            $variant->update([
                'name_zh' => $variant->name_zh ?: $nameZh,
            ]);
        });

        $pageMap = [
            'privacy-policy' => [
                'title_zh' => '隐私政策',
                'content_zh' => '<h2>隐私保护承诺</h2><p>我们高度重视您的个人隐私与数据安全。本隐私政策说明了您在访问和使用本商城服务时，我们如何收集、使用和保护您的个人信息。</p><h3>信息收集与使用</h3><p>我们仅在完成订单处理、物流配送及客户服务所必需的范围内收集您的姓名、收货地址、邮箱与联系方式。</p>',
            ],
            'terms-of-service' => [
                'title_zh' => '服务条款',
                'content_zh' => '<h2>服务协议</h2><p>欢迎访问并使用本商城。下单前请仔细阅读以下服务条款。</p><h3>订单与支付</h3><p>所有订单均以实际库存与支付确认为准，我们支持多种主流国际支付方式。</p>',
            ],
            'shipping-returns' => [
                'title_zh' => '物流与退换货',
                'content_zh' => '<h2>全球配送说明</h2><p>订单确认付款后通常在 1-2 个工作日内安排发货，支持国际快递追踪。</p><h2>退换货政策</h2><p>签收后 14 天内如商品存在质量问题，可联系客服申请退换货服务。</p>',
            ],
            'contact' => [
                'title_zh' => '联系我们',
                'content_zh' => '<h2>客户支持</h2><p>如果您在选购、订单追踪或技术咨询方面需要帮助，欢迎通过邮件或在线工单与我们取得联系，我们的专业团队将在 24 小时内回复。</p>',
            ],
        ];

        Page::query()->each(function (Page $page) use ($pageMap): void {
            if (isset($pageMap[$page->slug])) {
                $page->update($pageMap[$page->slug]);
            }
        });
    }
}
