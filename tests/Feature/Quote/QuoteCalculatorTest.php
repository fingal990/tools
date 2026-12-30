<?php

namespace Tests\Feature\Quote;

use App\Enums\PriceMode;
use App\Enums\QuantityRule;
use App\Models\Product;
use App\Services\Quote\QuoteCalculator;
use App\Services\Quote\ScreenQuote;
use App\Support\StoreSettings;
use Database\Seeders\DemoLedSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

class QuoteCalculatorTest extends TestCase
{
    use RefreshDatabase;

    private Product $cabinet;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->seed(DemoLedSeeder::class);
        $this->cabinet = Product::query()->where('sku', 'ISR-P4.81-500x500')->sole();
    }

    private function calculator(): QuoteCalculator
    {
        return app(QuoteCalculator::class);
    }

    public function test_reference_quotation_2m_by_3m(): void
    {
        $quote = $this->calculator()->forSize($this->cabinet, 2, 3);
        $s = $quote->summary;

        $this->assertSame([4, 6, 24], [$s['columns'], $s['rows'], $s['cabinets']]);
        $this->assertSame([104, 104], [$s['cabinet_resolution_w'], $s['cabinet_resolution_h']]);
        $this->assertSame([416, 624, 259584], [$s['resolution_w'], $s['resolution_h'], $s['pixels']]);
        $this->assertSame([2000, 3000], [$s['actual_width'], $s['actual_height']]);
        $this->assertEqualsWithDelta(6.0, $quote->actualArea(), 0.0001);
        $this->assertEqualsWithDelta(6.0, $quote->requiredArea(), 0.0001);
        $this->assertEquals(192, $s['weight']);
        $this->assertSame([3840, 1200], [$s['max_power'], $s['avg_power']]);

        $items = collect($quote->items)->keyBy('name');
        $this->assertSame(24, $items['500mm x 500mm indoor p4.81 rental led display cabinet']['quantity']);
        $this->assertSame(15500, $items['500mm x 500mm indoor p4.81 rental led display cabinet']['unit_price']);
        $this->assertSame(24, $items['Screen required receiving card']['quantity']);
        $this->assertSame(24, $items['Screen required power supply']['quantity']);
        $this->assertSame(4, $items['Flight case packages']['quantity']);
        $this->assertSame(2, $items['Suggested display AC input power cables']['quantity']);
        $this->assertSame(1, $items['Suggested display signal input LAN cables']['quantity']);
        $this->assertNull($items['Spare parts']['quantity']);
        $this->assertSame('included', $items['Screen required power supply']['price_mode']);
        $this->assertSame(0, $items['Screen required power supply']['amount']);

        $this->assertSame(372000, $quote->total);
        $this->assertSame('USD', $quote->currency);
        $this->assertSame([['product_id' => $this->cabinet->id, 'quantity' => 24]], $quote->cartLines());
    }

    public function test_cabinet_counts_round_to_nearest_or_up(): void
    {
        // 2.2 m / 0.5 m = 4.4 cabinets
        $this->assertSame(4, $this->calculator()->forSize($this->cabinet, 2.2, 3)->summary['columns']);
        $this->assertSame(1, $this->calculator()->forSize($this->cabinet, 0.1, 0.1)->summary['cabinets']);

        app(StoreSettings::class)->save(['quote_rounding' => 'up']);

        $this->assertSame(5, $this->calculator()->forSize($this->cabinet, 2.2, 3)->summary['columns']);
        $this->assertSame(4, $this->calculator()->forSize($this->cabinet, 2, 3)->summary['columns'], 'Exact sizes do not round up.');
    }

    public function test_feet_and_cabinet_layout_inputs(): void
    {
        $feet = $this->calculator()->forSize($this->cabinet, 6.56, 9.84, 'ft');
        $this->assertSame([4, 6], [$feet->summary['columns'], $feet->summary['rows']]);
        $this->assertSame('ft', $feet->unit());
        $this->assertSame('6.56 ft', ScreenQuote::length(2000, 'ft'));

        $layout = $this->calculator()->forCabinets($this->cabinet, 8, 4);
        $this->assertSame(32, $layout->cabinets());
        $this->assertNull($layout->summary['required_width']);
        $this->assertSame(32 * 15500, $layout->total);
    }

    public function test_volume_prices_and_charged_accessories(): void
    {
        $p26 = Product::query()->where('sku', 'ISR-P2.6-500x500-GOB')->sole();
        $this->assertSame(24 * 30500, $this->calculator()->forSize($p26, 2, 3)->total);

        // Charge the sending box per screen instead of listing it as optional.
        $sending = Product::query()->where('sku', 'LED-SEND-MCTRL300')->sole();
        $this->cabinet->quoteComponents()->where('component_product_id', $sending->id)
            ->update(['quantity_rule' => QuantityRule::PerScreen, 'rule_value' => 1, 'price_mode' => PriceMode::Charged]);
        $sending->priceTiers()->create(['min_quantity' => 1, 'price' => 25000]);

        $quote = $this->calculator()->forSize($this->cabinet->fresh(), 2, 3);
        $line = collect($quote->items)->firstWhere('product_id', $sending->id);

        $this->assertSame(1, $line['quantity']);
        $this->assertSame(25000, $line['unit_price']);
        $this->assertSame(372000 + 25000, $quote->total);
        $this->assertCount(2, $quote->cartLines());

        // An accessory taken off sale is quoted on request instead.
        $sending->update(['is_active' => false]);
        $line = collect($this->calculator()->forSize($this->cabinet->fresh(), 2, 3)->items)->firstWhere('name', 'Master controller sending card or video processor');
        $this->assertSame('optional', $line['price_mode']);
        $this->assertStringContainsString('Price on request.', $line['note']);
    }

    public function test_products_without_cabinet_parameters_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->calculator()->forSize(Product::query()->where('sku', 'LED-AC-3M')->sole(), 2, 3);
    }
}
