<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShippingZoneAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(Admin::factory()->create(), 'admin');
    }

    /**
     * @return array<string, mixed>
     */
    private function method(array $overrides = []): array
    {
        return ['name' => 'Standard', 'description' => '5-10 days', 'is_active' => '1', 'base_price' => '5.00', 'price_per_kg' => '1.50', 'free_over' => '', ...$overrides];
    }

    public function test_the_pages_render(): void
    {
        $zone = ShippingZone::factory()->create(['name' => 'Europe', 'countries' => ['DE', 'FR']]);
        ShippingMethod::factory()->for($zone, 'zone')->create(['name' => 'Express', 'base_price' => 1250]);

        $this->get('/admin/shipping-zones')->assertOk()->assertSee('Europe')->assertSee('Germany、France');
        $this->get('/admin/shipping-zones/create')->assertOk()->assertSee('添加配送方式');
        $this->get("/admin/shipping-zones/{$zone->id}/edit")->assertOk()->assertSee('Express')->assertSee('12.5');
    }

    public function test_a_zone_is_created_with_its_methods_in_order_and_prices_in_cents(): void
    {
        $this->post('/admin/shipping-zones', [
            'name' => 'North America',
            'sort_order' => '1',
            'is_rest_of_world' => '0',
            'countries' => ['US', 'CA'],
            'methods' => [
                $this->method(['name' => 'Standard', 'free_over' => '50']),
                $this->method(['name' => 'Express', 'base_price' => '19.99', 'is_active' => '0']),
            ],
        ])->assertRedirect('/admin/shipping-zones')->assertSessionHasNoErrors();

        $zone = ShippingZone::query()->sole();
        $this->assertSame(['US', 'CA'], $zone->countries);
        $this->assertSame(['Standard', 'Express'], $zone->methods->pluck('name')->all());
        $this->assertSame(5000, $zone->methods[0]->free_over);
        $this->assertSame(150, $zone->methods[0]->price_per_kg);
        $this->assertSame(1999, $zone->methods[1]->base_price);
        $this->assertFalse($zone->methods[1]->is_active);
        $this->assertSame([0, 1], $zone->methods->pluck('sort_order')->all());
    }

    public function test_editing_updates_reorders_adds_and_removes_methods(): void
    {
        $zone = ShippingZone::factory()->create(['countries' => ['US']]);
        $standard = ShippingMethod::factory()->for($zone, 'zone')->create(['name' => 'Standard', 'sort_order' => 0]);
        $express = ShippingMethod::factory()->for($zone, 'zone')->create(['name' => 'Express', 'sort_order' => 1]);
        $old = ShippingMethod::factory()->for($zone, 'zone')->create(['name' => 'Old', 'sort_order' => 2]);
        $other = ShippingMethod::factory()->create(['name' => 'Other zone']);

        $this->put("/admin/shipping-zones/{$zone->id}", [
            'name' => 'USA',
            'countries' => ['US'],
            'methods' => [
                $this->method(['id' => $express->id, 'name' => 'Express']),
                $this->method(['name' => 'Economy', 'base_price' => '2']),
                $this->method(['id' => $standard->id, 'name' => 'Standard Plus']),
                // 别的区域的方式不能被改到这里，按新行处理
                $this->method(['id' => $other->id, 'name' => 'Sneaky']),
            ],
        ])->assertRedirect("/admin/shipping-zones/{$zone->id}/edit")->assertSessionHasNoErrors();

        $this->assertSame(['Express', 'Economy', 'Standard Plus', 'Sneaky'], $zone->fresh()->methods->pluck('name')->all());
        $this->assertModelMissing($old);
        $this->assertSame($express->id, $zone->fresh()->methods[0]->id);
        $this->assertSame('Other zone', $other->fresh()->name);
    }

    public function test_countries_are_required_unless_the_zone_covers_the_rest_of_the_world(): void
    {
        $this->post('/admin/shipping-zones', ['name' => 'Empty', 'is_rest_of_world' => '0', 'methods' => [$this->method()]])
            ->assertSessionHasErrors('countries');

        $this->post('/admin/shipping-zones', ['name' => 'Everywhere else', 'is_rest_of_world' => '1', 'countries' => ['US'], 'methods' => [$this->method()]])
            ->assertSessionHasNoErrors();

        $zone = ShippingZone::query()->sole();
        $this->assertTrue($zone->is_rest_of_world);
        $this->assertSame([], $zone->countries);
    }

    public function test_method_rows_are_validated(): void
    {
        $this->from('/admin/shipping-zones/create')
            ->post('/admin/shipping-zones', ['name' => 'Zone', 'countries' => ['US'], 'methods' => [$this->method(['name' => '', 'base_price' => '-1'])]])
            ->assertRedirect('/admin/shipping-zones/create')
            ->assertSessionHasErrors(['methods.0.name', 'methods.0.base_price']);

        // 返回表单时保留填写的内容
        $this->get('/admin/shipping-zones/create')->assertSee('5-10 days');
    }

    public function test_zones_can_be_deleted(): void
    {
        $zone = ShippingZone::factory()->create();

        $this->delete("/admin/shipping-zones/{$zone->id}")->assertRedirect('/admin/shipping-zones');
        $this->assertModelMissing($zone);
    }
}
