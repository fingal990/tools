<?php

namespace App\Services\Quote;

/**
 * Result of a screen quotation. Sizes in millimetres, money in cents.
 *
 * summary keys:
 *   product_id, product_name, product_slug, model, sku, pixel_pitch, led_type,
 *   module_width, module_height, cabinet_width, cabinet_height,
 *   cabinet_resolution_w, cabinet_resolution_h,
 *   mode ("size" | "cabinets"), unit ("m" | "ft"), input_width, input_height (in unit; null in cabinet mode),
 *   required_width, required_height (mm), columns, rows, cabinets,
 *   actual_width, actual_height (mm), resolution_w, resolution_h, pixels,
 *   weight (kg, nullable), max_power, avg_power (W, nullable)
 *
 * items: list of lines in quotation order:
 *   type ("cabinet" | "component"), name, unit, quantity (int|null), unit_price (cents|null),
 *   amount (cents), price_mode ("charged" | "included" | "optional"), note, rule, product_id (for "Add all to cart")
 */
final readonly class ScreenQuote
{
    /**
     * @param  array<string, mixed>  $summary
     * @param  list<array<string, mixed>>  $items
     */
    public function __construct(
        public array $summary,
        public array $items,
        public int $total,
        public string $currency,
    ) {}

    public function cabinets(): int
    {
        return (int) $this->summary['cabinets'];
    }

    public function pixels(): int
    {
        return (int) $this->summary['pixels'];
    }

    /**
     * Area in square metres, from millimetres.
     */
    public function requiredArea(): ?float
    {
        return $this->summary['required_width'] && $this->summary['required_height']
            ? $this->summary['required_width'] * $this->summary['required_height'] / 1_000_000
            : null;
    }

    public function actualArea(): float
    {
        return $this->summary['actual_width'] * $this->summary['actual_height'] / 1_000_000;
    }

    /**
     * "2 m" or "6.56 ft" for a length in millimetres.
     */
    public static function length(int|float|null $millimetres, string $unit = 'm'): string
    {
        if ($millimetres === null) {
            return '–';
        }

        return $unit === 'ft'
            ? self::trim(number_format($millimetres / QuoteCalculator::MM_PER_FOOT, 2, '.', '')).' ft'
            : self::trim(number_format($millimetres / 1000, 3, '.', '')).' m';
    }

    /**
     * "6" or "6.25" (no trailing zeros).
     */
    public static function trim(string $number): string
    {
        return str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
    }

    public function unit(): string
    {
        return $this->summary['unit'] === 'ft' ? 'ft' : 'm';
    }

    /**
     * Lines priced into the cabinet price, shown as "included in display price".
     *
     * @return list<array<string, mixed>>
     */
    public function includedItems(): array
    {
        return array_values(array_filter($this->items, fn (array $item) => $item['price_mode'] === 'included'));
    }

    /**
     * Products and quantities for "Add all to cart": the cabinets and every charged accessory.
     *
     * @return list<array{product_id: int, quantity: int}>
     */
    public function cartLines(): array
    {
        $lines = [];

        foreach ($this->items as $item) {
            if ($item['price_mode'] === 'charged' && $item['product_id'] && $item['quantity'] > 0) {
                $lines[] = ['product_id' => (int) $item['product_id'], 'quantity' => (int) $item['quantity']];
            }
        }

        return $lines;
    }

    /**
     * @return array{summary: array<string, mixed>, items: list<array<string, mixed>>, total: int, currency: string}
     */
    public function toArray(): array
    {
        return ['summary' => $this->summary, 'items' => $this->items, 'total' => $this->total, 'currency' => $this->currency];
    }

    /**
     * Rebuilds a saved quotation (quotes.summary / quotes.items).
     *
     * @param  array<string, mixed>  $summary
     * @param  list<array<string, mixed>>  $items
     */
    public static function fromSnapshot(array $summary, array $items, int $total, string $currency): self
    {
        return new self($summary, $items, $total, $currency);
    }
}
