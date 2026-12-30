<?php

namespace Tests\Feature\Pages;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 升级到「询盘管理」：未处理 → 新询盘，已处理 → 跟进中（最后跟进时间 = 处理时间）；回滚时恢复「已处理」。
 */
class InquiryStatusMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATIONS = [
        'database/migrations/2027_01_14_000001_add_requirements_and_attachments_to_inquiries.php',
        'database/migrations/2027_01_14_000000_add_follow_up_to_contact_messages_table.php',
    ];

    public function test_handled_messages_become_following_and_back(): void
    {
        foreach (self::MIGRATIONS as $path) {
            Artisan::call('migrate:rollback', ['--path' => $path]);
        }
        $this->assertTrue(Schema::hasColumn('contact_messages', 'handled_at'));
        $this->assertFalse(Schema::hasColumn('contact_messages', 'status'));

        $row = fn (string $name, ?string $handled) => DB::table('contact_messages')->insertGetId([
            'source' => 'contact', 'name' => $name, 'email' => strtolower($name).'@example.com', 'message' => 'Hello there, a question.',
            'handled_at' => $handled, 'created_at' => '2027-01-01 10:00:00', 'updated_at' => '2027-01-01 10:00:00',
        ]);
        $open = $row('Open', null);
        $done = $row('Done', '2027-01-02 09:30:00');

        foreach (array_reverse(self::MIGRATIONS) as $path) {
            Artisan::call('migrate', ['--path' => $path]);
        }

        $this->assertFalse(Schema::hasColumn('contact_messages', 'handled_at'));
        $this->assertSame(['new', null], [DB::table('contact_messages')->where('id', $open)->value('status'), DB::table('contact_messages')->where('id', $open)->value('last_activity_at')]);
        $this->assertSame('following', DB::table('contact_messages')->where('id', $done)->value('status'));
        $this->assertSame('2027-01-02 09:30:00', (string) DB::table('contact_messages')->where('id', $done)->value('last_activity_at'));
        $this->assertTrue(Schema::hasTable('inquiry_notes'));
        $this->assertTrue(Schema::hasTable('inquiry_attachments'));

        foreach (self::MIGRATIONS as $path) {
            Artisan::call('migrate:rollback', ['--path' => $path]);
        }

        $this->assertNull(DB::table('contact_messages')->where('id', $open)->value('handled_at'));
        $this->assertSame('2027-01-02 09:30:00', (string) DB::table('contact_messages')->where('id', $done)->value('handled_at'));
        $this->assertFalse(Schema::hasColumn('contact_messages', 'status'));
        $this->assertFalse(Schema::hasTable('inquiry_notes'));
    }
}
