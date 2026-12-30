<?php

namespace App\Services\Quote;

use App\Enums\PriceMode;
use App\Models\Product;
use App\Models\ProductSpec;
use App\Models\QuoteComponent;
use App\Support\StoreSettings;
use InvalidArgumentException;

/**
 * Works out an LED screen quotation from a cabinet product and the wanted size.
 *
 *   columns = round(screen width / cabinet width), at least 1 (or round up, see the quote_rounding setting)
 *   rows    = round(screen height / cabinet height), at least 1
 *   resolution = columns × round(cabinet width / pitch) by rows × round(cabinet height / pitch)
 *
 * Accessories come from the cabinet's quotation bill of materials (QuoteComponent).
 */
class QuoteCalculator
{
    public const MM_PER_FOOT = 304.8;

    public const MAX_SIDE_CABINETS = 200;

    public function __construct(private StoreSettings $settings) {}

    /**
     * Screen of a given size, in metres or feet.
     */
    public function forSize(Product $product, float $width, float $height, string $unit = 'm'): ScreenQuote
    {
        if ($width <= 0 || $height <= 0) {
            throw new InvalidArgumentException('Width and height must be greater than zero.');
        }

        $factor = match ($unit) {
            'm' => 1000.0,
            'ft' => self::MM_PER_FOOT,
            default => throw new InvalidArgumentException("Unknown unit {$unit}."),
        };

        $spec = $this->cabinetSpec($product);
        $widthMm = $width * $factor;
        $heightMm = $height * $factor;

        return $this->build(
            $product,
            $this->count($widthMm / $spec->cabinet_width),
            $this->count($heightMm / $spec->cabinet_height),
            ['mode' => 'size', 'unit' => $unit, 'input_width' => $width, 'input_height' => $height, 'required_width' => (int) round($widthMm), 'required_height' => (int) round($heightMm)],
        );
    }

    /**
     * Screen of columns × rows cabinets.
     */
    public function forCabinets(Product $product, int $columns, int $rows, string $unit = 'm'): ScreenQuote
    {
        if ($columns < 1 || $rows < 1) {
            throw new InvalidArgumentException('Columns and rows must be at least 1.');
        }

        $this->cabinetSpec($product);

        return $this->build($product, $columns, $rows, ['mode' => 'cabinets', 'unit' => $unit, 'input_width' => null, 'input_height' => null, 'required_width' => null, 'required_height' => null]);
    }

    private function count(float $ratio): int
    {
        // A small tolerance so 2000 / 500 stays exactly 4 when rounding up.
        $count = $this->settings->quoteRoundsUp() ? (int) ceil($ratio - 1e-9) : (int) round($ratio);

        return min(self::MAX_SIDE_CABINETS, max(1, $count));
    }

    private function cabinetSpec(Product $product): ProductSpec
    {
        $spec = $product->spec;

        if (! $spec || ! $spec->isCabinet()) {
            throw new InvalidArgumentException('This product has no cabinet size or pixel pitch.');
        }

        return $spec;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function build(Product $product, int $columns, int $rows, array $input): ScreenQuote
    {
        $product->loadMissing(['spec', 'specTemplate.fields', 'specValues', 'priceTiers', 'quoteComponents.component.priceTiers']);
        $spec = $product->spec;

        [$dotsW, $dotsH] = $spec->cabinetResolution();
        $cabinets = $columns * $rows;
        $pixels = $columns * $dotsW * $rows * $dotsH;
        $actualWidth = $columns * $spec->cabinet_width;
        $actualHeight = $rows * $spec->cabinet_height;
        $area = $actualWidth * $actualHeight / 1_000_000;

        $summary = [
            'product_id' => $product->id,
            'product_name' => $product->name,
            'product_slug' => $product->slug,
            'model' => $spec->model ?: $product->sku,
            'sku' => $product->sku,
            'pixel_pitch' => $spec->pitchLabel(),
            'led_type' => $spec->led_type,
            'module_width' => $spec->module_width,
            'module_height' => $spec->module_height,
            'cabinet_width' => $spec->cabinet_width,
            'cabinet_height' => $spec->cabinet_height,
            'cabinet_resolution_w' => $dotsW,
            'cabinet_resolution_h' => $dotsH,
            ...$input,
            'columns' => $columns,
            'rows' => $rows,
            'cabinets' => $cabinets,
            'actual_width' => $actualWidth,
            'actual_height' => $actualHeight,
            'resolution_w' => $columns * $dotsW,
            'resolution_h' => $rows * $dotsH,
            'pixels' => $pixels,
            'weight' => $spec->cabinet_weight > 0 ? round($cabinets * (float) $spec->cabinet_weight, 2) : null,
            'max_power' => $spec->max_power ? (int) round($area * $spec->max_power) : null,
            'avg_power' => $spec->avg_power ? (int) round($area * $spec->avg_power) : null,
            // Kept with the quotation so the PDF shows what was quoted, even after the product changes.
            'spec_rows' => $product->specRows('pdf'),
            'spec_note' => $spec->note,
            'images' => array_slice(array_values($product->images ?? []), 0, 6),
        ];

        $unitPrice = $product->unitPriceFor($cabinets);

        $items = [[
            'type' => 'cabinet',
            'name' => $product->name,
            'unit' => 'pcs',
            'quantity' => $cabinets,
            'unit_price' => $unitPrice,
            'amount' => $unitPrice * $cabinets,
            'price_mode' => PriceMode::Charged->value,
            'note' => null,
            'rule' => null,
            'product_id' => $product->id,
        ]];

        foreach ($product->quoteComponents as $component) {
            $items[] = $this->componentLine($component, $cabinets, $pixels);
        }

        return new ScreenQuote($summary, $items, array_sum(array_column($items, 'amount')), (string) config('shop.currency'));
    }

    /**
     * @return array<string, mixed>
     */
    private function componentLine(QuoteComponent $component, int $cabinets, int $pixels): array
    {
        $quantity = $component->quantityFor($cabinets, $pixels);
        $mode = $component->price_mode;
        $accessory = $component->component;
        $unitPrice = null;
        $note = $component->note;

        if ($mode === PriceMode::Charged) {
            if ($accessory && $accessory->is_active && $quantity) {
                $unitPrice = $accessory->unitPriceFor($quantity);
            } else {
                // The linked accessory was removed or taken off sale: quote it on request.
                $mode = PriceMode::Optional;
                $note = trim(($note ? $note.' ' : '').'Price on request.');
            }
        }

        return [
            'type' => 'component',
            'name' => $component->name,
            'unit' => $component->unit ?: 'pcs',
            'quantity' => $quantity,
            'unit_price' => $mode === PriceMode::Included ? 0 : $unitPrice,
            'amount' => $unitPrice !== null && $quantity ? $unitPrice * $quantity : 0,
            'price_mode' => $mode->value,
            'note' => $note,
            'rule' => $component->ruleLabel(),
            'product_id' => $mode === PriceMode::Charged ? $accessory?->id : null,
        ];
    }
}
