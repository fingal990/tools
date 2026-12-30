<?php

namespace Tests\Feature\Content;

use App\Enums\AdminPermission;
use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Banner;
use App\Models\MediaFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BannerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(MediaFile::DISK);
        Storage::disk(MediaFile::DISK)->put('banners/stage.jpg', 'x');
    }

    public function test_home_shows_active_scheduled_banners_in_order(): void
    {
        Banner::factory()->create(['title' => 'Second Slide', 'sort_order' => 2]);
        Banner::factory()->create(['title' => 'First Slide', 'sort_order' => 1, 'button_text' => 'Get a quote', 'link' => '/quote', 'image_alt' => 'Concert stage screen']);
        Banner::factory()->create(['title' => 'Hidden Slide', 'is_active' => false]);
        Banner::factory()->create(['title' => 'Future Slide', 'starts_at' => now()->addDay()]);
        Banner::factory()->create(['title' => 'Expired Slide', 'ends_at' => now()->subDay()]);

        $this->get('/')
            ->assertOk()
            ->assertSee('bannerCarousel', false)
            ->assertSeeInOrder(['First Slide', 'Second Slide'])
            ->assertSee('alt="Concert stage screen"', false)
            ->assertSee('fetchpriority="high"', false)
            ->assertSee('<h1', false)
            ->assertDontSee('Hidden Slide')
            ->assertDontSee('Future Slide')
            ->assertDontSee('Expired Slide')
            ->assertDontSee('Explore Catalog');
    }

    public function test_home_falls_back_to_the_default_hero(): void
    {
        $this->get('/')->assertOk()->assertSee('Explore Catalog')->assertDontSee('bannerCarousel', false);
    }

    public function test_admin_crud_and_validation(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');

        $this->get('/admin/banners')->assertOk()->assertSee('还没有轮播图');
        $this->get('/admin/banners/create')->assertOk();

        $this->post('/admin/banners', [
            'title' => 'Rental screens', 'image' => 'banners/stage.jpg', 'link' => '/quote', 'is_active' => '1', 'sort_order' => '3',
        ])->assertRedirect('/admin/banners');

        $banner = Banner::query()->sole();
        $this->assertSame(3, $banner->sort_order);
        $this->get('/admin/banners')->assertSee('Rental screens')->assertSee('显示中');

        $this->put("/admin/banners/{$banner->id}", ['title' => 'Rental screens', 'image' => 'banners/stage.jpg', 'link' => 'javascript:alert(1)'])
            ->assertSessionHasErrors('link');
        $this->put("/admin/banners/{$banner->id}", ['title' => '', 'image' => '../.env', 'starts_at' => '2027-01-02', 'ends_at' => '2027-01-01'])
            ->assertSessionHasErrors(['title', 'image', 'ends_at']);

        $this->patch("/admin/banners/{$banner->id}/toggle", ['field' => 'is_active', 'value' => false])->assertOk();
        $this->assertFalse($banner->fresh()->is_active);

        $this->delete("/admin/banners/{$banner->id}")->assertRedirect('/admin/banners');
        $this->assertModelMissing($banner);
    }

    public function test_permissions(): void
    {
        $banner = Banner::factory()->create();

        $this->actingAs(Admin::factory()->withPermissions([AdminPermission::BannersView])->create(), 'admin');
        $this->get('/admin/banners')->assertOk();
        $this->get("/admin/banners/{$banner->id}/edit")->assertOk()->assertSee('只读', false);
        $this->put("/admin/banners/{$banner->id}", ['title' => 'x', 'image' => 'banners/stage.jpg'])->assertForbidden();
        $this->delete("/admin/banners/{$banner->id}")->assertForbidden();

        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');
        $this->get('/admin/banners')->assertForbidden();
    }
}
