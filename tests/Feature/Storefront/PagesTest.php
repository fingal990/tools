<?php

namespace Tests\Feature\Storefront;

use App\Enums\AdminRole;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Pages\Pages\CreatePage;
use App\Models\Admin;
use App\Models\Cart;
use App\Models\Page;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\PageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class PagesTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    public function test_published_pages_are_shown_with_safe_html(): void
    {
        $page = Page::factory()->create([
            'title' => 'About Us',
            'content' => '<h2>Our story</h2><p>Hello</p><script>alert(1)</script>',
        ]);

        $this->get(route('pages.show', $page))
            ->assertOk()
            ->assertSee('Our story')
            ->assertDontSee('<script>alert', false);
    }

    public function test_draft_pages_are_hidden(): void
    {
        $page = Page::factory()->draft()->create();

        $this->get(route('pages.show', $page))->assertNotFound();
    }

    public function test_footer_links_to_published_pages(): void
    {
        Page::factory()->create(['title' => 'Shipping & Returns']);
        Page::factory()->create(['title' => 'Not In Footer', 'show_in_footer' => false]);
        Page::factory()->draft()->create(['title' => 'Unfinished']);

        $this->get('/')
            ->assertSee('Shipping &amp; Returns', false)
            ->assertDontSee('Not In Footer')
            ->assertDontSee('Unfinished');
    }

    public function test_the_seeder_adds_legal_pages_without_overwriting_edits(): void
    {
        $this->seed(PageSeeder::class);

        $this->assertSame(4, Page::query()->count());
        $privacy = Page::query()->where('slug', Page::PRIVACY)->sole();
        $this->assertStringContainsString('Your rights', $privacy->content);

        $privacy->update(['content' => '<p>Our own policy</p>']);
        $this->seed(PageSeeder::class);

        $this->assertSame('<p>Our own policy</p>', $privacy->fresh()->content);
        $this->assertSame(4, Page::query()->count());
    }

    public function test_checkout_links_to_the_terms_and_privacy_policy(): void
    {
        $this->seed(PageSeeder::class);
        $this->usShipping();
        $user = User::factory()->create();
        Cart::query()->create(['user_id' => $user->id])->items()->create(['product_id' => Product::factory()->create(['quantity' => 5])->id, 'quantity' => 1]);

        $this->actingAs($user)
            ->withSession(['checkout' => ['email' => $user->email, 'address' => $this->usAddress(), 'address_id' => null]])
            ->get('/checkout/review')
            ->assertOk()
            ->assertSee('By placing your order you agree to our')
            ->assertSee(route('pages.show', Page::TERMS), false)
            ->assertSee(route('pages.show', Page::PRIVACY), false);
    }

    public function test_managers_can_create_pages_but_catalog_editors_cannot(): void
    {
        $this->actingAs(Admin::factory()->role(AdminRole::Manager)->create(), 'admin');

        Livewire::test(CreatePage::class)
            ->fillForm(['title' => 'Size Guide', 'content' => '<p>Measure your chest.</p>', 'is_published' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertTrue(Page::query()->where('slug', 'size-guide')->exists());

        $this->actingAs(Admin::factory()->role(AdminRole::Catalog)->create(), 'admin');
        $this->get(PageResource::getUrl('index'))->assertForbidden();
    }
}
