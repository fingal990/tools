<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\ProductPriceTier;
use App\Models\ProductSpecValue;
use App\Models\ProductVariant;
use App\Models\QuoteComponent;
use Illuminate\Support\Facades\DB;

/**
 * 复制商品：字段、分类、参数模板、LED 参数、模板参数值、阶梯价、规格和报价配套都复制。
 * 新商品名称加「(Copy)」，网址名称重新生成，SKU 设为「原 SKU-COPY」（规格 SKU 清空），未上架、不在首页精选，没有评分。
 */
final class ProductDuplicator
{
    /**
     * 复制按钮确认框里的说明：名称和 SKU 会变成什么。
     */
    public static function summary(Product $source): string
    {
        return '名称加 (Copy)，'.($source->missingSku() ? 'SKU 留空' : 'SKU 设为『原 SKU-COPY』').'，规格 SKU 清空';
    }

    public function duplicate(Product $source): Product
    {
        $source->load(['categories', 'spec', 'specValues', 'priceTiers', 'variants', 'quoteComponents']);

        return DB::transaction(function () use ($source): Product {
            $copy = $source->replicate(['slug', 'sku', 'rating_avg', 'rating_count', 'setup_step', 'created_at', 'updated_at']);
            $copy->forceFill([
                'name' => $source->name.' (Copy)',
                'name_zh' => $source->name_zh ? $source->name_zh.'（副本）' : null,
                'slug' => null,
                // 原商品有 SKU：生成「原 SKU-COPY」（已存在时 -COPY-2…）；没有就留空，列表里显示「缺少 SKU」
                'sku' => $source->missingSku() ? null : Product::copySku((string) $source->sku),
                'is_active' => false,
                'is_featured' => false,
                'rating_avg' => 0,
                'rating_count' => 0,
                'setup_step' => null,
            ])->save();

            $copy->categories()->sync($source->categories->modelKeys());

            if ($source->spec) {
                $copy->spec()->create($source->spec->replicate(['product_id'])->attributesToArray());
            }

            $copy->specValues()->createMany($source->specValues->map(fn (ProductSpecValue $v) => [
                'spec_template_field_id' => $v->spec_template_field_id,
                'value' => $v->value,
            ])->all());

            $copy->priceTiers()->createMany($source->priceTiers->map(fn (ProductPriceTier $t) => $t->only(['min_quantity', 'price', 'sort_order']))->all());

            $copy->variants()->createMany($source->variants->map(fn (ProductVariant $v) => [
                ...$v->only(['name', 'name_zh', 'options', 'price', 'quantity', 'sort_order']),
                'sku' => null,
            ])->all());

            $copy->quoteComponents()->createMany($source->quoteComponents->map(fn (QuoteComponent $c) => $c->only([
                'name', 'name_zh', 'component_product_id', 'quantity_rule', 'rule_value', 'price_mode', 'unit', 'note', 'sort_order',
            ]))->all());

            return $copy;
        });
    }
}
