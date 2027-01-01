<?php

namespace App\Support\Admin;

use App\Models\Admin;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * 店铺设置「邮件与安全」标签的只读信息：当前邮件配置（不含密码）、定时任务和邮件队列的状态、安全检查清单。
 * 这些值来自 .env，后台只显示、不修改。文字给店主看：说清楚要找技术人员改什么，变量名只放在括号里。
 */
class MailDiagnostics
{
    /**
     * Cache key of the scheduler heartbeat (ISO 8601), written every minute by routes/console.php.
     */
    public const HEARTBEAT_KEY = 'cron:last-run';

    /**
     * The scheduler runs every minute; this long without a heartbeat means it stopped.
     */
    public const HEARTBEAT_STALE_MINUTES = 5;

    /**
     * A queued mail waiting this long is stuck.
     */
    public const STUCK_MINUTES = 10;

    /**
     * 操作成功提示里说客户邮件的那句话，例如 customerMailNote('发货邮件')：能真正发信时「顾客会收到发货邮件。」，
     * 发信服务器没配好（delivers 为 false）时照实说「发信服务器还没配好，发货邮件没有发出。」。
     */
    public function customerMailNote(string $mail): string
    {
        return $this->mailer()['delivers'] ? "顾客会收到{$mail}。" : "发信服务器还没配好，{$mail}没有发出。";
    }

    /**
     * @return array{mailer: string, transport: string, host: string|null, port: string|null, scheme: string|null, username: string|null, password_set: bool, from_address: string|null, from_name: string|null, queued: bool, delivers: bool}
     */
    public function mailer(): array
    {
        $name = (string) config('mail.default');
        $config = (array) config("mail.mailers.{$name}", []);
        $transport = (string) ($config['transport'] ?? $name);
        $queue = (string) config('queue.default');

        return [
            'mailer' => $name,
            'transport' => $transport,
            'host' => isset($config['host']) ? (string) $config['host'] : null,
            'port' => isset($config['port']) ? (string) $config['port'] : null,
            'scheme' => filled($config['scheme'] ?? $config['encryption'] ?? null) ? (string) ($config['scheme'] ?? $config['encryption']) : null,
            'username' => filled($config['username'] ?? null) ? (string) $config['username'] : null,
            'password_set' => filled($config['password'] ?? null),
            'from_address' => config('mail.from.address'),
            'from_name' => config('mail.from.name'),
            // 订单、留言等通知邮件实现了 ShouldQueue，队列不是 sync 时要靠 Cron 发出
            'queued' => $queue !== 'sync',
            // log / array 只写日志或留在内存里，不会真正发到邮箱
            'delivers' => ! in_array($transport, ['log', 'array'], true),
        ];
    }

    /**
     * Whether the server's scheduler and the mail queue work: heartbeat age (written by routes/console.php
     * every minute; null = never ran), jobs waiting longer than STUCK_MINUTES, jobs failed in the last
     * 24 hours (null = not stored in the database). Without a queue (sync) mails go out right away, so
     * the heartbeat does not decide `ok`. `problems` are the plain Chinese lines for the admin banner.
     *
     * @return array{queued: bool, heartbeat_at: CarbonInterface|null, heartbeat_minutes: int|null, stuck_jobs: int|null, failed_jobs: int|null, ok: bool, problems: list<string>}
     */
    public function queueHealth(): array
    {
        $queued = $this->mailer()['queued'];
        $heartbeatAt = $this->heartbeatAt();
        $minutes = $heartbeatAt === null ? null : (int) max(0, floor($heartbeatAt->diffInMinutes(now())));
        $stuck = $this->stuckJobs();
        $failed = $this->failedJobs();

        $problems = [];
        if ($queued) {
            if ($minutes === null) {
                $problems[] = '服务器定时任务还没有运行过，排队的邮件发不出去，请联系技术人员检查服务器定时任务';
            } elseif ($minutes >= self::HEARTBEAT_STALE_MINUTES) {
                $problems[] = '邮件已经 '.self::duration($minutes).'没有发出，请联系技术人员检查服务器定时任务';
            } elseif ($stuck > 0) {
                $problems[] = "有 {$stuck} 封邮件排队超过 ".self::STUCK_MINUTES.' 分钟还没有发出，请联系技术人员检查服务器定时任务';
            }
        }
        if ($failed > 0) {
            $problems[] = "最近 24 小时有 {$failed} 封邮件发送失败，请联系技术人员检查发信设置";
        }

        return [
            'queued' => $queued,
            'heartbeat_at' => $heartbeatAt,
            'heartbeat_minutes' => $minutes,
            'stuck_jobs' => $stuck,
            'failed_jobs' => $failed,
            'ok' => $problems === [],
            'problems' => $problems,
        ];
    }

    /**
     * The three queueHealth() numbers as rows for the 「邮件与安全」 tab, in plain words.
     *
     * @param  array{queued: bool, heartbeat_at: CarbonInterface|null, heartbeat_minutes: int|null, stuck_jobs: int|null, failed_jobs: int|null, ok: bool, problems: list<string>}  $health
     * @return list<array{label: string, ok: bool, value: string, detail: string}>
     */
    public function queueChecks(array $health): array
    {
        $at = $health['heartbeat_at']?->timezone(config('app.timezone'))->format('Y-m-d H:i');
        $heartbeatOk = $health['heartbeat_minutes'] !== null && $health['heartbeat_minutes'] < self::HEARTBEAT_STALE_MINUTES;

        return [
            [
                'label' => '定时任务上次运行',
                'ok' => $heartbeatOk,
                'value' => match (true) {
                    $health['heartbeat_minutes'] === null => '还没有运行过',
                    $health['heartbeat_minutes'] < 1 => "不到 1 分钟前（{$at}）",
                    default => self::duration($health['heartbeat_minutes'])."前（{$at}）",
                },
                'detail' => match (true) {
                    $heartbeatOk => '正常。',
                    $health['queued'] => '定时任务没有在运行：排队的邮件发不出去，超时订单不会自动取消。请联系技术人员检查。',
                    default => '邮件不受影响，但超时订单不会自动取消，也不会发付款提醒。请联系技术人员检查。',
                },
            ],
            [
                'label' => '排队超过 '.self::STUCK_MINUTES.' 分钟的邮件',
                'ok' => ! $health['stuck_jobs'],
                'value' => match (true) {
                    ! $health['queued'] => '邮件不排队，直接发出',
                    $health['stuck_jobs'] === null => '无法查看',
                    default => $health['stuck_jobs'].' 封',
                },
                'detail' => match (true) {
                    ! $health['queued'] => '订单、询盘等通知邮件在操作时马上发出。',
                    (bool) $health['stuck_jobs'] => '这些邮件还没有发给收件人。请联系技术人员检查服务器定时任务。',
                    default => '正常情况下，排队的邮件一两分钟内就会发出。',
                },
            ],
            [
                'label' => '最近 24 小时发送失败的邮件',
                'ok' => ! $health['failed_jobs'],
                'value' => $health['failed_jobs'] === null ? '无法查看' : $health['failed_jobs'].' 封',
                'detail' => $health['failed_jobs']
                    ? '每封邮件最多尝试发送 3 次，仍然失败就不再发送。失败原因记录在服务器上，请联系技术人员检查发信设置。'
                    : '没有发送失败的邮件。',
            ],
        ];
    }

    /**
     * "20 分钟", "3 小时", "2 天".
     */
    public static function duration(int $minutes): string
    {
        return match (true) {
            $minutes < 60 => "{$minutes} 分钟",
            $minutes < 48 * 60 => intdiv($minutes, 60).' 小时',
            default => intdiv($minutes, 24 * 60).' 天',
        };
    }

    private function heartbeatAt(): ?CarbonInterface
    {
        try {
            $value = Cache::get(self::HEARTBEAT_KEY);

            return filled($value) ? Carbon::parse((string) $value) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Jobs ready for longer than STUCK_MINUTES; null when the queue is not the database queue.
     */
    private function stuckJobs(): ?int
    {
        $config = (array) config('queue.connections.'.config('queue.default'), []);

        if (($config['driver'] ?? null) !== 'database') {
            return null;
        }

        try {
            return DB::connection($config['connection'] ?? null)
                ->table($config['table'] ?? 'jobs')
                ->where('available_at', '<=', now()->subMinutes(self::STUCK_MINUTES)->getTimestamp())
                ->count();
        } catch (QueryException) {
            return null;
        }
    }

    /**
     * Jobs that failed in the last 24 hours (older failures stay on the server for the technician).
     */
    private function failedJobs(): ?int
    {
        if (! in_array(config('queue.failed.driver'), ['database', 'database-uuids'], true)) {
            return null;
        }

        try {
            return DB::connection(config('queue.failed.database'))
                ->table((string) config('queue.failed.table', 'failed_jobs'))
                ->where('failed_at', '>=', now()->subDay())
                ->count();
        } catch (QueryException) {
            return null;
        }
    }

    /**
     * @return list<array{label: string, ok: bool, detail: string}>
     */
    public function securityChecks(): array
    {
        $url = (string) config('app.url');
        $adminPath = trim((string) config('shop.admin_path'), '/');
        $withoutTwoFactor = Admin::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('two_factor_secret')->orWhereNull('two_factor_confirmed_at'))
            ->count();

        return [
            [
                'label' => '强制后台两步验证',
                'ok' => (bool) config('shop.admin_require_mfa'),
                'detail' => config('shop.admin_require_mfa') ? '已开启：所有管理员登录后都必须绑定验证器 App。' : '没有开启。正式网站请让技术人员在服务器配置文件里打开（ADMIN_REQUIRE_MFA=true）。',
            ],
            [
                'label' => '启用中的管理员都已开启两步验证',
                'ok' => $withoutTwoFactor === 0,
                'detail' => $withoutTwoFactor === 0 ? '全部已开启。' : "还有 {$withoutTwoFactor} 个启用中的管理员没有开启两步验证。",
            ],
            [
                'label' => '后台地址不是默认的 /admin',
                'ok' => $adminPath !== 'admin',
                'detail' => "现在的后台地址是 /{$adminPath}。".($adminPath === 'admin' ? '建议让技术人员改成不容易猜到的地址（服务器配置文件里的 ADMIN_PATH）。' : ''),
            ],
            [
                'label' => '关闭调试模式',
                'ok' => ! config('app.debug'),
                'detail' => config('app.debug') ? '调试模式开着：网站出错时会把程序代码和配置显示出来。正式网站必须让技术人员关闭（APP_DEBUG=false）。' : '已关闭。',
            ],
            [
                'label' => '网站使用 HTTPS',
                'ok' => str_starts_with($url, 'https://'),
                'detail' => "网站地址：{$url}".(str_starts_with($url, 'https://') ? '' : '。正式网站要用 https:// 开头的地址，请让技术人员修改（服务器配置文件里的 APP_URL）。'),
            ],
            [
                'label' => 'Cookie 只通过 HTTPS 发送',
                'ok' => (bool) config('session.secure'),
                'detail' => config('session.secure') ? '已开启。' : '没有开启。正式网站请让技术人员在服务器配置文件里打开（SESSION_SECURE_COOKIE=true）。',
            ],
        ];
    }

    /**
     * 错误原因，去掉可能出现在消息里的密码。
     */
    public static function safeMessage(Throwable $e): string
    {
        $message = trim($e->getMessage()) ?: $e::class;

        foreach ((array) config('mail.mailers', []) as $config) {
            if (filled($config['password'] ?? null)) {
                $message = str_replace((string) $config['password'], '******', $message);
            }
        }

        return mb_strimwidth($message, 0, 500, '…');
    }
}
