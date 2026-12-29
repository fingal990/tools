<?php

namespace Tests\Feature\Content;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\MediaFile;
use App\Models\Product;
use App\Models\ProjectCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProjectCaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_storefront_list_filter_detail_and_sitemap(): void
    {
        $product = Product::factory()->create(['name' => 'Outdoor P3.91 Cabinet']);
        $stage = ProjectCase::factory()->featured()->create([
            'title' => 'Festival Main Stage', 'application' => 'Stage & Events', 'meta_keywords' => 'festival led screen',
            'content' => '<p>Built in 3 days.</p><script>alert(1)</script>',
        ]);
        $stage->products()->attach($product, ['sort_order' => 0]);
        ProjectCase::factory()->create(['title' => 'Mall Atrium Wall', 'application' => 'Retail & Shopping Mall']);
        ProjectCase::factory()->inactive()->create(['title' => 'Secret Project']);

        $this->get(route('projects.index'))->assertOk()->assertSee('Festival Main Stage')->assertSee('Mall Atrium Wall')->assertDontSee('Secret Project');
        $this->get(route('projects.index', ['application' => 'Stage & Events']))->assertSee('Festival Main Stage')->assertDontSee('Mall Atrium Wall');

        $this->get(route('projects.show', $stage))
            ->assertOk()
            ->assertSee('<h1', false)
            ->assertSee('Built in 3 days.')
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('<meta name="keywords" content="festival led screen">', false)
            ->assertSee('Outdoor P3.91 Cabinet')
            ->assertSee('"@type":"BreadcrumbList"', false);

        $this->get('/projects/secret-project')->assertNotFound();

        $this->get('/')->assertSee('Project cases')->assertSee('Festival Main Stage')->assertDontSee('Mall Atrium Wall');
        $this->get('/')->assertSee(route('projects.index'), false);
        $this->get('/sitemap.xml')->assertSee(route('projects.show', $stage))->assertDontSee('secret-project');
    }

    public function test_admin_creates_a_case_with_gallery_alts_and_products(): void
    {
        Storage::fake(MediaFile::DISK);
        Storage::disk(MediaFile::DISK)->put('projects/a.jpg', 'x');
        Storage::disk(MediaFile::DISK)->put('projects/b.jpg', 'x');
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');
        $product = Product::factory()->create();

        $this->get('/admin/project-cases/create')->assertOk();

        $this->post('/admin/project-cases', [
            'title' => 'Dubai Stadium Ribbon', 'application' => 'Sports & Stadium', 'country' => 'AE', 'year' => '2026',
            'images' => ['projects/a.jpg', 'projects/b.jpg'], 'image_alts' => ['Stadium ribbon screen', ''],
            'product_ids' => [$product->id], 'is_active' => '1', 'is_featured' => '1',
        ])->assertSessionHasNoErrors();

        $case = ProjectCase::query()->sole();
        $this->assertSame('dubai-stadium-ribbon', $case->slug);
        $this->assertSame(['Stadium ribbon screen', null], $case->image_alts);
        $this->assertSame('Stadium ribbon screen', $case->imageAlt(0));
        $this->assertSame('Dubai Stadium Ribbon 2', $case->imageAlt(1));
        $this->assertTrue($case->products->first()->is($product));

        $this->get("/admin/project-cases/{$case->id}/edit")->assertOk()->assertSee('Stadium ribbon screen');
        $this->get('/admin/project-cases')->assertSee('Dubai Stadium Ribbon');

        $this->post('/admin/project-cases', ['title' => '', 'country' => 'ZZ', 'images' => ['../x.jpg']])
            ->assertSessionHasErrors(['title', 'country', 'images.0']);

        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');
        $this->get('/admin/project-cases')->assertForbidden();
    }
}
