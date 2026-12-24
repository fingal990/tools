<?php

namespace Tests\Feature\Storefront;

use App\Models\CurrencyRate;
use App\Models\Product;
use App\Support\Currencies;
use App\Support\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        CurrencyRate::query()->create(['code' => 'EUR', 'rate' => 0.92, 'rate_date' => '2026-12-28']);
        CurrencyRate::query()->create(['code' => 'JPY', 'rate' => 150.25, 'rate_date' => '2026-12-28']);
    }

    public function test_rates_are_downloaded_for_the_supported_currencies(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.frankfurter.dev/v1/latest*' => Http::response([
                'amount' => 1.0,
                'base' => 'USD',
                'date' => '2026-12-29',
                'rates' => ['EUR' => 0.91, 'GBP' => 0.78, 'XYZ' => 3],
            ]),
        ]);

        $this->artisan('currency:update-rates')->expectsOutput('Updated 2 exchange rates.')->assertSuccessful();

        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'base=USD') && str_contains($request->url(), 'symbols=EUR'));
        $this->assertSame(0.91, CurrencyRate::query()->find('EUR')->rate);
        $this->assertNull(CurrencyRate::query()->find('XYZ'));
    }

    public function test_a_failed_download_keeps_the_old_rates(): void
    {
        Http::fake(['api.frankfurter.dev/*' => Http::response('Service unavailable', 503)]);

        $this->artisan('currency:update-rates')->assertFailed();

        $this->assertSame(0.92, CurrencyRate::query()->find('EUR')->rate);
    }

    public function test_customers_can_show_approximate_prices(): void
    {
        $product = Product::factory()->create(['price' => 2000]);

        $this->get('/')->assertSee('≈ EUR')->assertSee('≈ JPY');

        $this->post('/currency', ['currency' => 'EUR'])->assertRedirect()->assertCookie(Currencies::COOKIE, 'EUR');

        $this->withCookie(Currencies::COOKIE, 'EUR')
            ->get(route('products.show', $product))
            ->assertSee('$20.00')
            ->assertSee('≈ €18.40')
            ->assertSee('You pay in USD');

        $this->withCookie(Currencies::COOKIE, 'JPY')
            ->get(route('products.show', $product))
            ->assertSee('≈ ¥3,005');
    }

    public function test_disabled_or_unknown_currencies_are_ignored(): void
    {
        app(StoreSettings::class)->save(['display_currencies' => 'JPY']);
        $product = Product::factory()->create(['price' => 2000]);

        $this->withCookie(Currencies::COOKIE, 'EUR')
            ->get(route('products.show', $product))
            ->assertDontSee('≈ €', false)
            ->assertDontSee('≈ EUR');
    }

    public function test_the_switcher_is_hidden_without_rates(): void
    {
        CurrencyRate::query()->delete();
        Cache::flush();

        $this->get('/')->assertDontSee('currency-switcher');
    }
}
