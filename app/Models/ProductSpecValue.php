<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 商品填写的一个模板参数值（product_id + spec_template_field_id 唯一）。
 */
#[Fillable(['product_id', 'spec_template_field_id', 'value'])]
class ProductSpecValue extends Model
{
    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<SpecTemplateField, $this>
     */
    public function field(): BelongsTo
    {
        return $this->belongsTo(SpecTemplateField::class, 'spec_template_field_id');
    }
}
