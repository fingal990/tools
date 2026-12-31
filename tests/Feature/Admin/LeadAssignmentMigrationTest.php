<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\ContactMessage;
use App\Models\InquiryNote;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 轮流分配的迁移可以回滚：去掉 admins 的三列，系统分配记录变回普通指派记录；再迁移时新列是默认值。
 */
class LeadAssignmentMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATION = 'database/migrations/2027_01_16_000000_add_lead_assignment_to_admins_table.php';

    public function test_the_migration_rolls_back_and_runs_again(): void
    {
        $admin = Admin::factory()->create(['receives_leads' => true, 'leads_paused' => true, 'last_lead_assigned_at' => now()]);
        $message = ContactMessage::factory()->create(['assigned_admin_id' => $admin->id]);
        $message->notes()->create(['type' => InquiryNote::TYPE_AUTO_ASSIGN, 'meta' => ['from' => null, 'to' => $admin->id, 'name' => $admin->name]]);

        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);

        foreach (['receives_leads', 'leads_paused', 'last_lead_assigned_at'] as $column) {
            $this->assertFalse(Schema::hasColumn('admins', $column), $column);
        }
        $this->assertSame(InquiryNote::TYPE_ASSIGN, DB::table('inquiry_notes')->value('type'));

        Artisan::call('migrate', ['--path' => self::MIGRATION]);

        $row = DB::table('admins')->where('id', $admin->id)->first();
        $this->assertSame([0, 0, null], [(int) $row->receives_leads, (int) $row->leads_paused, $row->last_lead_assigned_at]);
        DB::table('inquiry_notes')->update(['type' => InquiryNote::TYPE_AUTO_ASSIGN]);
        $this->assertSame(InquiryNote::TYPE_AUTO_ASSIGN, DB::table('inquiry_notes')->value('type'));
    }
}
