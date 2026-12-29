<?php

namespace App\Support\Admin;

use App\Models\Admin;
use Throwable;

/**
 * 店铺设置「邮件与安全」标签的只读信息：当前邮件配置（不含密码）和安全检查清单。
 * 这些值来自 .env，后台只显示、不修改。
 */
class MailDiagnostics
{
    /**
     * @return array{mailer: string, transport: string, host: string|null, port: string|null, scheme: string|null, username: string|null, password_set: bool, from_address: string|null, from_name: string|null, queue: string, queued: bool, delivers: bool}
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
            'queue' => $queue,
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
        $withoutTwoFactor = Admin::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('two_factor_secret')->orWhereNull('two_factor_confirmed_at'))
            ->count();

        return [
            [
                'label' => '强制后台两步验证',
                'ok' => (bool) config('shop.admin_require_mfa'),
                'detail' => config('shop.admin_require_mfa') ? 'ADMIN_REQUIRE_MFA=true，所有管理员登录后必须设置验证器 App。' : 'ADMIN_REQUIRE_MFA=false，正式站点请改成 true。',
            ],
            [
                'label' => '启用中的管理员都已开启两步验证',
                'ok' => $withoutTwoFactor === 0,
                'detail' => $withoutTwoFactor === 0 ? '全部已开启。' : "还有 {$withoutTwoFactor} 个启用中的管理员没有开启两步验证。",
            ],
            [
                'label' => '后台路径不是默认值',
                'ok' => trim((string) config('shop.admin_path'), '/') !== 'admin',
                'detail' => '当前后台路径 /'.trim((string) config('shop.admin_path'), '/').'，在 .env 的 ADMIN_PATH 修改成不容易猜到的路径。',
            ],
            [
                'label' => '关闭调试模式',
                'ok' => ! config('app.debug'),
                'detail' => config('app.debug') ? 'APP_DEBUG=true 会在出错时显示代码和配置，正式站点必须改成 false。' : 'APP_DEBUG=false。',
            ],
            [
                'label' => '网站使用 HTTPS',
                'ok' => str_starts_with($url, 'https://'),
                'detail' => 'APP_URL='.$url,
            ],
            [
                'label' => 'Cookie 只通过 HTTPS 发送',
                'ok' => (bool) config('session.secure'),
                'detail' => config('session.secure') ? 'SESSION_SECURE_COOKIE=true。' : '正式站点在 .env 设置 SESSION_SECURE_COOKIE=true。',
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
