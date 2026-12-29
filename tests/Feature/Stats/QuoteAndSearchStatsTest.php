<?php

namespace Tests\Feature\Stats;

use App\Enums\RolePreset;
use App\Http\Requests\ContactRequest;
use App\Models\Admin;
use App\Models\Product;
use App\Models\Quote;
use App\Models\StatEvent;
use App\Models\StatOnlineVisitor;
use Database\Seeders\DemoLedSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QuoteAndSearchStatsTest extends TestCase
{
    use RefreshDatabase;

    private const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

    private Product $cabinet;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Mail::fake();
        $this->seed(DemoLedSeeder::class);
        $this->cabinet = Product::query()->where('sku', 'ISR-P4.81-500x500')->sole();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10', 'HTTP_USER_AGENT' => self::BROWSER]);
        $this->travelTo(Carbon::parse('2027-03-10 02:00:00', 'UTC'));
    }

    /**
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return ['product_id' => $this->cabinet->id, 'mode' => 'size', 'unit' => 'm', 'width' => '2', 'height' => '3', ...$overrides];
    }

    /**
     * @return list<string>
     */
    private function types(): array
    {
        return StatEvent::query()->orderBy('id')->pluck('type')->all();
    }

    public function test_the_whole_quote_flow_is_counted(): void
    {
        $this->get(route('quote.create', ['product' => $this->cabinet->slug]))->assertOk();
        $open = StatEvent::query()->sole();
        $this->assertSame('quote_open', $open->type);
        $this->assertSame($this->cabinet->id, $open->product_id);

        // Recalculating counts once per visitor and day.
        $this->postJson(route('quote.calculate'), $this->form())->assertOk();
        $this->postJson(route('quote.calculate'), $this->form(['width' => '4']))->assertOk();
        $this->postJson(route('quote.calculate'), $this->form(['width' => '-1']))->assertStatus(422);

        $this->post(route('quote.store'), $this->form())->assertRedirect();
        $quote = Quote::query()->latest('id')->firstOrFail();
        $this->get(route('quotes.show', $quote))->assertOk();
        $this->get(route('quotes.pdf', $quote))->assertOk();
        $this->post(route('quotes.cart', $quote))->assertRedirect(route('cart.index'));
        // The throttled quote routes share one counter per IP; start the inquiry with a fresh one.
        Cache::flush();
        $this->post(route('quotes.inquiry', $quote), [
            'name' => 'Ana Lopez', 'email' => 'ana@example.com', 'country' => 'ES',
            '_t' => Crypt::encryptString((string) now()->subMinute()->timestamp),
        ])->assertRedirect();

        $this->assertSame(['quote_open', 'quote_calculate', 'quote_create', 'page_view', 'quote_pdf', 'quote_cart', 'quote_inquiry'], $this->types());

        $events = StatEvent::query()->orderBy('id')->get();
        foreach ($events->slice(1) as $event) {
            $this->assertSame($this->cabinet->id, $event->product_id, $event->type);
            $this->assertFalse($event->is_entry, $event->type);
        }
        foreach ($events->whereIn('type', ['quote_create', 'quote_pdf', 'quote_cart', 'quote_inquiry', 'page_view']) as $event) {
            $this->assertSame('quote', $event->subject_type);
            $this->assertSame($quote->id, $event->subject_id);
        }

        // The private quotation link is never stored.
        $this->assertSame('/quotes/{quote}', $events->firstWhere('type', 'page_view')->path);
        $this->assertSame('/quotes/{quote}/pdf', $events->firstWhere('type', 'quote_pdf')->path);
        $this->assertSame(0, StatEvent::query()->where('path', 'like', '%'.$quote->token.'%')->count());

        // Actions do not change the page the visitor is on.
        $this->assertSame('/quotes/{quote}', StatOnlineVisitor::query()->sole()->path);

        // A new day counts the calculator again.
        $this->travel(1)->day();
        $this->postJson(route('quote.calculate'), $this->form())->assertOk();
        $this->assertSame(2, StatEvent::query()->where('type', 'quote_calculate')->count());
    }

    public function test_bot_inquiries_and_admin_downloads_are_not_counted(): void
    {
        $this->post(route('quote.store'), $this->form())->assertRedirect();
        $quote = Quote::query()->latest('id')->firstOrFail();

        $this->post(route('quotes.inquiry', $quote), ['name' => 'Bot', 'email' => 'bot@example.com', 'website' => 'spam', '_t' => ContactRequest::timestamp()])
            ->assertRedirect();
        $this->assertSame(['quote_create'], $this->types());

        $this->actingAs(Admin::factory()->role(RolePreset::Owner)->create(), 'admin');
        $this->get(route('quotes.pdf', $quote))->assertOk();
        $this->get(route('admin.quotes.pdf', $quote))->assertOk();

        $this->assertSame(['quote_create'], $this->types());
    }

    public function test_robots_using_the_calculator_are_not_counted(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10', 'HTTP_USER_AGENT' => 'python-requests/2.32.3']);

        $this->postJson(route('quote.calculate'), $this->form())->assertOk();
        $this->post(route('quote.store'), $this->form())->assertRedirect();

        $this->assertSame([], $this->types());
    }

    public function test_searches_keep_the_term_and_the_number_of_results(): void
    {
        $this->get('/search?q='.urlencode('  P4.81   Rental '))->assertOk();
        $this->get('/search?q=nothing-matches-this')->assertOk();
        $this->get('/search?q=P4.81&page=2')->assertOk();
        $this->get('/search')->assertOk();

        $events = StatEvent::query()->orderBy('id')->get();
        $this->assertSame(['search', 'search', 'page_view', 'page_view'], $events->pluck('type')->all());
        $this->assertSame(['p4.81 rental', 'nothing-matches-this', null, null], $events->pluck('term')->all());
        $this->assertGreaterThan(0, $events[0]->results);
        $this->assertSame(0, $events[1]->results);
        $this->assertSame('/search', $events[0]->path);
    }
}
