<?php

namespace Tests\Feature\Admin;

use App\Enums\ReviewStatus;
use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\ProductReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admins_approve_pending_reviews(): void
    {
        $pending = ProductReview::factory()->create(['rating' => 3, 'body' => 'Pending review text']);
        ProductReview::factory()->approved()->create(['body' => 'Already approved text']);
        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');

        // 侧栏角标：待审核数
        $this->get('/admin')->assertSeeInOrder(['商品评价', '1']);

        $this->get('/admin/reviews')
            ->assertOk()
            ->assertSee('Pending review text')
            ->assertDontSee('Already approved text');
        $this->get('/admin/reviews?status=all')->assertSee('Already approved text');

        $this->post("/admin/reviews/{$pending->id}/approve")->assertSessionHas('success', '已通过 1 条评价。');

        $this->assertSame(ReviewStatus::Approved, $pending->fresh()->status);
        $this->assertSame(1, $pending->product->fresh()->rating_count);

        $this->post("/admin/reviews/{$pending->id}/reject");
        $this->assertSame(ReviewStatus::Rejected, $pending->fresh()->status);
        $this->assertSame(0, $pending->product->fresh()->rating_count);
    }

    public function test_reviews_can_be_moderated_in_bulk(): void
    {
        $reviews = ProductReview::factory()->count(3)->create();
        $this->actingAs(Admin::factory()->create(), 'admin');

        $this->post('/admin/reviews/bulk/approve', ['ids' => $reviews->pluck('id')->all()])->assertSessionHas('success', '已通过 3 条评价。');
        $this->assertSame(3, ProductReview::query()->approved()->count());

        $this->post('/admin/reviews/bulk/delete', ['ids' => [$reviews[0]->id]])->assertSessionHas('success');
        $this->assertSame(2, ProductReview::query()->count());

        $this->post('/admin/reviews/bulk/explode', ['ids' => [1]])->assertNotFound();
    }

    public function test_fulfillment_staff_cannot_moderate_reviews(): void
    {
        $review = ProductReview::factory()->create();
        $this->actingAs(Admin::factory()->role(RolePreset::Fulfillment)->create(), 'admin');

        $this->get('/admin/reviews')->assertForbidden();
        $this->post("/admin/reviews/{$review->id}/approve")->assertForbidden();
        $this->post('/admin/reviews/bulk/approve', ['ids' => [$review->id]])->assertForbidden();
    }
}
