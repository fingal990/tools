<?php

namespace Tests\Feature\Media;

use App\Enums\AdminRole;
use App\Filament\Pages\FileManager;
use App\Models\Admin;
use App\Models\MediaFile;
use App\Models\MediaFolder;
use App\Models\Product;
use App\Services\Media\MediaLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class FileManagerPageTest extends TestCase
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

    public function test_the_page_lists_folders_and_files(): void
    {
        $folder = MediaFolder::query()->create(['name' => 'Banners']);
        $this->upload('top.jpg');
        $this->upload('inside.jpg', $folder);

        $this->get(FileManager::getUrl())->assertOk()->assertSee('Banners')->assertSee('top.jpg')->assertDontSee('inside.jpg');

        Livewire::test(FileManager::class)
            ->call('openFolder', $folder->id)
            ->assertSee('inside.jpg')
            ->assertDontSee('top.jpg')
            ->set('search', 'top')
            ->assertSee('top.jpg');
    }

    public function test_folders_can_be_created_renamed_and_deleted(): void
    {
        Livewire::test(FileManager::class)
            ->callAction('createFolder', ['name' => 'Lookbook'])
            ->assertHasNoActionErrors();

        $folder = MediaFolder::query()->where('name', 'Lookbook')->sole();

        Livewire::test(FileManager::class)
            ->callAction('renameFolder', data: ['name' => 'Lookbook 2027'], arguments: ['folder' => $folder->id])
            ->callAction('deleteFolder', arguments: ['folder' => $folder->id]);

        $this->assertModelMissing($folder);
    }

    public function test_many_files_can_be_uploaded_at_once_into_the_open_folder(): void
    {
        $folder = MediaFolder::query()->create(['name' => 'Products']);

        Livewire::test(FileManager::class, ['folderId' => $folder->id])
            ->set('folderId', $folder->id)
            ->callAction('upload', ['files' => [
                UploadedFile::fake()->image('one.jpg'),
                UploadedFile::fake()->image('two.png'),
                UploadedFile::fake()->create('guide.pdf', 20, 'application/pdf'),
            ]])
            ->assertHasNoActionErrors()
            ->assertNotified();

        $this->assertSame(['one.jpg', 'two.png'], MediaFile::query()->where('media_folder_id', $folder->id)->images()->orderBy('name')->pluck('name')->all());
    }

    public function test_files_can_be_renamed_and_moved_one_by_one_or_in_bulk(): void
    {
        $target = MediaFolder::query()->create(['name' => 'Archive']);
        $a = $this->upload('a.jpg');
        $b = $this->upload('b.jpg');
        $c = $this->upload('c.jpg');

        Livewire::test(FileManager::class)
            ->callAction('renameFile', data: ['name' => 'Front view'], arguments: ['file' => $a->id])
            ->callAction('moveFile', data: ['folder' => $target->id], arguments: ['file' => $a->id])
            ->set('selected', [$b->id, $c->id])
            ->callAction('moveSelected', data: ['folder' => $target->id])
            ->assertSet('selected', []);

        $this->assertSame('Front view.jpg', $a->fresh()->name);
        $this->assertSame(3, $target->files()->count());
    }

    public function test_bulk_delete_keeps_files_that_are_in_use(): void
    {
        $used = $this->upload('used.jpg');
        $unused = $this->upload('unused.jpg');
        Product::factory()->create(['images' => [$used->path]]);

        Livewire::test(FileManager::class)
            ->set('selected', [$used->id, $unused->id])
            ->callAction('deleteSelected')
            ->assertNotified('Deleted 1. Kept 1 still in use:');

        $this->assertModelExists($used);
        $this->assertModelMissing($unused);
    }

    public function test_fulfillment_staff_cannot_open_the_file_manager(): void
    {
        $this->actingAs(Admin::factory()->role(AdminRole::Fulfillment)->create(), 'admin');

        $this->get(FileManager::getUrl())->assertForbidden();
    }
}
