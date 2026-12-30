<?php

namespace Database\Seeders;

use App\Enums\PriceMode;
use App\Enums\QuantityRule;
use App\Enums\StockStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\SpecTemplate;
use App\Support\StoreSettings;
use Illuminate\Database\Seeder;

/**
 * LED demo catalogue: the indoor P4.81 500×500 mm rental cabinet from the reference
 * quotation (2 m × 3 m → 24 cabinets, USD 3,720), two more cabinets and the accessories.
 * Safe to run again: products are matched by SKU.
 *
 *   php artisan db:seed --class=DemoLedSeeder
 */
class DemoLedSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(LedCatalogSeeder::class);

        $accessories = [
            'LED-RC-R708' => ['Huidu HD-R708 Receiving Card', 1800, 'led-control-cards'],
            'LED-PS-5V40A' => ['LED Power Supply 5V 40A', 1200, 'led-power-supplies'],
            'LED-AC-3M' => ['AC Power Cable with Aviation Plugs, 3 m', 600, 'led-cables'],
            'LED-LAN-10M' => ['Cat6 Signal Cable with Aviation Plugs, 10 m', 500, 'led-cables'],
            'LED-FC-6' => ['Rental Flight Case for 6 Cabinets', 22000, 'led-flight-cases'],
            'LED-SEND-MCTRL300' => ['Sending Box for 2 LAN Ports', 28000, 'led-control-cards'],
        ];

        $parts = [];

        foreach ($accessories as $sku => [$name, $price, $category]) {
            $parts[$sku] = $this->product($sku, ['name' => $name, 'price' => $price, 'weight' => 500], [$category]);
        }

        $p481 = $this->product('ISR-P4.81-500x500', [
            'name' => '500mm x 500mm indoor p4.81 rental led display cabinet',
            'price' => 15500,
            'weight' => 8000,
            'is_featured' => true,
            'short_description' => 'Die-casting aluminium rental cabinet, 104 × 104 dots, front or rear service, >3840 Hz refresh.',
            'description' => '<p>Lightweight die-casting aluminium cabinet for stages, events and exhibitions. Aviation power and signal plugs, magnetic modules for front service.</p>',
            'lead_time' => 'Within 15 days after deposit',
        ], ['indoor-rental-led-display'], [
            'model' => 'ISR-P4.81-500x500 -- flat screen',
            'pixel_pitch' => '4.81', 'led_type' => 'SMD2020', 'encapsulation' => 'SMD', 'environment' => 'indoor',
            'module_width' => 250, 'module_height' => 250, 'cabinet_width' => 500, 'cabinet_height' => 500,
            'cabinet_weight' => '8', 'max_power' => 640, 'avg_power' => 200,
            'brightness' => '500-700 cd/sqm, adjustable', 'refresh_rate' => '>3840 Hz',
            'ip_rating' => 'IP30', 'service_access' => 'Module magnets front service or cabinet back service',
            'extra' => [
                ['label' => 'Connectors', 'value' => 'Aviation power plugs and signal plugs'],
            ],
            'note' => 'The main controller is not included in our price; select a sending card or video processor according to the required LAN cables.',
        ]);

        // 「LED 箱体」模板的参数（参考报价单里的数值）
        $this->params($p481, [
            'Cabinet material' => 'Die-casting aluminium',
            'Screen input voltage' => '110-220V, 50/60Hz AC input',
            'Module max power consumption' => '< 5V 7.5A',
            'Control system' => 'Huidu',
            'Default receiving card' => 'Huidu HD-R708',
            'Pixel out of control rate' => '≤0.1‰',
            'Working temperature / humidity' => '-10℃ ~ +50℃ / 10%~85%',
        ]);
        $this->components($p481, $parts);

        $p26 = $this->product('ISR-P2.6-500x500-GOB', [
            'name' => '500mm x 500mm indoor P2.6 GOB rental led display cabinet',
            'price' => 32000,
            'weight' => 8500,
            'short_description' => 'GOB-protected modules for close viewing and frequent handling.',
        ], ['indoor-rental-led-display'], [
            'pixel_pitch' => '2.604', 'led_type' => 'SMD1515', 'encapsulation' => 'GOB', 'environment' => 'indoor',
            'module_width' => 250, 'module_height' => 250, 'cabinet_width' => 500, 'cabinet_height' => 500,
            'cabinet_weight' => '8.5', 'max_power' => 680, 'avg_power' => 230,
            'brightness' => '800 cd/sqm', 'refresh_rate' => '>3840 Hz', 'ip_rating' => 'IP30',
        ]);
        $p26->priceTiers()->delete();
        $p26->priceTiers()->createMany([
            ['min_quantity' => 24, 'price' => 30500, 'sort_order' => 0],
            ['min_quantity' => 60, 'price' => 29000, 'sort_order' => 1],
        ]);
        $this->params($p26, ['Cabinet material' => 'Die-casting aluminium', 'Control system' => 'Novastar', 'Default receiving card' => 'Novastar A5s Plus']);
        $this->components($p26, $parts);

        $p391 = $this->product('OSR-P3.91-500x1000', [
            'name' => '500mm x 1000mm outdoor P3.91 rental led display cabinet',
            'price' => 39000,
            'weight' => 13500,
            'short_description' => 'IP65 outdoor rental cabinet, 5000 cd/sqm.',
        ], ['outdoor-rental-led-display'], [
            'pixel_pitch' => '3.91', 'led_type' => 'SMD1921', 'encapsulation' => 'SMD', 'environment' => 'outdoor',
            'module_width' => 250, 'module_height' => 250, 'cabinet_width' => 500, 'cabinet_height' => 1000,
            'cabinet_weight' => '13.5', 'max_power' => 800, 'avg_power' => 280,
            'brightness' => '5000 cd/sqm', 'refresh_rate' => '>3840 Hz', 'ip_rating' => 'IP65',
        ]);
        $this->params($p391, ['Cabinet material' => 'Aluminium', 'Control system' => 'Colorlight', 'Default receiving card' => 'Colorlight 5A-75B']);
        $this->components($p391, $parts);

        $this->quoteSettings();

        $this->call(DemoLedContentSeeder::class);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $categories  category slugs
     * @param  array<string, mixed>|null  $spec
     */
    private function product(string $sku, array $attributes, array $categories, ?array $spec = null): Product
    {
        $product = Product::query()->updateOrCreate(['sku' => $sku], [
            'is_active' => true,
            'stock_status' => StockStatus::MadeToOrder,
            'quantity' => 0,
            ...$attributes,
        ]);

        $product->categories()->syncWithoutDetaching(Category::query()->whereIn('slug', $categories)->pluck('id'));

        // 箱体用「LED 箱体」模板，配件用「模组及配件」
        $template = SpecTemplate::preset($spec !== null ? SpecTemplate::LED_CABINET : SpecTemplate::MODULE_ACCESSORY);

        if ($template && $product->spec_template_id === null) {
            $product->update(['spec_template_id' => $template->id]);
        }

        if ($spec !== null) {
            $product->spec()->updateOrCreate([], $spec);
        }

        return $product;
    }

    /**
     * Template parameter values by English parameter name.
     *
     * @param  array<string, string>  $values
     */
    private function params(Product $product, array $values): void
    {
        $fields = $product->specTemplate()->first()?->fields()->get()->keyBy('label') ?? collect();

        foreach ($values as $label => $value) {
            if ($field = $fields->get($label)) {
                $product->specValues()->updateOrCreate(['spec_template_field_id' => $field->id], ['value' => $value]);
            }
        }
    }

    /**
     * Bill of materials as in the reference quotation.
     *
     * @param  array<string, Product>  $parts
     */
    private function components(Product $cabinet, array $parts): void
    {
        $cabinet->quoteComponents()->delete();

        $rows = [
            ['Screen required receiving card', 'LED-RC-R708', QuantityRule::PerCabinets, 1, PriceMode::Included, null],
            ['Screen required power supply', 'LED-PS-5V40A', QuantityRule::PerCabinets, 1, PriceMode::Included, null],
            ['Flight case packages', 'LED-FC-6', QuantityRule::PerCabinets, 6, PriceMode::Included, 'By default, flight case packages for rental display cabinets, wooden case packages for fixed installation cabinets.'],
            ['Suggested display AC input power cables', 'LED-AC-3M', QuantityRule::PerCabinets, 12, PriceMode::Included, null],
            ['Suggested display signal input LAN cables', 'LED-LAN-10M', QuantityRule::PerPixels, 650000, PriceMode::Included, null],
            ['Spare parts', null, QuantityRule::Optional, null, PriceMode::Optional, 'Spare LED modules, receiving cards, power supplies and cables can be bought from display accessories according to actual demand.'],
            ['Master controller sending card or video processor', 'LED-SEND-MCTRL300', QuantityRule::Optional, null, PriceMode::Optional, 'Select a suitable sending card or video processor from display accessories according to the required LAN cables.'],
            ['Power distribution box', null, QuantityRule::Optional, null, PriceMode::Optional, 'Prepare locally or buy from display accessories according to actual demand.'],
            ['Installation structure', null, QuantityRule::Optional, null, PriceMode::Optional, null],
        ];

        foreach ($rows as $position => [$name, $sku, $rule, $value, $mode, $note]) {
            $cabinet->quoteComponents()->create([
                'name' => $name,
                'component_product_id' => $sku ? $parts[$sku]->id : null,
                'quantity_rule' => $rule,
                'rule_value' => $value,
                'price_mode' => $mode,
                'unit' => 'pcs',
                'note' => $note,
                'sort_order' => $position,
            ]);
        }
    }

    /**
     * Sample quotation terms, only where nothing is set yet.
     */
    private function quoteSettings(): void
    {
        $store = app(StoreSettings::class);
        $defaults = [
            'quote_price_term' => 'FOB Shenzhen',
            'quote_payment_term' => '50% T/T for deposit, full payment before shipment. All bank transfer fees are borne by the client.',
            'quote_lead_time' => 'Small orders within 15 days after the deposit; orders over 1000 cabinets within 30 days.',
            'quote_warranty' => '2 years',
            'quote_slogan' => 'Mature product design, friendly price, professional service.',
        ];

        $store->save(array_filter($defaults, fn ($value, $key) => blank($store->get($key)), ARRAY_FILTER_USE_BOTH));
    }
}
