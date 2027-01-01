<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Quote;
use App\Services\Checkout\CheckoutService;
use App\Support\StoreSettings;
use Illuminate\Support\Collection;

/**
 * The starting state of the 后台开单 form (admin/orders/form.blade.php → order-form.js): blank, from a quotation,
 * from an existing order, or what was typed before a validation error. Money is in dollars as the form shows it.
 *
 * Lines: product_id, product_variant_id, name, sku, unit_price, quantity, note, plus variant_name, tracks_stock and
 * stock (for the stock hint) looked up from the product.
 */
final class OrderDraft
{
    /**
     * Customer-facing note on quotation lines priced into the cabinets; the quotation PDF prints the same words.
     */
    public const INCLUDED_NOTE = 'Included in display price';

    public const DEFAULT_DEPOSIT_PERCENT = '30';

    /**
     * @return array<string, mixed>
     */
    public static function blank(): array
    {
        return [
            'customer' => ['email' => '', 'name' => '', 'company' => '', 'phone' => ''],
            'address' => array_fill_keys(CheckoutService::ADDRESS_FIELDS, ''),
            'items' => [],
            'optional' => [],
            'shipping_method_name' => '',
            'shipping_total' => '0.00',
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'deposit_percent' => self::DEFAULT_DEPOSIT_PERCENT,
            'deposit_amount' => '',
            'deposit_mode' => 'percent',
            'payment_terms' => (string) app(StoreSettings::class)->get('quote_payment_term'),
        ];
    }

    /**
     * From a quotation: the contact (or the linked account), the charged lines and the lines included in the cabinet
     * price (at 0 with INCLUDED_NOTE). Optional lines are listed separately and not added.
     *
     * @return array<string, mixed>
     */
    public static function fromQuote(Quote $quote): array
    {
        $state = self::blank();
        $user = $quote->user;
        [$first, $last] = self::splitName((string) ($user->name ?? $quote->name));
        $country = $user->country_code ?? $quote->country;

        $state['customer'] = [
            'email' => (string) ($user->email ?? $quote->email),
            'name' => (string) ($user->name ?? $quote->name),
            'company' => (string) ($user->company ?? $quote->company),
            'phone' => (string) ($user->phone ?? $quote->phone),
        ];
        $state['address'] = [
            ...$state['address'],
            'first_name' => $first,
            'last_name' => $last,
            'company' => $state['customer']['company'],
            'phone' => $state['customer']['phone'],
            'country_code' => $country && array_key_exists($country, config('countries')) ? $country : '',
        ];

        if ($address = $user?->addresses()->orderByDesc('is_default')->oldest('id')->first()) {
            $state['address'] = array_map(fn ($value) => (string) $value, $address->only(CheckoutService::ADDRESS_FIELDS));
        }

        foreach ($quote->items ?? [] as $item) {
            $mode = $item['price_mode'] ?? 'charged';
            $line = [
                'product_id' => $mode === 'charged' && ! empty($item['product_id']) ? (int) $item['product_id'] : null,
                'product_variant_id' => null,
                'name' => (string) $item['name'],
                'sku' => ($item['type'] ?? null) === 'cabinet' ? (string) ($quote->summary['sku'] ?? '') : '',
                'unit_price' => self::dollars($mode === 'charged' ? (int) ($item['unit_price'] ?? 0) : 0),
                'quantity' => max(1, (int) ($item['quantity'] ?? 1)),
                'note' => match ($mode) {
                    'included' => self::INCLUDED_NOTE,
                    'charged' => (string) ($item['note'] ?? ''),
                    default => '',
                },
            ];

            if ($mode === 'optional') {
                $state['optional'][] = $line;
            } else {
                $state['items'][] = $line;
            }
        }

        $state['items'] = self::withProducts($state['items']);

        return $state;
    }

    /**
     * An order being edited. Its reserved stock counts as available, because saving puts it back first.
     *
     * @return array<string, mixed>
     */
    public static function fromOrder(Order $order): array
    {
        $address = $order->shipping_address ?? [];

        return [
            ...self::blank(),
            'customer' => [
                'email' => (string) $order->email,
                'name' => (string) ($order->user->name ?? trim(($address['first_name'] ?? '').' '.($address['last_name'] ?? ''))),
                'company' => (string) ($order->user->company ?? $address['company'] ?? ''),
                'phone' => (string) ($order->user->phone ?? $address['phone'] ?? ''),
            ],
            'address' => array_map(fn ($value) => (string) $value, array_replace(array_fill_keys(CheckoutService::ADDRESS_FIELDS, ''), array_intersect_key($address, array_flip(CheckoutService::ADDRESS_FIELDS)))),
            'items' => self::withProducts($order->items->map(fn ($item) => [
                'product_id' => $item->product_id,
                'product_variant_id' => $item->product_variant_id,
                'name' => $item->name,
                'sku' => (string) $item->sku,
                'unit_price' => self::dollars($item->unit_price),
                'quantity' => $item->quantity,
                'note' => (string) $item->note,
            ])->all(), self::reserved($order)),
            'shipping_method_name' => (string) $order->shipping_method_name,
            'shipping_total' => self::dollars($order->shipping_total),
            'discount_total' => self::dollars($order->discount_total),
            'tax_total' => self::dollars($order->tax_total),
            'deposit_percent' => $order->deposit_amount && $order->total > 0 ? rtrim(rtrim(number_format($order->deposit_amount / $order->total * 100, 2, '.', ''), '0'), '.') : '0',
            'deposit_amount' => self::dollars($order->deposit_amount ?? 0),
            'deposit_mode' => 'amount',
            'payment_terms' => (string) $order->payment_terms,
        ];
    }

    /**
     * Stock the order holds: "p{product id}" / "v{variant id}" => quantity. Saving an edit puts it back first,
     * so the form counts it as available.
     *
     * @return array<string, int>
     */
    public static function reserved(Order $order): array
    {
        $reserved = [];

        foreach ($order->items as $item) {
            if ($item->stock_reserved !== false && $item->product_id !== null) {
                $key = $item->product_variant_id !== null ? "v{$item->product_variant_id}" : "p{$item->product_id}";
                $reserved[$key] = ($reserved[$key] ?? 0) + $item->quantity;
            }
        }

        return $reserved;
    }

    /**
     * What was typed before a validation error, on top of the page's own state (the quotation's optional lines stay).
     *
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $old
     * @param  array<string, int>  $reserved
     * @return array<string, mixed>
     */
    public static function withOld(array $state, array $old, array $reserved = []): array
    {
        $text = fn (mixed $value): string => is_scalar($value) ? (string) $value : '';
        $group = fn (string $key, array $fields) => array_map($text, array_replace(array_fill_keys($fields, ''), array_intersect_key((array) ($old[$key] ?? []), array_flip($fields))));

        $items = collect(is_array($old['items'] ?? null) ? $old['items'] : [])->filter(fn ($line) => is_array($line))->map(fn (array $line) => [
            'product_id' => filter_var($line['product_id'] ?? null, FILTER_VALIDATE_INT) ?: null,
            'product_variant_id' => filter_var($line['product_variant_id'] ?? null, FILTER_VALIDATE_INT) ?: null,
            'name' => $text($line['name'] ?? ''),
            'sku' => $text($line['sku'] ?? ''),
            'unit_price' => $text($line['unit_price'] ?? ''),
            'quantity' => $text($line['quantity'] ?? ''),
            'note' => $text($line['note'] ?? ''),
        ])->values()->all();

        return [
            ...$state,
            'customer' => $group('customer', ['email', 'name', 'company', 'phone']),
            'address' => $group('address', CheckoutService::ADDRESS_FIELDS),
            'items' => self::withProducts($items, $reserved, keepSku: true),
            ...array_map($text, array_intersect_key($old, array_flip(['shipping_method_name', 'shipping_total', 'discount_total', 'tax_total', 'deposit_percent', 'deposit_amount', 'payment_terms']))),
            'deposit_mode' => filled($old['deposit_amount'] ?? null) ? 'amount' : 'percent',
        ];
    }

    /**
     * Search result / line details of a product or one of its variants, as the form needs them.
     *
     * @return array<string, mixed>
     */
    public static function productLine(Product $product, ?ProductVariant $variant = null, int $reserved = 0): array
    {
        return [
            'product_id' => $product->id,
            'product_variant_id' => $variant?->id,
            'name' => $product->name,
            'variant_name' => $variant?->name,
            'sku' => (string) ($variant?->sku ?? $product->sku),
            'unit_price' => self::dollars($product->unitPriceFor(1, $variant)),
            'tracks_stock' => $product->tracksStock(),
            'stock' => $product->tracksStock() ? ($variant ?? $product)->quantity + $reserved : null,
            'is_active' => (bool) $product->is_active,
        ];
    }

    /**
     * Adds the product details (variant name, stock) to lines linked to a product; a line whose product was
     * deleted becomes a free-text line. An empty SKU is filled from the product unless the admin cleared it.
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, int>  $reserved  "p{id}" / "v{id}" => quantity the order being edited already holds
     * @return list<array<string, mixed>>
     */
    private static function withProducts(array $lines, array $reserved = [], bool $keepSku = false): array
    {
        $ids = collect($lines);
        /** @var Collection<int, Product> $products */
        $products = Product::query()->whereIn('id', $ids->pluck('product_id')->filter())->with('priceTiers')->get()->keyBy('id');
        /** @var Collection<int, ProductVariant> $variants */
        $variants = ProductVariant::query()->whereIn('id', $ids->pluck('product_variant_id')->filter())->get()->keyBy('id');

        return array_map(function (array $line) use ($products, $variants, $reserved, $keepSku): array {
            $product = $line['product_id'] ? $products->get($line['product_id']) : null;
            $variant = $product && $line['product_variant_id'] ? $variants->get($line['product_variant_id']) : null;

            if ($product === null) {
                return [...$line, 'product_id' => null, 'product_variant_id' => null, 'variant_name' => null, 'tracks_stock' => null, 'stock' => null];
            }

            $details = self::productLine($product, $variant, $reserved[$variant ? "v{$variant->id}" : "p{$product->id}"] ?? 0);

            return [
                ...$line,
                'product_variant_id' => $variant?->id,
                'variant_name' => $details['variant_name'],
                'sku' => $line['sku'] !== '' || $keepSku ? $line['sku'] : $details['sku'],
                'tracks_stock' => $details['tracks_stock'],
                'stock' => $details['stock'],
            ];
        }, array_values($lines));
    }

    /**
     * "Ana Maria Lopez" → ["Ana", "Maria Lopez"].
     *
     * @return array{0: string, 1: string}
     */
    private static function splitName(string $name): array
    {
        $parts = preg_split('/\s+/u', trim($name), 2) ?: [];

        return [$parts[0] ?? '', $parts[1] ?? ''];
    }

    private static function dollars(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
