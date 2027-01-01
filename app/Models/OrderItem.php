<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A line of an order, a snapshot of what was bought. note: a short customer-facing remark on staff-created
 * orders (e.g. "Included in display price" for quote lines priced into the cabinets), shown to the customer.
 */
#[Fillable(['order_id', 'product_id', 'product_variant_id', 'name', 'variant_name', 'sku', 'note', 'unit_price', 'quantity', 'line_total', 'stock_reserved'])]
class OrderItem extends Model
{
    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_price' => 'integer',
            'quantity' => 'integer',
            'line_total' => 'integer',
            'stock_reserved' => 'boolean',
        ];
    }
}
