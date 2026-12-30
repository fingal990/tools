<?php

namespace App\Models;

use App\Enums\PriceMode;
use App\Enums\QuantityRule;
use App\Models\Concerns\HasLocalizedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a cabinet's quotation bill of materials: power supplies,
 * receiving cards, cables, flight cases, optional controllers...
 */
#[Fillable(['product_id', 'name', 'name_zh', 'component_product_id', 'quantity_rule', 'rule_value', 'price_mode', 'unit', 'note', 'sort_order'])]
class QuoteComponent extends Model
{
    use HasLocalizedFields;

    /**
     * The cabinet this line belongs to.
     *
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * The accessory product that is sold for this line (power supply, cable...).
     *
     * @return BelongsTo<Product, $this>
     */
    public function component(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'component_product_id');
    }

    public function quantityFor(int $cabinets, int $pixels): ?int
    {
        return $this->quantity_rule->quantity($this->rule_value, $cabinets, $pixels);
    }

    public function ruleLabel(): string
    {
        return $this->quantity_rule->storefrontLabel($this->rule_value);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity_rule' => QuantityRule::class,
            'price_mode' => PriceMode::class,
            'rule_value' => 'integer',
            'sort_order' => 'integer',
        ];
    }
}
