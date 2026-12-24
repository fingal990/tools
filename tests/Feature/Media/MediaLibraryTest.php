<?php

namespace Tests\Feature\Media;

use App\Models\Brand;
use App\Models\Category;
use App\Models\MediaFile;
use App\Models\MediaFolder;
use App\Models\Page;
use App\Models\Product;
use App\Services\Media\MediaLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MediaLibraryTest extends TestCase
{
    use RefreshDatabase;

    private MediaLibrary $library;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->library = app(MediaLibrary::class);
    }

    public function test_uploads_get_a_stable_path_and_big_images_are_scaled_down(): void
    {
        $folder = $this->library->createFolder('Banners');

        $file = $this->library->store(UploadedFile::fake()->image('Summer Sale.jpg', 2400, 1200), $folder);

        $this->assertSame('Summer Sale.jpg', $file->name);
        $this->assertMatchesRegularExpression('#^media/\d{4}/\d{2}/summer-sale-[a-z0-9]{6}\.jpg$#', $file->path);
        $this->assertSame($folder->id, $file->media_folder_id);
        $this->assertSame([2000, 1000], [$file->width, $file->height]);
        Storage::disk('public')->assertExists($file->path);
        $this->assertSame([2000, 1000], array_slice(getimagesize(Storage::disk('public')->path($file->path)), 0, 2));
    }

    public function test_the_file_type_comes_from_the_content(): void
    {
        $this->expectException(ValidationException::class);

        // An HTML file renamed to .jpg is still not an image. A real temporary
        // file is used because fake uploads report a type based on the name.
        $path = tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($path, '<html><script>alert(1)</script></html>');

        $this->library->store(new UploadedFile($path, 'photo.jpg', null, null, true));
    }

    public function test_renaming_keeps_the_extension_and_the_path(): void
    {
        $file = $this->library->store(UploadedFile::fake()->image('old.png'));
        $path = $file->path;

        $this->library->renameFile($file, 'New / Name.png');

        $file->refresh();
        $this->assertSame('New Name.png', $file->name);
        $this->assertSame($path, $file->path);
    }

    public function test_folder_names_must_be_unique_in_their_parent(): void
    {
        $parent = $this->library->createFolder('Products');
        $this->library->createFolder('Jackets', $parent);
        $this->library->createFolder('Jackets');

        $this->expectException(ValidationException::class);
        $this->library->createFolder('jackets', $parent);
    }

    public function test_only_empty_folders_can_be_deleted(): void
    {
        $folder = $this->library->createFolder('Old');
        $file = $this->library->store(UploadedFile::fake()->image('a.jpg'), $folder);

        try {
            $this->library->deleteFolder($folder);
            $this->fail('A folder with files was deleted.');
        } catch (ValidationException) {
            $this->assertModelExists($folder);
        }

        $this->library->moveFiles([$file->id], null);
        $this->library->deleteFolder($folder);

        $this->assertModelMissing($folder);
        $this->assertNull($file->fresh()->media_folder_id);
    }

    public function test_files_in_use_are_not_deleted(): void
    {
        $used = [];

        foreach (['product', 'description', 'category', 'brand', 'page'] as $place) {
            $used[$place] = $this->library->store(UploadedFile::fake()->image("{$place}.jpg"));
        }
        $unused = $this->library->store(UploadedFile::fake()->image('unused.jpg'));

        Product::factory()->create(['name' => 'Rain Jacket', 'images' => [$used['product']->path]]);
        Product::factory()->create(['description' => '<img src="/storage/'.$used['description']->path.'">']);
        Category::factory()->create(['image' => $used['category']->path]);
        Brand::factory()->create(['logo' => $used['brand']->path]);
        Page::factory()->create(['content' => '<img data-id="'.$used['page']->path.'">']);

        $this->assertSame(['Product image: Rain Jacket'], $this->library->usages($used['product']->path));

        $result = $this->library->deleteFiles(MediaFile::query()->pluck('id')->all());

        $this->assertSame(1, $result['deleted']);
        $this->assertCount(5, $result['kept']);
        $this->assertModelMissing($unused);
        Storage::disk('public')->assertMissing($unused->path);
        Storage::disk('public')->assertExists($used['brand']->path);
    }

    public function test_existing_files_are_imported_into_folders(): void
    {
        Storage::disk('public')->put('products/old-photo.jpg', UploadedFile::fake()->image('x.jpg', 10, 10)->getContent());
        Storage::disk('public')->put('brands/logo.png', UploadedFile::fake()->image('x.png', 10, 10)->getContent());
        Storage::disk('public')->put('notes.txt', 'not a media file');

        $this->artisan('media:import')->expectsOutput('Added 2 files to the file manager.')->assertSuccessful();
        $this->artisan('media:import')->expectsOutput('Added 0 files to the file manager.');

        $file = MediaFile::query()->where('path', 'products/old-photo.jpg')->sole();
        $this->assertSame('Products', $file->folder->name);
        $this->assertSame(10, $file->width);
        $this->assertSame(['Brands', 'Products'], MediaFolder::query()->orderBy('name')->pluck('name')->all());
    }
}
