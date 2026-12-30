<?php

namespace Tests\Feature\Quote;

use App\Enums\QuoteStatus;
use App\Http\Requests\ContactRequest;
use App\Mail\QuoteInquiryReceived;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\Quote;
use App\Models\User;
use App\Services\Quote\QuotePdf;
use App\Support\StoreSettings;
use Database\Seeders\DemoLedSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QuoteFlowTest extends TestCase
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

    /**
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return ['product_id' => $this->cabinet->id, 'mode' => 'size', 'unit' => 'm', 'width' => '2', 'height' => '3', ...$overrides];
    }

    private function generate(): Quote
    {
        $this->post(route('quote.store'), $this->form())->assertRedirect();

        return Quote::query()->latest('id')->firstOrFail();
    }

    public function test_calculator_page_lists_cabinets_only(): void
    {
        $this->get(route('quote.create', ['product' => $this->cabinet->slug]))
            ->assertOk()
            ->assertSee('Online LED Screen Quotation')
            ->assertSee('P4.81, 500×500 mm')
            ->assertSee('P2.604', false)
            ->assertDontSee('AC Power Cable with Aviation Plugs');

        $this->get(route('products.show', $this->cabinet))->assertSee(route('quote.create', ['product' => $this->cabinet->slug]), false);
    }

    public function test_live_calculation_returns_the_result_table(): void
    {
        $html = $this->postJson(route('quote.calculate'), $this->form())
            ->assertOk()
            ->assertJsonPath('total', 372000)
            ->json('html');

        foreach (['(W) 4 × (H) 6 = 24 pcs', '416 × 624 = 259,584 dots', '2 m × 3 m = 6 sqm', 'included in display price', '$3,720.00'] as $text) {
            $this->assertStringContainsString($text, $html);
        }

        $this->postJson(route('quote.calculate'), $this->form(['mode' => 'cabinets', 'columns' => '2', 'rows' => '2', 'width' => '', 'height' => '']))
            ->assertOk()
            ->assertJsonPath('total', 4 * 15500);

        $this->postJson(route('quote.calculate'), $this->form(['width' => '-1', 'unit' => 'yard']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['width', 'unit']);

        $accessory = Product::query()->where('sku', 'LED-AC-3M')->sole();
        $this->postJson(route('quote.calculate'), $this->form(['product_id' => $accessory->id]))->assertJsonValidationErrors('product_id');

        $this->cabinet->update(['is_active' => false]);
        $this->postJson(route('quote.calculate'), $this->form())->assertJsonValidationErrors('product_id');
    }

    public function test_generated_quotation_is_a_private_snapshot(): void
    {
        $quote = $this->generate();

        $this->assertMatchesRegularExpression('/^Q-\d{8}-\d{4}$/', $quote->number);
        $this->assertSame(QuoteStatus::Generated, $quote->status);
        $this->assertSame(372000, $quote->total);
        $this->assertSame(40, strlen($quote->token));

        $this->cabinet->update(['price' => 99900]);

        $this->get(route('quotes.show', $quote))
            ->assertOk()
            ->assertSee($quote->number)
            ->assertSee('$3,720.00')
            ->assertSee('noindex', false)
            ->assertSee('Download PDF');

        $this->get('/quotes/'.str_repeat('x', 40))->assertNotFound();
        $this->get('/quotes/'.$quote->id)->assertNotFound();
    }

    public function test_signed_in_customers_see_their_quotations(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $quote = $this->generate();
        $this->assertSame($user->id, $quote->user_id);

        $this->get(route('account.quotes'))->assertOk()->assertSee($quote->number)->assertSee('24 pcs');
    }

    public function test_add_all_to_cart_uses_the_quoted_quantities(): void
    {
        $quote = $this->generate();

        $this->post(route('quotes.cart', $quote))->assertRedirect(route('cart.index'));

        $item = CartItem::query()->sole();
        $this->assertSame($this->cabinet->id, $item->product_id);
        $this->assertSame(24, $item->quantity);
        $this->assertSame(372000, $item->lineTotal());
    }

    public function test_pdf_download_follows_the_reference_layout(): void
    {
        app(StoreSettings::class)->save([
            'store_name' => 'Bright LED Co.',
            'quote_bank_info' => "Account Number: 63007963759\nSWIFT/BIC Code: CHASHKHH",
        ]);
        $quote = $this->generate();

        $html = app(QuotePdf::class)->html($quote);
        $this->assertStringContainsString('1. Product Description', $html);
        $this->assertStringContainsString('(W) 4 x (H) 6 = 24 pcs', $html);
        $this->assertStringContainsString('(W) 416 x (H) 624 = 259584 dots', $html);
        $this->assertStringContainsString('2. Parameter Description', $html);
        $this->assertStringContainsString('Huidu HD-R708', $html);
        $this->assertStringContainsString('rowspan="5"', $html, 'Included lines share one "included in display price" cell.');
        $this->assertStringContainsString('3,720.00', $html);
        $this->assertStringContainsString('FOB Shenzhen', $html);
        $this->assertStringContainsString('CHASHKHH', $html);
        $this->assertStringContainsString('Warranty', $html);

        $response = $this->get(route('quotes.pdf', $quote));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString('quotation-'.$quote->number.'.pdf', $response->headers->get('Content-Disposition'));
    }

    public function test_customer_sends_the_quotation_as_an_inquiry(): void
    {
        Mail::fake();
        app(StoreSettings::class)->save(['contact_email' => 'sales@example.com']);
        $quote = $this->generate();

        $this->post(route('quotes.inquiry', $quote), [
            'name' => 'Ana Lopez', 'email' => 'ana@example.com', 'company' => 'Stage Pro', 'phone' => '+34 600 000 000', 'country' => 'ES',
            'message' => 'Outdoor festival in May.',
            '_t' => Crypt::encryptString((string) now()->subMinute()->timestamp),
        ])->assertRedirect(route('quotes.show', $quote).'#quote-inquiry');

        $quote->refresh();
        $this->assertSame(QuoteStatus::Submitted, $quote->status);
        $this->assertNotNull($quote->submitted_at);
        $this->assertSame('Stage Pro', $quote->company);
        $this->assertSame('ES', $quote->country);

        Mail::assertQueued(QuoteInquiryReceived::class, fn ($mail) => $mail->hasTo('sales@example.com') && $mail->hasReplyTo('ana@example.com'));

        $this->assertStringContainsString('Prepared for:', app(QuotePdf::class)->html($quote));
        $this->get(route('quotes.show', $quote))->assertSee('Our sales team has received your quotation');
        $this->get(route('quotes.show', $quote))->assertSee('Sent to our sales team on');
    }

    public function test_inquiry_validation_and_bot_trap(): void
    {
        Mail::fake();
        $quote = $this->generate();

        $this->post(route('quotes.inquiry', $quote), ['name' => '', 'email' => 'nope', 'country' => 'XX', '_t' => ContactRequest::timestamp()])
            ->assertSessionHasErrors(['name', 'email', 'country']);

        $this->post(route('quotes.inquiry', $quote), ['name' => 'Bot', 'email' => 'bot@example.com', 'website' => 'spam', '_t' => ContactRequest::timestamp()])
            ->assertRedirect();

        $this->assertSame(QuoteStatus::Generated, $quote->fresh()->status);
        Mail::assertNothingQueued();
    }
}
