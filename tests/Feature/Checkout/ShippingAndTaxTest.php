<?php

namespace Tests\Feature\Checkout;

use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use App\Models\TaxRate;
use App\Services\Checkout\ShippingCalculator;
use App\Services\Checkout\TaxCalculator;
use Database\Seeders\ShippingZoneSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShippingAndTaxTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_listed_country_uses_its_zone_before_rest_of_world(): void
    {
        $uk = ShippingZone::factory()->create(['name' => 'UK', 'countries' => ['GB']]);
        $world = ShippingZone::factory()->restOfWorld()->create();

        $calculator = new ShippingCalculator;

        $this->assertTrue($calculator->zoneFor('GB')->is($uk));
        $this->assertTrue($calculator->zoneFor('BR')->is($world));
    }

    public function test_countries_outside_all_zones_have_no_options(): void
    {
        ShippingMethod::factory()->create();

        $this->assertNull((new ShippingCalculator)->zoneFor('FR'));
        $this->assertTrue((new ShippingCalculator)->optionsFor('FR', 0, 1000)->isEmpty());
    }

    public function test_price_is_base_plus_each_started_kilogram(): void
    {
        $method = ShippingMethod::factory()->make(['base_price' => 500, 'price_per_kg' => 200, 'free_over' => null]);

        $this->assertSame(500, $method->priceFor(0, 1000));
        $this->assertSame(700, $method->priceFor(1000, 1000));
        $this->assertSame(900, $method->priceFor(1001, 1000));
    }

    public function test_shipping_is_free_over_the_threshold(): void
    {
        $method = ShippingMethod::factory()->make(['base_price' => 500, 'free_over' => 5000]);

        $this->assertSame(500, $method->priceFor(500, 4999));
        $this->assertSame(0, $method->priceFor(500, 5000));
    }

    public function test_inactive_methods_are_not_offered(): void
    {
        $zone = ShippingZone::factory()->create();
        ShippingMethod::factory()->for($zone, 'zone')->create(['name' => 'Standard']);
        ShippingMethod::factory()->for($zone, 'zone')->create(['name' => 'Express', 'is_active' => false]);

        $names = (new ShippingCalculator)->optionsFor('US', 0, 1000)->map(fn ($option) => $option->method->name)->all();

        $this->assertSame(['Standard'], $names);
    }

    public function test_shippable_countries(): void
    {
        ShippingMethod::factory()->create();
        ShippingZone::factory()->create(['name' => 'No methods', 'countries' => ['FR']]);

        $this->assertSame(['US' => 'United States'], (new ShippingCalculator)->shippableCountries());

        ShippingMethod::factory()->for(ShippingZone::factory()->restOfWorld(), 'zone')->create();

        $this->assertCount(count(config('countries')), (new ShippingCalculator)->shippableCountries());
    }

    public function test_state_rate_wins_over_the_country_rate(): void
    {
        TaxRate::factory()->create(['country_code' => 'US', 'state' => null, 'rate' => '0', 'name' => 'None']);
        TaxRate::factory()->create(['country_code' => 'US', 'state' => 'CA', 'rate' => '7.250', 'name' => 'CA sales tax']);

        $taxes = new TaxCalculator;

        $this->assertSame('CA sales tax', $taxes->rateFor('US', ' ca ')->name);
        $this->assertSame('None', $taxes->rateFor('US', 'NY')->name);
        $this->assertNull($taxes->rateFor('GB', null));
    }

    public function test_tax_amounts(): void
    {
        $vat = TaxRate::factory()->make(['rate' => '20.000', 'applies_to_shipping' => true]);
        $salesTax = TaxRate::factory()->make(['rate' => '8.875', 'applies_to_shipping' => false]);

        $this->assertSame(1100, $vat->taxOn(5000, 500));
        $this->assertSame(444, $salesTax->taxOn(5000, 500));
        $this->assertSame('20%', $vat->formattedRate());
        $this->assertSame('8.875%', $salesTax->formattedRate());
    }

    public function test_the_default_zone_seeder_covers_the_target_markets(): void
    {
        $this->seed(ShippingZoneSeeder::class);
        $this->seed(ShippingZoneSeeder::class);

        $this->assertSame(5, ShippingZone::query()->count(), 'Running the seeder twice does not duplicate zones.');

        $calculator = new ShippingCalculator;

        foreach (['US', 'GB', 'DE', 'FR', 'JP', 'KR', 'SG', 'TH', 'VN'] as $country) {
            $this->assertTrue($calculator->optionsFor($country, 500, 3000)->isNotEmpty(), "No shipping to {$country}");
        }
    }
}
