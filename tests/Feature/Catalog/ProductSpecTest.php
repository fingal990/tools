<?php

namespace Tests\Feature\Catalog;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Product;
use App\Models\ProductSpec;
use App\Services\Catalog\CatalogCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductSpecTest extends TestCase
{
    use RefreshDatabase;

    public function test_derived_values_match_the_reference_quotation(): void
    {
        $spec = ProductSpec::factory()->make();

        $this->assertTrue($spec->isCabinet());
        $this->assertSame('4.81', $spec->pitchLabel());
        $this->assertSame([52, 52], $spec->moduleResolution());
        $this->assertSame([104, 104], $spec->cabinetResolution());
        $this->assertSame([2, 2], $spec->modulesPerCabinet());

        $rows = collect($spec->rows())->pluck('value', 'label');
        $this->assertSame('52 x 52 = 2,704 dots', $rows['Module resolution']);
        $this->assertSame('104 x 104 = 10,816 dots', $rows['Cabinet resolution']);
        $this->assertSame('2 x 2 = 4 pcs', $rows['Modules per cabinet']);
        $this->assertSame('about 8 kg/pcs', $rows['Cabinet weight']);
        $this->assertSame('640 / 200 W/sqm', $rows['Max / average power consumption']);

        $this->assertFalse((new ProductSpec(['pixel_pitch' => '2.6']))->isCabinet());
    }

    public function test_admin_saves_led_parameters_with_extra_rows(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');

        $this->post('/admin/products', [
            'name' => 'P4.81 Rental Cabinet',
            'sku' => 'ISR-P4.81',
            'price' => '155',
            'is_active' => '1',
            'spec' => [
                'pixel_pitch' => '4.81', 'led_type' => 'SMD2020', 'encapsulation' => 'SMD', 'environment' => 'indoor',
                'module_width' => '250', 'module_height' => '250', 'cabinet_width' => '500', 'cabinet_height' => '500',
                'cabinet_weight' => '8', 'max_power' => '640', 'avg_power' => '200',
                'extra' => [['label' => 'Cabinet material', 'value' => 'Die-casting aluminium'], ['label' => '', 'value' => '']],
                'note' => 'The main controller is not included in our price.',
            ],
        ])->assertSessionHasNoErrors();

        $product = Product::query()->where('name', 'P4.81 Rental Cabinet')->sole();
        $this->assertSame('4.810', $product->spec->pixel_pitch);
        $this->assertSame(500, $product->spec->cabinet_width);
        $this->assertSame([['label' => 'Cabinet material', 'value' => 'Die-casting aluminium']], $product->spec->extra);

        $this->get("/admin/products/{$product->id}/edit")->assertOk()->assertSee('箱体分辨率 104×104');

        // Clearing every field removes the parameter record.
        $this->put("/admin/products/{$product->id}", ['name' => 'P4.81 Rental Cabinet', 'sku' => 'ISR-P4.81', 'price' => '155', 'spec' => ['pixel_pitch' => '']])
            ->assertSessionHasNoErrors();
        $this->assertNull($product->fresh()->spec);
    }

    public function test_led_parameters_are_validated(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');

        $this->post('/admin/products', [
            'name' => 'Bad', 'price' => '1',
            'spec' => ['pixel_pitch' => '-1', 'encapsulation' => 'DIP', 'environment' => 'space', 'cabinet_width' => 'wide'],
        ])->assertSessionHasErrors(['spec.pixel_pitch', 'spec.encapsulation', 'spec.environment', 'spec.cabinet_width']);
    }

    public function test_storefront_shows_the_specification_table_and_structured_data(): void
    {
        $spec = ProductSpec::factory()->create(['extra' => [['label' => 'Default receiving card', 'value' => 'Huidu HD-R708']], 'note' => 'Controller not included.']);

        $this->get(route('products.show', $spec->product))
            ->assertOk()
            ->assertSee('Specifications')
            ->assertSeeInOrder(['LED lamp', 'SMD2020', 'Pixel pitch', '4.81 mm', 'Cabinet resolution', '104 x 104 = 10,816 dots', 'Default receiving card', 'Huidu HD-R708'])
            ->assertSee('Controller not included.')
            ->assertSee('"@type":"PropertyValue"', false);

        $plain = Product::factory()->create();
        $this->get(route('products.show', $plain))->assertOk()->assertDontSee('id="specifications"', false);
    }

    public function test_csv_round_trip_keeps_led_parameters(): void
    {
        ProductSpec::factory()->create([
            'product_id' => Product::factory()->create(['sku' => 'P481'])->id,
            'extra' => [['label' => 'Input voltage', 'value' => '110-220V']],
            'note' => 'Note text',
        ]);

        $out = fopen('php://memory', 'w+');
        app(CatalogCsv::class)->exportProducts($out);
        rewind($out);
        $csv = stream_get_contents($out);

        $this->assertStringContainsString('pixel_pitch', $csv);
        $this->assertStringContainsString('4.81', $csv);
        $this->assertStringContainsString('Input voltage:110-220V', $csv);

        Product::query()->delete();

        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, str_replace('P481', 'P481-NEW', $csv));
        $result = app(CatalogCsv::class)->importProducts($path);

        $this->assertSame([], $result->errors);
        $spec = Product::query()->where('sku', 'P481-NEW')->sole()->spec;
        $this->assertSame('4.810', $spec->pixel_pitch);
        $this->assertSame(500, $spec->cabinet_height);
        $this->assertSame('indoor', $spec->environment);
        $this->assertSame([['label' => 'Input voltage', 'value' => '110-220V']], $spec->extra);
        $this->assertSame('Note text', $spec->note);
    }
}
