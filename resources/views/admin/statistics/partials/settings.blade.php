{{-- 访问统计 → 设置：MaxMind GeoLite2 国家数据库（查看 settings.view，修改 settings.update） --}}
@php
    use App\Support\Stats\StatisticsSettings;

    $state = [
        'ok' => ['success', '正常使用'],
        'stale' => ['warning', '需要更新'],
        'expired' => ['danger', '已停用（超过 45 天没有更新）'],
        'broken' => ['danger', '文件损坏'],
        'missing' => ['gray', '还没有下载'],
    ][$geo['state']];
    $checkedAt = $settings->time(StatisticsSettings::CHECKED_AT);
    $updatedAt = $settings->time(StatisticsSettings::UPDATED_AT);
    $error = $settings->get(StatisticsSettings::ERROR);
    $hasAccount = $settings->hasCredentials();
@endphp
@unless ($canEditSettings)
    <x-admin.readonly-notice />
@endunless

<x-admin.settings-panel title="访客国家/地区识别" description="用 MaxMind 免费的 GeoLite2 国家数据库，根据访客的 IP 判断国家/地区。识别在你自己的服务器上完成，IP 不发给任何第三方，也不保存。没有数据库时统计照常进行，只是国家/地区显示为「未知」。">
    <x-admin.settings-group number="1" title="数据库状态">
        <dl class="grid gap-4 text-xs sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <dt class="mb-1 font-bold text-slate-500">状态</dt>
                <dd><x-admin.badge :color="$state[0]">{{ $state[1] }}</x-admin.badge></dd>
            </div>
            <div>
                <dt class="mb-1 font-bold text-slate-500">数据库版本</dt>
                <dd class="font-mono text-slate-800">{{ $geo['built_at'] ? $geo['built_at']->setTimezone($timezone)->format('Y-m-d') : '—' }}@if ($geo['age_days'] !== null) <span class="font-sans text-slate-400">（{{ $geo['age_days'] }} 天前）</span>@endif</dd>
            </div>
            <div>
                <dt class="mb-1 font-bold text-slate-500">上次下载</dt>
                <dd class="text-slate-800">{{ $updatedAt ? $updatedAt->setTimezone($timezone)->format('Y-m-d H:i') : '—' }}</dd>
            </div>
            <div>
                <dt class="mb-1 font-bold text-slate-500">上次检查更新</dt>
                <dd class="text-slate-800">{{ $checkedAt ? $checkedAt->setTimezone($timezone)->format('Y-m-d H:i') : '—' }}</dd>
            </div>
        </dl>
        @if ($error)
            <p class="mt-4 rounded-xl bg-rose-50 px-4 py-3 text-xs text-rose-700 ring-1 ring-rose-100"><b>上次更新失败：</b>{{ $error }}</p>
        @endif
        @if ($geo['state'] === 'broken' && $geo['error'])
            <p class="mt-4 rounded-xl bg-rose-50 px-4 py-3 text-xs text-rose-700 ring-1 ring-rose-100">{{ $geo['error'] }}</p>
        @endif
        <p class="mt-4 text-[11px] leading-relaxed text-slate-500">
            保存账号后，系统每天 03:30 检查一次 MaxMind 有没有新版本（只发送检查请求，不占下载次数），有新版本才下载，约 4 MB。
            按 GeoLite2 许可，数据库要在新版本发布后 30 天内更新：超过 35 天没有更新会提醒，超过 45 天停止使用。自动更新需要技术人员在服务器上设置好定时任务（Cron）。
        </p>
        @if ($canEditSettings && $hasAccount)
            <x-slot:actions>
                <form method="POST" action="{{ route('admin.statistics.geoip.update') }}">
                    @csrf
                    <button type="submit" class="adm-btn adm-btn-secondary adm-btn-sm"><x-admin.icon name="download" class="h-3.5 w-3.5" /> 立即检查并下载</button>
                </form>
            </x-slot:actions>
        @endif
    </x-admin.settings-group>

    <x-admin.settings-group number="2" title="MaxMind 账号" description="在 maxmind.com 免费注册 GeoLite2 账号，然后在「Manage License Keys」里生成许可证密钥。密钥加密保存，保存后只显示开头和结尾。">
        <form method="POST" action="{{ route('admin.statistics.settings.update') }}" class="space-y-5">
            @csrf
            @method('PUT')
            <fieldset @disabled(! $canEditSettings) class="grid gap-5 sm:grid-cols-2">
                <x-admin.input name="maxmind_account_id" label="账号 ID（Account ID）" :value="$settings->accountId()" inputmode="numeric" maxlength="12" autocomplete="off" required hint="MaxMind 账户页面上的一串数字。" />
                <x-admin.input name="maxmind_license_key" label="许可证密钥（License Key）" type="password" autocomplete="new-password" maxlength="100"
                               :placeholder="$settings->maskedLicenseKey() ?? ''" :required="$settings->licenseKey() === null"
                               :hint="$settings->licenseKeyUnreadable() ? '已保存的密钥读不出来了（服务器的加密密钥被更换过），请重新填写。' : ($settings->licenseKey() ? '留空表示不修改。' : '只在生成时显示一次，请完整复制。')" />
            </fieldset>
            @if ($canEditSettings)
                <div class="flex flex-wrap items-center gap-3">
                    <button type="submit" class="adm-btn adm-btn-primary">保存并下载数据库</button>
                    <a href="https://www.maxmind.com/en/geolite2/signup" target="_blank" rel="noopener" class="text-xs font-bold text-sky-600 hover:underline">注册 GeoLite2 账号 ↗</a>
                    <a href="https://www.maxmind.com/en/accounts/current/license-key" target="_blank" rel="noopener" class="text-xs font-bold text-sky-600 hover:underline">管理许可证密钥 ↗</a>
                </div>
            @endif
        </form>
        @if ($canEditSettings && ($settings->accountId() || $settings->get(StatisticsSettings::LICENSE_KEY)))
            <form method="POST" action="{{ route('admin.statistics.settings.update') }}" class="mt-4 border-t border-slate-200 pt-4"
                  x-data x-confirm="{ title: '删除 MaxMind 账号', message: '删除后不再自动更新国家数据库，45 天后停止识别国家/地区。已有的统计不受影响。', danger: true }">
                @csrf
                @method('PUT')
                <input type="hidden" name="clear" value="1">
                <button type="submit" class="text-xs font-bold text-rose-600 hover:underline">删除 MaxMind 账号</button>
            </form>
        @endif
        <p class="mt-4 text-[11px] leading-relaxed text-slate-500">下载失败时请技术人员检查：服务器防火墙要允许访问 download.maxmind.com 和 mm-prod-geoip-databases.a2649acb697e2c09b632799562c076f2.r2.cloudflarestorage.com（HTTPS 443）。</p>
    </x-admin.settings-group>

    <x-admin.settings-group number="3" title="数据保存与隐私">
        <ul class="list-disc space-y-1.5 pl-5 text-xs leading-relaxed text-slate-600">
            <li>不保存 IP 地址，不设置 Cookie：访客用每天更换的匿名编号区分（由 IP、浏览器和网站自己的加密密钥算出来，无法还原）。</li>
            <li>每次浏览和操作的明细保留 {{ \App\Support\Stats\Stats::KEEP_DAYS }} 天，之后删除；每天的汇总数字一直保留。</li>
            <li>不计入：搜索引擎爬虫和其他程序、浏览器预加载、已登录后台的管理员。</li>
            <li>日期按 {{ $timezone === 'Asia/Shanghai' ? '北京时间' : $timezone }} 划分（技术人员可以在服务器配置文件里修改：SHOP_STATS_TIMEZONE）。</li>
            <li>建议在隐私政策页面写明：网站使用不含 Cookie 的匿名访问统计，只记录浏览的页面、来源网站、国家、设备类型和浏览器，不保存 IP 地址。</li>
        </ul>
    </x-admin.settings-group>
</x-admin.settings-panel>

<p class="text-[11px] text-slate-400">This product includes GeoLite Data created by MaxMind, available from <a href="https://www.maxmind.com" target="_blank" rel="noopener" class="underline">https://www.maxmind.com</a>.</p>
