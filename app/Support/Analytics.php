<?php

namespace App\Support;

use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;

/**
 * Google Analytics 4 e-commerce events for the current page.
 *
 * Events are written into the page and only sent after the customer
 * accepts analytics cookies; without consent the GA script never loads.
 */
class Analytics
{
    private const FLASH_KEY = 'analytics_events';

    /**
     * Events are kept on the request so they never leak into the next one.
     */
    private const REQUEST_KEY = 'analytics_events';

    public function __construct(private readonly StoreSettings $settings) {}

    public function measurementId(): ?string
    {
        return $this->settings->get('ga4_measurement_id') ?: null;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function add(string $event, array $params): void
    {
        $events = request()->attributes->get(self::REQUEST_KEY, []);
        $events[] = ['event' => $event, 'params' => $params];
        request()->attributes->set(self::REQUEST_KEY, $events);
    }

    /**
     * For events that happen right before a redirect, e.g. add_to_cart.
     *
     * @param  array<string, mixed>  $params
     */
    public function addAfterRedirect(string $event, array $params): void
    {
        if (! $this->measurementId()) {
            return;
        }

        session()->flash(self::FLASH_KEY, [...session(self::FLASH_KEY, []), ['event' => $event, 'params' => $params]]);
    }

    /**
     * @return list<array{event: string, params: array<string, mixed>}>
     */
    public function events(): array
    {
        if (! $this->measurementId()) {
            return [];
        }

        return [...session(self::FLASH_KEY, []), ...request()->attributes->get(self::REQUEST_KEY, [])];
    }

    public function viewItem(Product $product): void
    {
        $this->add('view_item', [
            'currency' => config('shop.currency'),
            'value' => $product->currentPrice() / 100,
            'items' => [$this->item($product, null, $product->currentPrice(), 1)],
        ]);
    }

    public function addToCart(CartItem $item, int $quantity): void
    {
        $this->addAfterRedirect('add_to_cart', [
            'currency' => config('shop.currency'),
            'value' => $item->unitPrice() * $quantity / 100,
            'items' => [$this->item($item->product, $item->variant, $item->unitPrice(), $quantity)],
        ]);
    }

    /**
     * @param  iterable<CartItem>  $items
     */
    public function beginCheckout(iterable $items, int $subtotal): void
    {
        $this->add('begin_checkout', [
            'currency' => config('shop.currency'),
            'value' => $subtotal / 100,
            'items' => collect($items)->map(fn (CartItem $item) => $this->item($item->product, $item->variant, $item->unitPrice(), $item->quantity))->values()->all(),
        ]);
    }

    /**
     * Sent once per order and browser session.
     */
    public function purchase(Order $order): void
    {
        $tracked = session('analytics_tracked_orders', []);

        if (in_array($order->id, $tracked, true)) {
            return;
        }

        session()->put('analytics_tracked_orders', [...$tracked, $order->id]);

        $this->add('purchase', [
            'transaction_id' => $order->number,
            'currency' => $order->currency,
            'value' => $order->total / 100,
            'tax' => $order->tax_total / 100,
            'shipping' => $order->shipping_total / 100,
            'coupon' => $order->coupon_code,
            'items' => $order->items->map(fn (OrderItem $item) => array_filter([
                'item_id' => $item->sku ?? (string) $item->product_id,
                'item_name' => $item->name,
                'item_variant' => $item->variant_name,
                'price' => $item->unit_price / 100,
                'quantity' => $item->quantity,
            ], fn ($value) => $value !== null))->values()->all(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function item(Product $product, ?ProductVariant $variant, int $unitPrice, int $quantity): array
    {
        return array_filter([
            'item_id' => $variant?->sku ?? $product->sku ?? (string) $product->id,
            'item_name' => $product->name,
            'item_variant' => $variant?->name,
            'item_brand' => $product->brand?->name,
            'price' => $unitPrice / 100,
            'quantity' => $quantity,
        ], fn ($value) => $value !== null);
    }
}
