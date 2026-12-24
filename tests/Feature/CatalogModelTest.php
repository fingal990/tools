<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_slugs_are_generated_and_kept_unique(): void
    {
        $first = Product::factory()->create(['name' => 'Classic Tee', 'slug' => null]);
        $second = Product::factory()->create(['name' => 'Classic Tee', 'slug' => null]);

        $this->assertSame('classic-tee', $first->slug);
        $this->assertSame('classic-tee-2', $second->slug);
    }

    public function test_category_tree_helpers(): void
    {
        $root = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $root->id]);
        $grandchild = Category::factory()->create(['parent_id' => $child->id]);
        Category::factory()->create();

        $this->assertEqualsCanonicalizing([$root->id, $child->id, $grandchild->id], $root->descendantIds());
        $this->assertSame([$root->id, $child->id], $grandchild->ancestors()->pluck('id')->all());
    }

    public function test_stock_uses_variants_when_present(): void
    {
        $simple = Product::factory()->create(['quantity' => 4]);
        $withVariants = Product::factory()->create(['quantity' => 99]);
        ProductVariant::factory()->for($withVariants)->create(['quantity' => 0]);
        ProductVariant::factory()->for($withVariants)->create(['quantity' => 2]);

        $this->assertSame(4, $simple->stock());
        $this->assertSame(2, $withVariants->fresh()->stock());
        $this->assertTrue($withVariants->fresh()->inStock());
    }

    public function test_variant_price_falls_back_to_product_price(): void
    {
        $product = Product::factory()->create(['price' => 1500]);
        $inherits = ProductVariant::factory()->for($product)->create(['price' => null]);
        $overrides = ProductVariant::factory()->for($product)->create(['price' => 1800]);

        $this->assertSame(1500, $inherits->effectivePrice());
        $this->assertSame(1800, $overrides->effectivePrice());
    }

    public function test_money_helpers(): void
    {
        $this->assertSame(1999, Money::toCents('19.99'));
        $this->assertSame(1000, Money::toCents(10));
        $this->assertSame(29, Money::toCents('0.285'));
        $this->assertNull(Money::toCents(''));
        $this->assertSame(19.99, Money::fromCents(1999));
        $this->assertSame('$19.99', Money::format(1999));
    }
}
