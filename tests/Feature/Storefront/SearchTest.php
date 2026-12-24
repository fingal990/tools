<?php

namespace Tests\Feature\Storefront;

use App\Models\Product;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

/**
 * Uses DatabaseMigrations instead of RefreshDatabase: MySQL FULLTEXT indexes
 * do not see rows inserted inside an uncommitted transaction.
 */
class SearchTest extends TestCase
{
    use DatabaseMigrations;

    public function test_search_finds_active_products_by_name(): void
    {
        Product::factory()->create(['name' => 'Merino Wool Sweater']);
        Product::factory()->create(['name' => 'Canvas Tote Bag']);
        Product::factory()->inactive()->create(['name' => 'Merino Wool Draft']);

        $this->get(route('search', ['q' => 'merino']))
            ->assertOk()
            ->assertSee('Merino Wool Sweater')
            ->assertDontSee('Canvas Tote Bag')
            ->assertDontSee('Merino Wool Draft');
    }

    public function test_search_matches_word_prefixes_and_requires_every_word(): void
    {
        Product::factory()->create(['name' => 'Leather Wallet']);
        Product::factory()->create(['name' => 'Leather Belt']);

        $this->get(route('search', ['q' => 'leath wall']))
            ->assertOk()
            ->assertSee('Leather Wallet')
            ->assertDontSee('Leather Belt');
    }

    public function test_short_terms_fall_back_to_partial_matching(): void
    {
        Product::factory()->create(['name' => 'Ox Blood Boots']);
        Product::factory()->create(['name' => 'Canvas Sneakers']);

        $this->get(route('search', ['q' => 'ox']))
            ->assertOk()
            ->assertSee('Ox Blood Boots')
            ->assertDontSee('Canvas Sneakers');
    }

    public function test_search_operators_in_input_are_ignored(): void
    {
        Product::factory()->create(['name' => 'Cotton Socks']);

        $this->get(route('search', ['q' => '+cotton -"socks*" ~(']))
            ->assertOk()
            ->assertSee('Cotton Socks');
    }

    public function test_empty_search_shows_a_prompt(): void
    {
        $this->get(route('search'))
            ->assertOk()
            ->assertSee('Enter a product name or keyword');
    }

    public function test_no_results_message(): void
    {
        $this->get(route('search', ['q' => 'nothingmatches']))
            ->assertOk()
            ->assertSee('No products match your search');
    }
}
