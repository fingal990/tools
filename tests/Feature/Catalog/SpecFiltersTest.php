<?php

namespace Tests\Feature\Catalog;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSpec;
use Database\Seeders\LedCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SpecFiltersTest extends TestCase
{
    use RefreshDatabase;

    private Category $rental;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(LedCatalogSeeder::class);
        $this->rental = Category::query()->where('slug', 'indoor-rental-led-display')->sole();

        $this->cabinet('Rental P2.6 GOB', '2.6', 'GOB', 'indoor', 30000);
        $this->cabinet('Rental P2.6 SMD', '2.6', 'SMD', 'indoor', 25000);
        $this->cabinet('Rental P3.91 SMD', '3.91', 'SMD', 'outdoor', 20000);
        $this->cabinet('Rental P4.81 SMD', '4.81', 'SMD', 'indoor', 15500);
    }

    private function cabinet(string $name, string $pitch, string $encapsulation, string $environment, int $price): void
    {
        $product = Product::factory()->create(['name' => $name, 'price' => $price]);
        $product->categories()->attach($this->rental);
        ProductSpec::factory()->for($product)->create(['pixel_pitch' => $pitch, 'encapsulation' => $encapsulation, 'environment' => $environment]);
    }

    public function test_led_category_tree_is_seeded_once(): void
    {
        $this->seed(LedCatalogSeeder::class);

        $this->assertSame(14, Category::query()->count());
        $accessories = Category::query()->where('slug', 'led-modules-accessories')->sole();
        $this->assertEqualsCanonicalizing(
            ['LED Modules', 'Power Supplies', 'Control Cards & Video Processors', 'Cables', 'Flight Cases'],
            $accessories->children->pluck('name')->all(),
        );
    }

    public function test_filter_bar_lists_the_values_in_the_category(): void
    {
        $this->get(route('categories.show', $this->rental))
            ->assertOk()
            ->assertSeeInOrder(['Pixel pitch', 'P2.6', 'P3.91', 'P4.81', 'Application', 'Indoor', 'Outdoor', 'Encapsulation', 'SMD', 'GOB'])
            ->assertDontSee('COB');

        // The parent category lists sub-category products and their filters too.
        $this->get(route('categories.show', Category::query()->where('slug', 'rental-led-display')->sole()))
            ->assertSee('P3.91')
            ->assertSee('Rental P2.6 GOB');
    }

    public function test_filters_combine_and_keep_sorting_and_paging(): void
    {
        $this->get(route('categories.show', [$this->rental, 'pitch' => ['2.6'], 'encapsulation' => ['GOB']]))
            ->assertSee('Rental P2.6 GOB')
            ->assertDontSee('Rental P2.6 SMD')
            ->assertDontSee('Rental P3.91 SMD')
            ->assertSee('Clear filters')
            ->assertSee('<link rel="canonical" href="'.route('categories.show', $this->rental).'">', false);

        $this->get(route('categories.show', [$this->rental, 'pitch' => ['2.6', '4.81'], 'sort' => 'price_asc']))
            ->assertSeeInOrder(['Rental P4.81 SMD', 'Rental P2.6 SMD', 'Rental P2.6 GOB'])
            ->assertDontSee('Rental P3.91 SMD')
            ->assertSee('name="pitch[]" value="4.81"', false);

        $this->get(route('categories.show', [$this->rental, 'environment' => ['space'], 'pitch' => ['abc']]))
            ->assertOk()
            ->assertSee('Rental P3.91 SMD');

        $this->get(route('categories.show', [$this->rental, 'pitch' => ['9.9']]))->assertSee('No products match these filters.');

        config(['shop.products_per_page' => 1]);
        $this->get(route('categories.show', [$this->rental, 'environment' => ['indoor'], 'page' => 2]))
            ->assertSee('environment%5B0%5D=indoor', false);
    }

    public function test_search_results_can_be_filtered(): void
    {
        // A two-letter term uses LIKE: FULLTEXT does not see rows inside the test transaction.
        $this->get(route('search', ['q' => 'Re', 'environment' => ['outdoor']]))
            ->assertOk()
            ->assertSee('Rental P3.91 SMD')
            ->assertDontSee('Rental P4.81 SMD');
    }
}
