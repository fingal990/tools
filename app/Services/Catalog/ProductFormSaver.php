<?php

namespace App\Services\Catalog;

use App\Http\Requests\Admin\ProductRequest;
use App\Models\Product;
use App\Models\ProductSpec;
use App\Support\Admin\HasManySync;
use Illuminate\Support\Facades\DB;

/**
 * 保存商品表单（完整编辑页和新建向导）：只写入这次提交了的区块（ProductRequest::sections()）。
 */
final class ProductFormSaver
{
    /**
     * 新建商品。只提交了部分区块时（例如向导第一步），其余字段用默认值：价格 0、未上架。
     *
     * @param  array<string, mixed>  $extra
     */
    public function create(ProductRequest $request, array $extra = []): Product
    {
        return DB::transaction(function () use ($request, $extra): Product {
            $product = Product::query()->create([
                'price' => 0, 'quantity' => 0, 'images' => [], 'is_active' => false,
                ...$request->productData(),
                'spec_template_id' => $request->templateId(),
                ...$extra,
            ]);
            $this->saveSections($request, $product);

            return $product;
        });
    }

    public function update(ProductRequest $request, Product $product): void
    {
        DB::transaction(function () use ($request, $product): void {
            $product->update($request->productData());
            $this->saveSections($request, $product);
        });
    }

    /**
     * 分类、规格、阶梯价、报价配套、参数等附属数据：只保存这次提交了的区块，和商品在同一个事务里。
     */
    public function saveSections(ProductRequest $request, Product $product): void
    {
        $product->load('specTemplate');

        if ($request->hasSection('organize')) {
            $product->categories()->sync($request->categoryIds());
        }

        if ($request->hasSection('variants')) {
            HasManySync::sync($product->variants(), $request->variantRows());
        }

        if ($request->hasSection('pricing')) {
            HasManySync::sync($product->priceTiers(), $request->tierRows());
        }

        if ($request->hasSection('quote') && $product->usesQuoteComponents()) {
            HasManySync::sync($product->quoteComponents(), $request->componentRows());
        }

        if ($request->hasSection('specs')) {
            $this->saveSpecs($request, $product);
        }
    }

    /**
     * LED 核心参数（模板不用时不保存）、附加参数、参数备注和模板参数值。
     */
    private function saveSpecs(ProductRequest $request, Product $product): void
    {
        $spec = $request->specData() ?? [];

        if (! $product->usesLedSpecs()) {
            $spec = array_diff_key($spec, array_flip(ProductSpec::FIELDS));
        }

        if (array_filter($spec, fn ($value) => $value !== null) === []) {
            $product->spec()->delete();
        } else {
            $product->spec()->updateOrCreate([], $spec);
        }

        $values = $request->paramValues();

        foreach ($values as $fieldId => $value) {
            if ($value === null) {
                $product->specValues()->where('spec_template_field_id', $fieldId)->delete();
            } else {
                $product->specValues()->updateOrCreate(['spec_template_field_id' => $fieldId], ['value' => $value]);
            }
        }

        // 不属于现在模板的值（例如以前的模板留下的）
        $product->specValues()->whereNotIn('spec_template_field_id', array_keys($values))->delete();
    }
}
