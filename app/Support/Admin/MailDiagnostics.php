<?php

namespace App\Support\Admin;

use App\Models\Admin;
use Throwable;

/**
 * 店铺设置「邮件与安全」标签的只读信息：当前邮件配置（不含密码）和安全检查清单。
 * 这些值来自 .env，后台只显示、不修改。文字给店主看：说清楚要找技术人员改什么，变量名只放在括号里。
 */
class MailDiagnostics
{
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
