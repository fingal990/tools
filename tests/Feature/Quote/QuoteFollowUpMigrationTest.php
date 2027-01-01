<?php

namespace Tests\Feature\Quote;

use App\Models\QuoteNote;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 报价单跟进的迁移：旧的「内部备注」复制成一条跟进记录（旧内部备注），admin_note 列保留不动；
 * 回滚时删掉跟进记录表和新列，旧备注仍在 admin_note 里。
 */
class QuoteFollowUpMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATION = 'database/migrations/2027_01_17_000000_add_follow_up_to_quotes_table.php';

    private function insertQuote(string $status, ?string $note, string $updatedAt): int
    {
        return DB::table('quotes')->insertGetId([
            'token' => Str::random(40),
            'status' => $status,
            'summary' => '{}',
            'items' => '[]',
            'total' => 0,
            'currency' => 'USD',
            'admin_note' => $note,
            'created_at' => '2026-12-01 09:00:00',
            'updated_at' => $updatedAt,
        ]);
    }

    public function test_the_old_note_becomes_one_timeline_row_and_rolls_back(): void
    {
        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);

        $noted = $this->insertQuote('submitted', "Called on Monday.\nSends drawings Friday.", '2026-12-20 10:30:00');
        $contacted = $this->insertQuote('contacted', '   ', '2026-12-21 11:00:00');
        $fresh = $this->insertQuote('generated', null, '2026-12-22 12:00:00');

        Artisan::call('migrate', ['--path' => self::MIGRATION]);

        $note = DB::table('quote_notes')->sole();
        $this->assertSame($noted, (int) $note->quote_id);
        $this->assertNull($note->admin_id);
        $this->assertSame(QuoteNote::TYPE_NOTE, $note->type);
        $this->assertSame("Called on Monday.\nSends drawings Friday.", $note->body);
        $this->assertSame(['legacy' => true], json_decode($note->meta, true));
        $this->assertSame('2026-12-20 10:30:00', $note->created_at);
        $this->assertTrue(QuoteNote::query()->sole()->isLegacy());

        // 有旧备注或已被后台改过状态的报价单，最后跟进时间取它的更新时间
        $activity = DB::table('quotes')->pluck('last_activity_at', 'id');
        $this->assertSame('2026-12-20 10:30:00', $activity[$noted]);
        $this->assertSame('2026-12-21 11:00:00', $activity[$contacted]);
        $this->assertNull($activity[$fresh]);
        $this->assertSame(0, DB::table('quotes')->whereNotNull('assigned_admin_id')->orWhereNotNull('first_responded_at')->count());
        // 旧列保留不动
        $this->assertSame("Called on Monday.\nSends drawings Friday.", DB::table('quotes')->where('id', $noted)->value('admin_note'));

        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);

        $this->assertFalse(Schema::hasTable('quote_notes'));
        foreach (['assigned_admin_id', 'last_activity_at', 'first_responded_at'] as $column) {
            $this->assertFalse(Schema::hasColumn('quotes', $column), $column);
        }
        $this->assertSame("Called on Monday.\nSends drawings Friday.", DB::table('quotes')->where('id', $noted)->value('admin_note'));

        // 再迁移一次：同样只复制一条
        Artisan::call('migrate', ['--path' => self::MIGRATION]);
        $this->assertSame(1, DB::table('quote_notes')->count());
    }
}
