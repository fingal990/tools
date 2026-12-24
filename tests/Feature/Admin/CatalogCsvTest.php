<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminRole;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Admin;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Catalog\CatalogCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class CatalogCsvTest extends TestCase
{
    use RefreshDatabase;

    private function csvFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, $contents);

        return $path;
    }

    private function export(callable $write): string
    {
        $out = fopen('php://memory', 'w+');
        $write($out);
        rewind($out);

        return stream_get_contents($out);
    }

    public function test_products_are_created_and_updated_by_sku(): void
    {
        Product::factory()->create(['sku' => 'TEE-1', 'name' => 'Old Name', 'price' => 1000, 'quantity' => 3, 'weight' => 200]);

        $result = app(CatalogCsv::class)->importProducts($this->csvFile(
            "\xEF\xBB\xBFsku,name,price,quantity,weight,brand,categories,is_active\n".
            "TEE-1,New Name,12.50,,,,,\n".
            "HOOD-1,Zip Hoodie,49.99,7,650,Northwind,Clothing|Hoodies,1\n",
        ));

        $this->assertSame('1 created, 1 updated.', $result->summary());

        $tee = Product::query()->where('sku', 'TEE-1')->sole();
        $this->assertSame('New Name', $tee->name);
        $this->assertSame(1250, $tee->price);
        $this->assertSame(3, $tee->quantity, 'Empty cells keep the current value.');
        $this->assertSame(200, $tee->weight);

        $hoodie = Product::query()->where('sku', 'HOOD-1')->sole();
        $this->assertSame(4999, $hoodie->price);
        $this->assertSame('zip-hoodie', $hoodie->slug);
        $this->assertSame('Northwind', $hoodie->brand->name);
        $this->assertEqualsCanonicalizing(['Clothing', 'Hoodies'], $hoodie->categories->pluck('name')->all());
        $this->assertSame(1, Brand::query()->count());
        $this->assertSame(2, Category::query()->count());
    }

    public function test_invalid_rows_are_skipped_with_their_line_number(): void
    {
        $result = app(CatalogCsv::class)->importProducts($this->csvFile(
            "sku,name,price,images\n".
            "OK-1,Good Product,10.00,products/a.jpg\n".
            "BAD-1,No Price,,\n".
            "BAD-2,Bad Price,abc,\n".
            "BAD-3,Remote Image,5.00,https://example.com/x.jpg\n",
        ));

        $this->assertSame(1, $result->created);
        $this->assertCount(3, $result->errors);
        $this->assertStringStartsWith('Row 3:', $result->errors[0]);
        $this->assertStringStartsWith('Row 5: Images must be paths', $result->errors[2]);
        $this->assertSame(['products/a.jpg'], Product::query()->where('sku', 'OK-1')->sole()->images);
    }

    public function test_files_without_the_required_columns_are_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Missing columns: price.');

        app(CatalogCsv::class)->importProducts($this->csvFile("sku,name\nA,B\n"));
    }

    public function test_variants_are_imported_for_existing_products(): void
    {
        $product = Product::factory()->create(['sku' => 'TEE-1']);
        ProductVariant::factory()->for($product)->create(['sku' => 'TEE-1-S', 'name' => 'Small', 'quantity' => 1]);
        Product::factory()->create(['sku' => 'OTHER']);

        $result = app(CatalogCsv::class)->importVariants($this->csvFile(
            "product_sku,sku,name,options,price,quantity\n".
            "TEE-1,TEE-1-S,,,,9\n".
            "TEE-1,TEE-1-M,Medium,Size:M|Color:Red,21.00,4\n".
            "MISSING,X-1,Thing,,,1\n".
            "OTHER,TEE-1-M,Stolen,,,1\n",
        ));

        $this->assertSame(1, $result->created);
        $this->assertSame(1, $result->updated);
        $this->assertCount(2, $result->errors);
        $this->assertSame(9, ProductVariant::query()->where('sku', 'TEE-1-S')->sole()->quantity);

        $medium = ProductVariant::query()->where('sku', 'TEE-1-M')->sole();
        $this->assertSame($product->id, $medium->product_id);
        $this->assertSame(['Size' => 'M', 'Color' => 'Red'], $medium->options);
        $this->assertSame(2100, $medium->price);
    }

    public function test_export_round_trips_and_neutralises_formulas(): void
    {
        $brand = Brand::factory()->create(['name' => 'Northwind']);
        $category = Category::factory()->create(['name' => 'Jackets']);
        $product = Product::factory()->for($brand)->create(['sku' => 'RJ-1', 'name' => '=HYPERLINK("http://evil")', 'price' => 4999, 'images' => ['products/a.jpg']]);
        $product->categories()->attach($category);
        ProductVariant::factory()->for($product)->create(['sku' => 'RJ-1-M', 'name' => 'M', 'options' => ['Size' => 'M'], 'price' => null]);

        $csv = app(CatalogCsv::class);
        $products = $this->export(fn ($out) => $csv->exportProducts($out));
        $variants = $this->export(fn ($out) => $csv->exportVariants($out));

        $this->assertStringStartsWith(implode(',', CatalogCsv::PRODUCT_COLUMNS), $products);
        $this->assertStringContainsString('RJ-1', $products);
        $this->assertStringContainsString('49.99', $products);
        $this->assertStringContainsString('Northwind', $products);
        $this->assertStringContainsString("'=HYPERLINK", $products);
        $this->assertStringContainsString('RJ-1,RJ-1-M,M,Size:M,,', $variants);

        // Importing the export unchanged leaves the catalog as it was (apart from the escaped name).
        $result = $csv->importProducts($this->csvFile($products));
        $this->assertSame('0 created, 1 updated.', $result->summary());
        $this->assertSame(4999, $product->fresh()->price);
    }

    public function test_admins_can_export_and_import_from_the_product_list(): void
    {
        $this->actingAs(Admin::factory()->role(AdminRole::Catalog)->create(), 'admin');
        Product::factory()->create(['sku' => 'RJ-1']);

        Livewire::test(ListProducts::class)
            ->callAction('exportProducts')
            ->assertFileDownloaded('products-'.now()->format('Y-m-d').'.csv');

        $file = UploadedFile::fake()->createWithContent('products.csv', "sku,name,price\nNEW-1,Imported Product,15.00\n");

        Livewire::test(ListProducts::class)
            ->callAction('importProducts', ['file' => $file])
            ->assertHasNoActionErrors()
            ->assertNotified('Import finished: 1 created, 0 updated.');

        $this->assertSame(1500, Product::query()->where('sku', 'NEW-1')->sole()->price);
    }
}
