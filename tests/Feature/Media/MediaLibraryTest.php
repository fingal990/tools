<?php

namespace Tests\Feature\Media;

use App\Models\Banner;
use App\Models\BlogPost;
use App\Models\Brand;
use App\Models\Category;
use App\Models\MediaFile;
use App\Models\MediaFolder;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProjectCase;
use App\Models\Quote;
use App\Models\Setting;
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

        $this->assertSame(['商品图片：Rain Jacket'], $this->library->usages($used['product']->path));

        $result = $this->library->deleteFiles(MediaFile::query()->pluck('id')->all());

        $this->assertSame(1, $result['deleted']);
        $this->assertCount(5, $result['kept']);
        $this->assertModelMissing($unused);
        Storage::disk('public')->assertMissing($unused->path);
        Storage::disk('public')->assertExists($used['brand']->path);
    }

    public function test_banner_images_in_use_are_kept(): void
    {
        $desktop = $this->library->store(UploadedFile::fake()->image('desktop.jpg'));
        $mobile = $this->library->store(UploadedFile::fake()->image('mobile.jpg'));
        Banner::factory()->create(['title' => 'Summer Sale', 'image' => $desktop->path]);
        Banner::factory()->create(['title' => 'Rental Week', 'mobile_image' => $mobile->path]);

        $this->assertSame(['首页轮播图：Summer Sale'], $this->library->usages($desktop->path));
        $this->assertSame(['首页轮播图：Rental Week'], $this->library->usages($mobile->path));
        $this->assertKeptAndListed([$desktop, $mobile]);
    }

    public function test_blog_cover_and_content_images_in_use_are_kept(): void
    {
        $cover = $this->library->store(UploadedFile::fake()->image('cover.jpg'));
        $inline = $this->library->store(UploadedFile::fake()->image('inline.jpg'));
        $inlineZh = $this->library->store(UploadedFile::fake()->image('inline-zh.jpg'));
        BlogPost::factory()->create(['title' => 'Choosing a Pitch', 'cover_image' => $cover->path]);
        // The rich editor saves full URLs
        BlogPost::factory()->create(['title' => 'Rental Tips', 'content' => '<p><img src="https://shop.example/storage/'.$inline->path.'"></p>']);
        BlogPost::factory()->create(['title' => 'GOB vs COB', 'content_zh' => '<img src="/storage/'.$inlineZh->path.'" alt="">']);

        $this->assertSame(['博客封面：Choosing a Pitch'], $this->library->usages($cover->path));
        $this->assertSame(['博客正文：Rental Tips'], $this->library->usages($inline->path));
        $this->assertSame(['博客正文：GOB vs COB'], $this->library->usages($inlineZh->path));
        $this->assertKeptAndListed([$cover, $inline, $inlineZh]);
    }

    public function test_project_case_cover_gallery_and_content_images_in_use_are_kept(): void
    {
        $cover = $this->library->store(UploadedFile::fake()->image('cover.jpg'));
        $gallery = $this->library->store(UploadedFile::fake()->image('gallery.jpg'));
        $inline = $this->library->store(UploadedFile::fake()->image('inline.jpg'));
        ProjectCase::factory()->create(['title' => 'Dubai Mall', 'cover' => $cover->path, 'images' => ['media/other.jpg', $gallery->path]]);
        ProjectCase::factory()->create(['title' => 'Berlin Stage', 'content_zh' => '<img src="https://shop.example/storage/'.$inline->path.'">']);

        $this->assertSame(['工程案例封面：Dubai Mall'], $this->library->usages($cover->path));
        $this->assertSame(['工程案例图集：Dubai Mall'], $this->library->usages($gallery->path));
        $this->assertSame(['工程案例正文：Berlin Stage'], $this->library->usages($inline->path));
        $this->assertKeptAndListed([$cover, $gallery, $inline]);
    }

    public function test_store_setting_images_in_use_are_kept_with_the_field_name(): void
    {
        $logo = $this->library->store(UploadedFile::fake()->image('logo.png'));
        $hero = $this->library->store(UploadedFile::fake()->image('hero.jpg'));
        Setting::query()->create(['key' => 'site_logo', 'value' => $logo->path]);
        Setting::query()->create(['key' => 'quote_logo', 'value' => $logo->path]);
        Setting::query()->create(['key' => 'home_hero_image', 'value' => $hero->path]);
        // Other settings that happen to contain the path are not images
        Setting::query()->create(['key' => 'footer_about', 'value' => $hero->path]);

        $this->assertSame(['店铺设置：网站 Logo', '店铺设置：PDF 报价单 Logo'], $this->library->usages($logo->path));
        $this->assertSame(['店铺设置：首页横幅背景图'], $this->library->usages($hero->path));
        $this->assertKeptAndListed([$logo, $hero]);
    }

    public function test_quotations_using_a_product_photo_are_counted_in_one_entry(): void
    {
        $photo = $this->library->store(UploadedFile::fake()->image('cabinet.jpg'));
        $other = $this->library->store(UploadedFile::fake()->image('other.jpg'));
        foreach ([[$photo->path], [$other->path, $photo->path], [$photo->path], [$other->path]] as $i => $images) {
            Quote::query()->create([
                'token' => "token-{$i}", 'status' => 'generated', 'summary' => ['product_name' => 'P4.81', 'images' => $images],
                'items' => [], 'total' => 100, 'currency' => 'USD',
            ]);
        }

        $this->assertSame(['报价单（3 张）'], $this->library->usages($photo->path));
        $this->assertSame(['报价单（2 张）'], $this->library->usages($other->path));
        $this->assertKeptAndListed([$photo, $other]);
    }

    public function test_json_escaped_urls_count_as_used(): void
    {
        $file = $this->library->store(UploadedFile::fake()->image('escaped.jpg'));
        $escaped = str_replace('/', '\/', 'https://shop.example/storage/'.$file->path);
        Page::factory()->create(['title' => 'About', 'content' => '<div data-gallery=\'["'.$escaped.'"]\'></div>']);

        $this->assertSame(['页面：About'], $this->library->usages($file->path));
    }

    public function test_files_with_similar_names_are_not_mistaken_for_each_other(): void
    {
        Storage::disk('public')->put('banner.jpg', UploadedFile::fake()->image('x.jpg', 10, 10)->getContent());
        $this->library->importExisting();
        $root = MediaFile::query()->where('path', 'banner.jpg')->sole();
        Page::factory()->create(['content' => '<img src="/storage/media/2027/01/summer-banner.jpg"><img src="/storage/banner.jpg.webp">']);
        BlogPost::factory()->create(['content' => '<img src="/storage/old-banner.jpg">']);

        $this->assertSame([], $this->library->usages($root->path));
        $this->assertSame(1, $this->library->deleteFiles([$root->id])['deleted']);
    }

    /**
     * @param  list<MediaFile>  $files
     */
    private function assertKeptAndListed(array $files): void
    {
        $result = $this->library->deleteFiles(array_map(fn (MediaFile $file) => $file->id, $files));

        $this->assertSame(0, $result['deleted']);
        foreach ($files as $file) {
            $this->assertModelExists($file);
            Storage::disk('public')->assertExists($file->path);
            $this->assertSame($this->library->usages($file->path), $result['kept'][$file->name]);
        }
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
