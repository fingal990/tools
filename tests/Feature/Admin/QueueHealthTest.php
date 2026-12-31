<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Support\Admin\MailDiagnostics;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Cron heartbeat and mail queue health: MailDiagnostics::queueHealth(), the 「邮件与安全」 tab
 * and the yellow banner on every admin page for admins who may open the settings.
 */
class QueueHealthTest extends TestCase
{
    use RefreshDatabase;

    private const BANNER = 'data-queue-health';

    protected function setUp(): void
    {
        parent::setUp();

        // Like the live site: notification mails wait in the jobs table until the scheduler sends them.
        config(['queue.default' => 'database']);
    }

    private function heartbeat(int $minutesAgo): void
    {
        Cache::forever(MailDiagnostics::HEARTBEAT_KEY, now()->subMinutes($minutesAgo)->toIso8601String());
    }

    private function waitingJob(int $minutesAgo): void
    {
        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => '{}',
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => now()->subMinutes($minutesAgo)->getTimestamp(),
            'created_at' => now()->subMinutes($minutesAgo)->getTimestamp(),
        ]);
    }

    private function failedJob(int $hoursAgo): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'Symfony\Component\Mailer\Exception\TransportException: 550 Mailbox unavailable',
            'failed_at' => now()->subHours($hoursAgo),
        ]);
    }

    private function owner(): Admin
    {
        $admin = Admin::factory()->create();
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    public function test_the_scheduler_writes_a_heartbeat_every_minute(): void
    {
        $this->app->make(ConsoleKernel::class)->bootstrap();
        $event = collect($this->app->make(Schedule::class)->events())->first(fn ($event) => $event->description === 'cron-heartbeat');

        $this->assertNotNull($event, 'routes/console.php has no cron-heartbeat event.');
        $this->assertSame('* * * * *', $event->expression);

        $event->run($this->app);

        $this->assertSame('cron:last-run', MailDiagnostics::HEARTBEAT_KEY);
        $this->assertEqualsWithDelta(now()->getTimestamp(), Carbon::parse(Cache::get('cron:last-run'))->getTimestamp(), 2);
    }

    public function test_queue_health_reports_heartbeat_age_stuck_and_failed_jobs(): void
    {
        $health = app(MailDiagnostics::class)->queueHealth();
        $this->assertTrue($health['queued']);
        $this->assertNull($health['heartbeat_minutes'], 'Never ran.');
        $this->assertSame(0, $health['stuck_jobs']);
        $this->assertSame(0, $health['failed_jobs']);
        $this->assertFalse($health['ok']);

        $this->heartbeat(1);
        $this->waitingJob(3);
        $this->failedJob(30);
        $health = app(MailDiagnostics::class)->queueHealth();
        $this->assertSame(1, $health['heartbeat_minutes']);
        $this->assertSame(0, $health['stuck_jobs'], 'Waiting 3 minutes is normal.');
        $this->assertSame(0, $health['failed_jobs'], 'Only the last 24 hours count.');
        $this->assertTrue($health['ok']);
        $this->assertSame([], $health['problems']);

        $this->waitingJob(11);
        $this->failedJob(2);
        $health = app(MailDiagnostics::class)->queueHealth();
        $this->assertSame(1, $health['stuck_jobs']);
        $this->assertSame(1, $health['failed_jobs']);
        $this->assertFalse($health['ok']);

        $this->heartbeat(20);
        $this->assertSame(20, app(MailDiagnostics::class)->queueHealth()['heartbeat_minutes']);
    }

    public function test_without_a_queue_mail_is_sent_directly_and_needs_no_heartbeat(): void
    {
        config(['queue.default' => 'sync']);

        $health = app(MailDiagnostics::class)->queueHealth();
        $this->assertFalse($health['queued']);
        $this->assertNull($health['heartbeat_minutes']);
        $this->assertNull($health['stuck_jobs']);
        $this->assertTrue($health['ok']);

        $this->owner();
        $this->get('/admin')->assertOk()->assertDontSee(self::BANNER, false);
        $this->get('/admin/store-settings?tab=mail')
            ->assertOk()
            ->assertSee('还没有运行过')
            ->assertSee('邮件不排队，直接发出');
    }

    public function test_a_stale_heartbeat_shows_a_banner_on_every_admin_page(): void
    {
        $this->heartbeat(20);
        $this->owner();

        foreach (['/admin', '/admin/orders', '/admin/products', '/admin/store-settings'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee(self::BANNER, false)
                ->assertSee('邮件已经 20 分钟没有发出，请联系技术人员检查服务器定时任务')
                ->assertSee(route('admin.settings.edit', ['tab' => 'mail']), false);
        }
    }

    public function test_long_outages_are_shown_in_hours_and_days(): void
    {
        $this->owner();

        $this->heartbeat(150);
        $this->get('/admin')->assertSee('邮件已经 2 小时没有发出');

        $this->heartbeat(3 * 24 * 60 + 5);
        $this->get('/admin')->assertSee('邮件已经 3 天没有发出');
    }

    public function test_the_banner_explains_a_scheduler_that_never_ran_a_backlog_and_failures(): void
    {
        $this->owner();

        $this->get('/admin')->assertSee(self::BANNER, false)->assertSee('服务器定时任务还没有运行过，排队的邮件发不出去，请联系技术人员检查服务器定时任务');

        $this->heartbeat(1);
        $this->waitingJob(15);
        $this->get('/admin')
            ->assertSee(self::BANNER, false)
            ->assertSee('有 1 封邮件排队超过 10 分钟还没有发出，请联系技术人员检查服务器定时任务')
            ->assertDontSee('没有运行过');

        DB::table('jobs')->delete();
        $this->failedJob(1);
        $this->failedJob(3);
        $this->get('/admin')
            ->assertSee(self::BANNER, false)
            ->assertSee('最近 24 小时有 2 封邮件发送失败，请联系技术人员检查发信设置')
            ->assertDontSee('排队超过');
    }

    public function test_no_banner_while_everything_runs(): void
    {
        $this->heartbeat(1);
        $this->waitingJob(2);
        $this->owner();

        $this->get('/admin')->assertOk()->assertDontSee(self::BANNER, false);
        $this->get('/admin/orders')->assertOk()->assertDontSee(self::BANNER, false);
    }

    public function test_admins_without_settings_access_do_not_see_the_banner(): void
    {
        $this->heartbeat(20);
        $this->failedJob(1);
        $this->actingAs(Admin::factory()->withPermissions(['orders.view'])->create(), 'admin');

        $this->get('/admin')
            ->assertOk()
            ->assertDontSee(self::BANNER, false)
            ->assertDontSee('邮件已经')
            ->assertDontSee('店铺设置');
        $this->get('/admin/orders')->assertOk()->assertDontSee(self::BANNER, false);
    }

    public function test_the_mail_tab_shows_the_three_checks_in_plain_words(): void
    {
        $this->heartbeat(20);
        $this->waitingJob(15);
        $this->failedJob(1);
        $this->owner();

        $this->get('/admin/store-settings?tab=mail')
            ->assertOk()
            ->assertSee('定时任务和邮件队列')
            ->assertSeeInOrder([
                '定时任务上次运行', '20 分钟前',
                '排队超过 10 分钟的邮件', '1 封',
                '最近 24 小时发送失败的邮件', '1 封',
            ])
            ->assertDontSee('schedule:run')
            ->assertDontSee('php artisan')
            ->assertDontSee('crontab');

        $this->heartbeat(0);
        DB::table('jobs')->delete();
        DB::table('failed_jobs')->delete();
        $this->get('/admin/store-settings?tab=mail')
            ->assertOk()
            ->assertSeeInOrder(['定时任务上次运行', '不到 1 分钟前', '排队超过 10 分钟的邮件', '0 封', '最近 24 小时发送失败的邮件', '0 封'])
            ->assertDontSee(self::BANNER, false);
    }
}
