<?php

namespace Tests\Feature\Media;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Banner;
use App\Models\MediaFile;
use App\Models\MediaFolder;
use App\Models\Product;
use App\Services\Media\MediaLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FileManagerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');
    }

    private function upload(string $name, ?MediaFolder $folder = null): MediaFile
    {
        return app(MediaLibrary::class)->store(UploadedFile::fake()->image($name), $folder);
    }

    public function test_the_page_renders(): void
    {
        $this->get('/admin/file-manager')->assertOk()->assertSee('文件管理器')->assertSee('adminMediaLibrary');
    }

    public function test_folders_and_files_are_listed_and_searched(): void
    {
        $folder = MediaFolder::query()->create(['name' => 'Banners']);
        $this->upload('top.jpg');
        $this->upload('inside.jpg', $folder);

        $this->getJson('/admin/media/folders')
            ->assertOk()
            ->assertJsonPath('folders.0.name', 'Banners')
            ->assertJsonPath('folders.0.files_count', 1)
            ->assertJsonPath('stats.files', 2)
            ->assertJsonPath('stats.root', 1);

        $this->getJson('/admin/media/files?scope=root')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'top.jpg');
        $this->getJson("/admin/media/files?scope=folder&folder={$folder->id}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'inside.jpg');
        // 搜索覆盖全部文件夹
        $this->getJson("/admin/media/files?scope=folder&folder={$folder->id}&q=top")->assertJsonPath('data.0.name', 'top.jpg');
        $this->getJson('/admin/media/files?type=pdf')->assertJsonCount(0, 'data');
        $this->getJson('/admin/media/files?sort=evil')->assertUnprocessable();
    }

    public function test_folders_can_be_created_renamed_and_deleted(): void
    {
        $id = $this->postJson('/admin/media/folders', ['name' => 'Lookbook'])->assertCreated()->json('folder.id');
        $this->postJson('/admin/media/folders', ['name' => 'lookbook'])->assertUnprocessable()->assertJsonValidationErrors('name');

        $this->patchJson("/admin/media/folders/{$id}", ['name' => 'Lookbook 2027'])->assertOk()->assertJsonPath('folder.name', 'Lookbook 2027');

        $folder = MediaFolder::query()->findOrFail($id);
        $this->upload('in.jpg', $folder);
        $this->deleteJson("/admin/media/folders/{$id}")->assertUnprocessable();

        MediaFile::query()->delete();
        $this->deleteJson("/admin/media/folders/{$id}")->assertOk();
        $this->assertModelMissing($folder);
    }

    public function test_many_files_can_be_uploaded_at_once_and_bad_ones_are_reported(): void
    {
        $folder = MediaFolder::query()->create(['name' => 'Products']);

        $response = $this->post('/admin/media/files', [
            'folder_id' => $folder->id,
            'files' => [
                UploadedFile::fake()->image('one.jpg'),
                UploadedFile::fake()->image('two.png'),
                UploadedFile::fake()->create('guide.pdf', 20, 'application/pdf'),
                UploadedFile::fake()->create('script.php', 1, 'text/x-php'),
            ],
        ], ['Accept' => 'application/json']);

        $response->assertCreated()->assertJsonCount(3, 'uploaded')->assertJsonCount(1, 'failed')->assertJsonPath('failed.0.name', 'script.php');

        $this->assertSame(['guide.pdf', 'one.jpg', 'two.png'], $folder->files()->orderBy('name')->pluck('name')->all());
    }

    public function test_images_only_uploads_reject_pdfs(): void
    {
        $this->post('/admin/media/files', ['images_only' => '1', 'files' => [UploadedFile::fake()->create('guide.pdf', 20, 'application/pdf')]], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonCount(1, 'failed');
    }

    public function test_files_can_be_renamed_and_moved_one_by_one_or_in_bulk(): void
    {
        $target = MediaFolder::query()->create(['name' => 'Archive']);
        $a = $this->upload('a.jpg');
        $b = $this->upload('b.jpg');
        $c = $this->upload('c.jpg');

        $this->patchJson("/admin/media/files/{$a->id}", ['name' => 'Front view'])->assertOk()->assertJsonPath('file.name', 'Front view.jpg');
        $this->postJson('/admin/media/files/move', ['ids' => [$a->id], 'folder_id' => $target->id])->assertOk()->assertJsonPath('moved', 1);
        $this->postJson('/admin/media/files/move', ['ids' => [$b->id, $c->id], 'folder_id' => $target->id])->assertOk();

        $this->assertSame(3, $target->files()->count());
        $this->assertSame($a->path, $a->fresh()->path);

        $this->postJson('/admin/media/files/move', ['ids' => [$c->id], 'folder_id' => null])->assertOk()->assertJsonPath('message', '已将 1 个文件移动到「根目录」。');
        $this->assertNull($c->fresh()->media_folder_id);
    }

    public function test_bulk_delete_keeps_files_that_are_in_use(): void
    {
        $used = $this->upload('used.jpg');
        $unused = $this->upload('unused.jpg');
        Product::factory()->create(['name' => 'Rain Jacket', 'images' => [$used->path]]);

        $this->getJson("/admin/media/files/{$used->id}")->assertOk()->assertJsonPath('usages.0', '商品图片：Rain Jacket');

        $this->postJson('/admin/media/files/delete', ['ids' => [$used->id, $unused->id]])
            ->assertOk()
            ->assertJsonPath('deleted', 1)
            ->assertJsonPath('kept.0.name', 'used.jpg')
            ->assertJsonPath('kept.0.usages.0', '商品图片：Rain Jacket');

        $this->assertModelExists($used);
        $this->assertModelMissing($unused);
        Storage::disk('public')->assertMissing($unused->path);
    }

    public function test_deleting_a_banner_image_keeps_it_and_says_where_it_is_used(): void
    {
        $file = $this->upload('hero.jpg');
        Banner::factory()->create(['title' => 'Summer Sale', 'image' => $file->path]);

        $this->getJson("/admin/media/files/{$file->id}")->assertOk()->assertJsonPath('usages', ['首页轮播图：Summer Sale']);
        $this->postJson('/admin/media/files/delete', ['ids' => [$file->id]])
            ->assertOk()
            ->assertJsonPath('deleted', 0)
            ->assertJsonPath('kept.0.usages', ['首页轮播图：Summer Sale'])
            ->assertJsonPath('message', '已删除 0 个文件；1 个文件正在被使用，已保留。');
        $this->assertModelExists($file);
        Storage::disk('public')->assertExists($file->path);
    }

    public function test_images_in_chinese_descriptions_count_as_used(): void
    {
        $file = $this->upload('zh.jpg');
        Product::factory()->create(['name' => 'Lamp', 'description_zh' => '<img src="/storage/'.$file->path.'">']);

        $this->assertSame(['商品描述：Lamp'], app(MediaLibrary::class)->usages($file->path));
    }

    public function test_fulfillment_staff_cannot_use_the_file_manager(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Fulfillment)->create(), 'admin');

        $this->get('/admin/file-manager')->assertForbidden();
        $this->getJson('/admin/media/files')->assertForbidden();
        $this->post('/admin/media/files', ['files' => [UploadedFile::fake()->image('x.jpg')]], ['Accept' => 'application/json'])->assertForbidden();
    }
}
