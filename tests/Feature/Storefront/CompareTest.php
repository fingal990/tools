<?php

namespace Tests\Feature\Storefront;

use App\Models\Product;
use App\Models\ProductSpec;
use App\Support\CompareList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompareTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_compare_led_parameters_side_by_side(): void
    {
        $a = ProductSpec::factory()->create(['pixel_pitch' => '2.6', 'encapsulation' => 'GOB'])->product;
        $b = ProductSpec::factory()->create(['pixel_pitch' => '3.91', 'extra' => [['label' => 'Cabinet material', 'value' => 'Magnesium']]])->product;
        $c = Product::factory()->create(['name' => 'Plain Power Supply']);

        foreach ([$a, $b, $c] as $product) {
            $this->post(route('compare.toggle', $product))->assertRedirect()->assertSessionHas('compare_status');
        }

        $this->get(route('compare.index'))
            ->assertOk()
            ->assertSee('noindex', false)
            ->assertSee($a->name)
            ->assertSee($b->name)
            ->assertSee('Plain Power Supply')
            ->assertSeeInOrder(['Pixel pitch', '2.6 mm', '3.91 mm', '–'])
            ->assertSee('Cabinet material')
            ->assertSee('Magnesium')
            ->assertSee('Get a quote');

        $this->get('/')->assertSee(route('compare.index'), false);

        // Toggling again removes.
        $this->post(route('compare.toggle', $c));
        $this->assertSame([$a->id, $b->id], app(CompareList::class)->ids());
    }

    public function test_list_is_limited_and_drops_products_taken_off_sale(): void
    {
        $products = Product::factory()->count(5)->create();

        foreach ($products as $product) {
            $this->post(route('compare.toggle', $product));
        }

        $this->assertCount(CompareList::LIMIT, session('compare'));
        $this->assertStringContainsString('up to 4', session('compare_status'));

        $products[0]->update(['is_active' => false]);
        $this->get(route('compare.index'))->assertOk()->assertDontSee($products[0]->name);
        $this->assertCount(3, session('compare'));

        $this->delete(route('compare.clear'))->assertRedirect(route('compare.index'));
        $this->get(route('compare.index'))->assertSee('No products to compare yet.');
    }

    public function test_product_cards_and_page_have_compare_buttons(): void
    {
        $product = Product::factory()->featured()->create();

        $this->get('/')->assertSee(route('compare.toggle', $product), false);
        $this->get(route('products.show', $product))->assertSee('Add to compare');
        $this->post(route('compare.toggle', Product::factory()->inactive()->create()))->assertNotFound();
    }
}
