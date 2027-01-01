<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 回复客户的迁移：reply_templates 表带 3 条内置英文模板，contact_messages 加首次回复时间；都能回滚。
 */
class ReplyTemplatesMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const TEMPLATES = 'database/migrations/2027_01_18_000000_create_reply_templates_table.php';

    private const FIRST_RESPONSE = 'database/migrations/2027_01_18_000001_add_first_responded_at_to_contact_messages_table.php';

    public function test_the_templates_are_seeded_and_both_migrations_roll_back(): void
    {
        $this->assertSame(['感谢询盘', '发送报价', '跟进催问'], DB::table('reply_templates')->orderBy('sort')->pluck('name')->all());
        $this->assertSame(3, DB::table('reply_templates')->where('is_active', true)->count());
        $this->assertTrue(Schema::hasColumn('contact_messages', 'first_responded_at'));

        Artisan::call('migrate:rollback', ['--path' => self::FIRST_RESPONSE]);
        $this->assertFalse(Schema::hasColumn('contact_messages', 'first_responded_at'));
        Artisan::call('migrate:rollback', ['--path' => self::TEMPLATES]);
        $this->assertFalse(Schema::hasTable('reply_templates'));

        Artisan::call('migrate', ['--path' => self::TEMPLATES]);
        Artisan::call('migrate', ['--path' => self::FIRST_RESPONSE]);
        $this->assertSame(3, DB::table('reply_templates')->count());
        $this->assertTrue(Schema::hasColumn('contact_messages', 'first_responded_at'));
    }
}
