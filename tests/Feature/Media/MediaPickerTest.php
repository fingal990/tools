<?php

namespace Tests\Feature\Media;

use App\Enums\AdminRole;
use App\Filament\Resources\Brands\Pages\CreateBrand;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\ProductResource;
use App\Livewire\MediaPicker;
use App\Models\Admin;
use App\Models\Brand;
use App\Models\MediaFile;
use App\Models\MediaFolder;
use App\Models\Product;
use App\Services\Media\MediaLibrary;
use Filament\Forms\Components\RichEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class MediaPickerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAs(Admin::factory()->role(AdminRole::Catalog)->create(), 'admin');
    }

    private function upload(string $name, ?MediaFolder $folder = null): MediaFile
    {
        return app(MediaLibrary::class)->store(UploadedFile::fake()->image($name), $folder);
    }

    public function test_the_picker_sends_chosen_files_to_the_form_field(): void
    {
        $first = $this->upload('first.jpg');
        $second = $this->upload('second.jpg');

        Livewire::test(MediaPicker::class, ['field' => 'data.images', 'modalId' => 'picker', 'multiple' => true])
            ->assertSee('first.jpg')
            ->call('toggle', $first->path)
            ->call('toggle', $second->path)
            ->call('confirm')
            ->assertDispatched('media-picked', fn (string $event, array $params) => $params['field'] === 'data.images'
                && array_column($params['files'], 'path') === [$first->path, $second->path])
            ->assertDispatched('close-modal', id: 'picker')
            ->assertSet('picked', []);
    }

    public function test_single_pickers_keep_one_file(): void
    {
        $first = $this->upload('first.jpg');
        $second = $this->upload('second.jpg');

        Livewire::test(MediaPicker::class, ['field' => 'data.logo', 'modalId' => 'picker'])
            ->call('toggle', $first->path)
            ->call('toggle', $second->path)
            ->assertSet('picked', [$second->path]);
    }

    public function test_files_uploaded_in_the_picker_go_into_the_library_and_are_ticked(): void
    {
        $folder = MediaFolder::query()->create(['name' => 'Products']);

        $component = Livewire::test(MediaPicker::class, ['field' => 'data.images', 'modalId' => 'picker', 'multiple' => true])
            ->call('openFolder', $folder->id)
            ->set('uploads', [UploadedFile::fake()->image('new-a.jpg'), UploadedFile::fake()->image('new-b.jpg')])
            ->assertHasNoErrors();

        $files = MediaFile::query()->where('media_folder_id', $folder->id)->orderBy('id')->get();
        $this->assertCount(2, $files);
        $component->assertSet('picked', $files->pluck('path')->all());
    }

    public function test_the_picker_rejects_non_images_and_can_create_folders(): void
    {
        Livewire::test(MediaPicker::class, ['field' => 'data.images', 'modalId' => 'picker', 'multiple' => true])
            ->set('uploads', [UploadedFile::fake()->create('manual.pdf', 10, 'application/pdf')])
            ->assertHasErrors('uploads.0')
            ->set('newFolder', 'Spring')
            ->call('createFolder')
            ->assertSet('newFolder', '');

        $this->assertSame(0, MediaFile::query()->count());
        $this->assertTrue(MediaFolder::query()->where('name', 'Spring')->exists());
    }

    public function test_admins_without_file_access_cannot_use_the_picker(): void
    {
        $this->actingAs(Admin::factory()->role(AdminRole::Fulfillment)->create(), 'admin');

        Livewire::test(MediaPicker::class, ['field' => 'data.images', 'modalId' => 'picker'])->assertForbidden();
    }

    public function test_products_store_the_chosen_images_in_order(): void
    {
        $main = $this->upload('main.jpg');
        $side = $this->upload('side.jpg');

        $this->get(ProductResource::getUrl('create'))->assertOk()->assertSee('Choose from file manager');

        Livewire::test(CreateProduct::class)
            ->fillForm(['name' => 'Rain Jacket', 'price' => '49.00', 'images' => [$side->path, $main->path]])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::query()->where('name', 'Rain Jacket')->sole();
        $this->assertSame([$side->path, $main->path], $product->images);

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->assertSee('side.jpg')
            ->assertFormSet(['images' => [$side->path, $main->path]]);
    }

    public function test_paths_that_are_not_in_the_store_are_rejected(): void
    {
        Livewire::test(CreateProduct::class)
            ->fillForm(['name' => 'Bad', 'price' => '1', 'images' => ['../../.env']])
            ->call('create')
            ->assertHasFormErrors(['images']);

        Livewire::test(CreateBrand::class)
            ->fillForm(['name' => 'Northwind', 'logo' => 'media/missing.png'])
            ->call('create')
            ->assertHasFormErrors(['logo']);

        $logo = $this->upload('logo.png');

        Livewire::test(CreateBrand::class)
            ->fillForm(['name' => 'Northwind', 'logo' => $logo->path])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame($logo->path, Brand::query()->sole()->logo);
    }

    public function test_rich_editor_uploads_go_into_the_file_manager(): void
    {
        $form = Livewire::test(CreateProduct::class)->instance()->form;
        $editor = collect($form->getFlatComponents())->first(fn ($component) => $component instanceof RichEditor);

        $this->assertSame('public', $editor->getFileAttachmentsDiskName());
        $this->assertContains('mediaLibrary', collect($editor->getPlugins())->flatMap->getEnabledToolbarButtons()->all());
    }
}
