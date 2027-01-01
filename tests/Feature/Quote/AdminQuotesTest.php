<?php

namespace Tests\Feature\Quote;

use App\Enums\AdminPermission;
use App\Enums\QuoteStatus;
use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Product;
use App\Models\Quote;
use App\Models\QuoteNote;
use App\Services\Quote\QuoteCalculator;
use App\Support\Admin\Navigation;
use Database\Seeders\DemoLedSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminQuotesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->seed(DemoLedSeeder::class);
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');
    }

    private function quote(array $attributes = []): Quote
    {
        $cabinet = Product::query()->where('sku', 'ISR-P4.81-500x500')->sole();
        $quote = Quote::fromScreenQuote(app(QuoteCalculator::class)->forSize($cabinet, 2, 3), null, '127.0.0.1', 'Test');
        $quote->update($attributes);

        return $quote;
    }

    public function test_list_tabs_search_and_menu_badge(): void
    {
        $this->quote();
        $submitted = $this->quote(['status' => QuoteStatus::Submitted, 'name' => 'Ana Lopez', 'email' => 'ana@example.com', 'submitted_at' => now()]);

        $this->get('/admin/quotes')->assertOk()->assertSee($submitted->number)->assertSee('Ana Lopez')->assertSee('未提交询盘');
        $this->get('/admin/quotes?status=submitted')->assertSee('Ana Lopez')->assertDontSee('未提交询盘');
        $this->get('/admin/quotes?q=ana@example')->assertSee($submitted->number);

        $item = collect(app(Navigation::class)->groups(auth('admin')->user()))->flatMap(fn ($g) => $g['items'])->firstWhere('label', '报价单');
        $this->assertSame(1, $item['badge']);
    }

    public function test_detail_status_note_pdf_and_delete(): void
    {
        $quote = $this->quote(['status' => QuoteStatus::Submitted, 'name' => 'Ana', 'email' => 'ana@example.com', 'phone' => '+34 600 111 222', 'submitted_at' => now(), 'message' => 'Festival']);

        $this->get("/admin/quotes/{$quote->id}")
            ->assertOk()
            ->assertSee('(W) 4 × (H) 6 = 24 pcs', false)
            ->assertSee('$3,720.00')
            ->assertSee('https://wa.me/34600111222', false)
            ->assertSee('Festival');

        $this->patch("/admin/quotes/{$quote->id}", ['status' => 'won'])->assertSessionHasNoErrors();
        $this->assertSame(QuoteStatus::Won, $quote->fresh()->status);
        // 备注只能追加，记在跟进记录里，不再写旧的内部备注
        $this->patch("/admin/quotes/{$quote->id}", ['note' => 'Deposit received'])->assertSessionHasNoErrors();
        $this->assertSame('Deposit received', $quote->notes()->where('type', QuoteNote::TYPE_NOTE)->value('body'));
        $this->assertNull($quote->fresh()->admin_note);
        $this->get("/admin/quotes/{$quote->id}")->assertSee('添加备注')->assertSee('Deposit received')->assertDontSee('name="admin_note"', false);

        $this->patch("/admin/quotes/{$quote->id}", ['status' => 'lost'])->assertSessionHasErrors('status');

        $pdf = $this->get("/admin/quotes/{$quote->id}/pdf");
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('inline;', $pdf->headers->get('Content-Disposition'));

        $this->delete("/admin/quotes/{$quote->id}")->assertRedirect('/admin/quotes');
        $this->assertModelMissing($quote);
        $this->get(route('quotes.show', $quote))->assertNotFound();
    }

    public function test_csv_export_follows_the_filter_and_blocks_formulas(): void
    {
        $this->quote(['status' => QuoteStatus::Submitted, 'name' => '=HYPERLINK("x")', 'email' => 'a@example.com', 'submitted_at' => now()]);
        $this->quote();

        $csv = $this->get('/admin/quotes/export?status=submitted')->assertOk()->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF报价单号", $csv);
        $this->assertSame(2, substr_count(trim($csv), "\n") + 1, 'Header + one submitted quote.');
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('3720.00', $csv);
        $this->assertStringContainsString('/quotes/', $csv);
    }

    public function test_permissions(): void
    {
        $quote = $this->quote();

        $this->actingAs(Admin::factory()->withPermissions([AdminPermission::QuotesView])->create(), 'admin');
        $this->get('/admin/quotes')->assertOk()->assertDontSee('导出 CSV');
        $this->get("/admin/quotes/{$quote->id}")->assertOk();
        $this->patch("/admin/quotes/{$quote->id}", ['status' => 'won'])->assertForbidden();
        $this->get('/admin/quotes/export')->assertForbidden();
        $this->delete("/admin/quotes/{$quote->id}")->assertForbidden();
        $this->post('/admin/quotes/bulk-destroy', ['ids' => [$quote->id]])->assertForbidden();

        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');
        $this->get('/admin/quotes')->assertForbidden();

        $this->assertTrue(RolePreset::Manager->role()->allows(AdminPermission::QuotesExport));
        $this->assertSame('报价单', AdminPermission::moduleLabel('quotes'));
    }
}
