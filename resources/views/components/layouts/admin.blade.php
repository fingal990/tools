{{--
    后台页面外壳：深色可折叠侧栏（[ 键切换，状态存 localStorage）、顶栏（页面标题、用户菜单）、
    右上角 Toast、确认弹窗。用法：<x-layouts.admin title="订单管理"> ... </x-layouts.admin>
--}}
@props(['title' => null])

@php
    /** @var \App\Models\Admin $currentAdmin */
    $currentAdmin = auth('admin')->user();
    $navGroups = app(\App\Support\Admin\Navigation::class)->groups($currentAdmin);
    $breadcrumb = \App\Support\Admin\Navigation::breadcrumb($navGroups, $title);
    $initials = mb_strtoupper(mb_substr(trim((string) $currentAdmin->name) ?: 'A', 0, 1));
    $canCreateProduct = Route::has('admin.products.create') && $currentAdmin->can('create', \App\Models\Product::class);
    $paletteItems = [
        ...($canCreateProduct ? [['label' => '添加新商品', 'group' => '快捷操作', 'url' => route('admin.products.create')]] : []),
        ...collect($navGroups)->flatMap(fn ($group) => collect($group['items'])->map(fn ($item) => ['label' => $item['label'], 'group' => $group['title'], 'url' => $item['url']]))->all(),
        ['label' => '个人资料与安全', 'group' => '账号', 'url' => route('admin.profile.edit')],
        ['label' => '访问店铺前台', 'group' => '快捷操作', 'url' => route('home')],
    ];
    // 定时任务停了、邮件积压或发送失败时，能看店铺设置的管理员在每页顶部看到黄色提示
    $queueHealth = $currentAdmin->hasPermission(\App\Enums\AdminPermission::SettingsView) ? app(\App\Support\Admin\MailDiagnostics::class)->queueHealth() : null;
    $flash = collect(['success', 'error', 'warning', 'info'])
        ->filter(fn ($type) => session()->has($type))
        ->map(fn ($type) => [$type, (string) session($type)])
        ->values();
@endphp

<!DOCTYPE html>
<html lang="zh-CN">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="robots" content="noindex, nofollow">
        <script>try { if (localStorage.getItem('adm_sidebar_collapsed') === '1') document.documentElement.classList.add('adm-collapsed'); } catch (e) {}</script>
        <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }} 后台</title>
        <script>window.__admFlash = @json($flash);</script>
        @vite(['resources/css/admin.css', 'resources/js/admin/app.js'])
        {{ $head ?? '' }}
    </head>
    <body class="flex h-screen overflow-hidden bg-slate-100/80 font-sans text-slate-800 antialiased" x-data="adminShell">

        {{-- 手机端侧栏遮罩 --}}
        <div x-show="sidebarOpen" x-cloak x-transition.opacity @click="sidebarOpen = false" class="fixed inset-0 z-[65] bg-slate-950/50 backdrop-blur-sm lg:hidden"></div>

        {{-- 左侧导航 --}}
        <aside id="adm-aside"
               class="adm-aside fixed inset-y-0 left-0 z-[70] flex shrink-0 flex-col bg-gradient-to-b from-sidebar to-sidebar-deep text-slate-300 lg:relative lg:z-[80] lg:translate-x-0"
               :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'">
            <div class="flex h-[68px] items-center justify-between gap-2 border-b border-white/5 px-5 lg:collapsed:justify-center lg:collapsed:px-0">
                <a href="{{ route('admin.dashboard') }}" class="flex min-w-0 items-center gap-2.5">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-sky-400 to-indigo-500 text-sm font-extrabold text-white shadow-lg shadow-sky-500/20">
                        {{ mb_strtoupper(mb_substr(config('app.name'), 0, 1)) }}
                    </span>
                    <span class="truncate text-sm font-extrabold tracking-tight text-white lg:collapsed:hidden">{{ config('app.name') }}</span>
                </a>
                <span class="shrink-0 rounded-md bg-sky-500/15 px-2 py-0.5 text-[10px] font-bold text-sky-300 ring-1 ring-sky-400/20 lg:collapsed:hidden">后台</span>
            </div>

            @if ($canCreateProduct)
                <div class="px-4 pt-4 lg:collapsed:px-3">
                    <a href="{{ route('admin.products.create') }}" title="添加新商品"
                       class="flex w-full items-center justify-between rounded-xl bg-gradient-to-r from-sky-500 to-sky-600 px-3.5 py-2.5 text-[13px] font-bold text-white shadow-lg shadow-sky-900/30 transition hover:from-sky-400 hover:to-sky-500 lg:collapsed:justify-center lg:collapsed:px-0">
                        <span class="flex items-center gap-2">
                            <x-admin.icon name="plus" class="h-4 w-4" stroke="2.2" />
                            <span class="lg:collapsed:hidden">添加新商品</span>
                        </span>
                    </a>
                </div>
            @endif

            <nav class="flex-1 space-y-5 overflow-y-auto px-4 py-4 text-[13px] lg:collapsed:px-3">
                @foreach ($navGroups as $group)
                    <div @if ($group['collapsible']) x-data="adminNavGroup(@js($group['key']), @js($group['open']))" @endif>
                        @if ($group['collapsible'])
                            {{-- 可折叠分组（高级设置）：默认收起，打开其中一页时展开；侧栏收成图标时全部显示 --}}
                            <button type="button" @click="toggle()" aria-controls="adm-nav-{{ $group['key'] }}"
                                    aria-expanded="{{ $group['open'] ? 'true' : 'false' }}" :aria-expanded="open.toString()"
                                    class="mb-1.5 flex w-full items-center justify-between rounded-md px-3 text-[10px] font-bold tracking-[.12em] text-slate-500 uppercase transition hover:text-slate-300 lg:collapsed:hidden">
                                {{ $group['title'] }}
                                <span class="inline-flex transition-transform duration-200" :class="open && 'rotate-180'"><x-admin.icon name="down" class="h-3 w-3" stroke="2" /></span>
                            </button>
                        @else
                            <div class="mb-1.5 px-3 text-[10px] font-bold uppercase tracking-[.12em] text-slate-500 lg:collapsed:hidden">{{ $group['title'] }}</div>
                        @endif
                        <div id="adm-nav-{{ $group['key'] }}" @class(['space-y-0.5', 'adm-nav-collapse' => $group['collapsible']])
                             @if ($group['collapsible']) x-show="open" x-collapse @unless ($group['open']) style="display: none" @endunless @endif>
                            @foreach ($group['items'] as $item)
                                <a href="{{ $item['url'] }}" title="{{ $item['label'] }}" @if ($item['active']) aria-current="page" @endif
                                   class="adm-nav-link {{ $item['active'] ? 'is-active bg-white/10 text-white' : 'text-slate-400 hover:bg-white/5 hover:text-slate-100' }} flex items-center justify-between gap-3 rounded-lg px-3 py-2 font-semibold transition lg:collapsed:justify-center lg:collapsed:px-0">
                                    <span class="flex min-w-0 items-center gap-3">
                                        <span class="{{ $item['active'] ? 'text-sky-300' : 'text-slate-500' }}"><x-admin.icon :name="$item['icon']" class="h-[18px] w-[18px]" /></span>
                                        <span class="truncate lg:collapsed:hidden">{{ $item['label'] }}</span>
                                    </span>
                                    @if ($item['badge'] > 0)
                                        <span class="flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-rose-500 px-1 text-[10px] font-bold text-white lg:collapsed:absolute lg:collapsed:top-0.5 lg:collapsed:right-2 lg:collapsed:h-3.5 lg:collapsed:min-w-3.5 lg:collapsed:text-[8px]">{{ $item['badge'] > 99 ? '99+' : $item['badge'] }}</span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach

                <div class="border-t border-white/5 pt-3">
                    <a href="{{ route('home') }}" target="_blank" rel="noopener" title="访问店铺前台"
                       class="adm-nav-link flex items-center gap-2.5 rounded-lg px-3 py-2 font-semibold text-sky-300 transition hover:bg-white/5 hover:text-sky-200 lg:collapsed:justify-center lg:collapsed:px-0">
                        <x-admin.icon name="globe" class="h-[18px] w-[18px]" />
                        <span class="lg:collapsed:hidden">访问店铺前台</span>
                        <span class="ml-auto text-xs opacity-60 lg:collapsed:hidden">↗</span>
                    </a>
                </div>
            </nav>

            <div class="flex items-center justify-between gap-2 border-t border-white/5 p-3 lg:collapsed:justify-center">
                <a href="{{ Route::has('admin.profile.edit') ? route('admin.profile.edit') : '#' }}" title="个人资料" class="group flex min-w-0 flex-1 items-center gap-2.5 transition hover:opacity-90 lg:collapsed:flex-none">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-sky-400 to-indigo-500 text-xs font-extrabold text-white shadow-sm">{{ $initials }}</span>
                    <span class="min-w-0 text-left lg:collapsed:hidden">
                        <span class="block truncate text-[12px] font-bold text-slate-200 transition group-hover:text-sky-300">{{ $currentAdmin->name }}</span>
                        <span class="block truncate text-[10px] text-slate-400">{{ $currentAdmin->role->name }}</span>
                    </span>
                </a>
                <form method="POST" action="{{ route('admin.logout') }}" class="shrink-0 lg:collapsed:hidden">
                    @csrf
                    <button type="submit" title="退出登录" class="rounded-lg p-1.5 text-slate-400 transition hover:bg-white/5 hover:text-rose-400">
                        <x-admin.icon name="logout" class="h-4 w-4" />
                    </button>
                </form>
            </div>
        </aside>

        {{-- 右侧主体 --}}
        <div class="flex min-w-0 flex-1 flex-col overflow-hidden">
            <header class="z-20 flex h-[68px] shrink-0 items-center justify-between gap-4 border-b border-slate-200/80 bg-white/90 px-4 backdrop-blur sm:px-8">
                <div class="flex min-w-0 items-center gap-3">
                    <button type="button" @click="toggleSidebar()" class="hidden h-9 w-9 items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:bg-slate-50 hover:text-slate-900 lg:flex" title="折叠 / 展开侧栏（[）" aria-label="折叠侧栏">
                        <x-admin.icon name="sidebar" class="h-[18px] w-[18px]" />
                    </button>
                    <button type="button" @click="sidebarOpen = true" class="flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 lg:hidden" aria-label="打开菜单">
                        <x-admin.icon name="menu" class="h-[18px] w-[18px]" />
                    </button>
                    {{-- 当前位置：分组 › 菜单项 › 当前页（页面标题由页面自己的 x-admin.page-header 显示一次） --}}
                    <nav aria-label="当前位置" class="min-w-0">
                        <ol class="flex min-w-0 items-center gap-1.5 text-[13px]">
                            @foreach ($breadcrumb as $crumb)
                                @if (! $loop->first)
                                    <li aria-hidden="true" class="hidden shrink-0 text-slate-300 sm:block"><x-admin.icon name="right" class="h-3.5 w-3.5" stroke="2" /></li>
                                @endif
                                <li @class(['min-w-0 truncate', 'hidden sm:block' => ! $loop->last])>
                                    @if ($loop->last)
                                        <span aria-current="page" class="font-extrabold text-slate-900">{{ $crumb['label'] }}</span>
                                    @elseif ($crumb['url'])
                                        <a href="{{ $crumb['url'] }}" class="font-semibold text-slate-500 transition hover:text-sky-700">{{ $crumb['label'] }}</a>
                                    @else
                                        <span class="font-semibold text-slate-400">{{ $crumb['label'] }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    </nav>
                </div>

                <div class="flex items-center gap-2 sm:gap-3">
                    {{ $topbar ?? '' }}

                    <x-admin.command-palette :items="$paletteItems" />

                    <button type="button" x-show="fullscreenSupported" x-cloak @click="toggleFullscreen()"
                            class="hidden h-9 w-9 items-center justify-center rounded-xl border border-slate-200 text-slate-500 transition hover:bg-slate-50 hover:text-slate-900 sm:flex"
                            :title="fullscreen ? '退出全屏' : '全屏'" aria-label="全屏">
                        <span x-show="!fullscreen"><x-admin.icon name="expand" class="h-4 w-4" /></span>
                        <span x-show="fullscreen" x-cloak><x-admin.icon name="compress" class="h-4 w-4" /></span>
                    </button>

                    {{-- 账号菜单 --}}
                    <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                        <button type="button" @click="open = !open" class="flex items-center gap-2 rounded-xl border border-slate-200 bg-white py-1 pr-2.5 pl-1.5 text-slate-700 transition hover:bg-slate-50" aria-haspopup="menu" :aria-expanded="open">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-gradient-to-tr from-sky-500 to-indigo-600 text-xs font-extrabold text-white">{{ $initials }}</span>
                            <span class="hidden max-w-[120px] truncate text-xs font-bold md:inline">{{ $currentAdmin->name }}</span>
                            <x-admin.icon name="down" class="h-3.5 w-3.5 text-slate-400" stroke="2" />
                        </button>

                        <div x-show="open" x-cloak x-transition.origin.top.right role="menu" class="absolute right-0 z-50 mt-2 w-64 rounded-2xl border border-slate-200 bg-white p-2 shadow-2xl">
                            <div class="mb-1.5 rounded-xl border border-slate-100 bg-slate-50 px-3 py-2.5">
                                <div class="truncate text-xs font-black text-slate-900">{{ $currentAdmin->name }}</div>
                                <div class="truncate text-[10px] text-slate-400">{{ $currentAdmin->email }} · {{ $currentAdmin->role->name }}</div>
                            </div>
                            @if (Route::has('admin.profile.edit'))
                                <a href="{{ route('admin.profile.edit') }}" role="menuitem" class="flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50">
                                    <x-admin.icon name="user" class="h-4 w-4 text-slate-400" /> 个人资料与安全
                                </a>
                            @endif
                            <a href="{{ route('home') }}" target="_blank" rel="noopener" role="menuitem" class="flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50">
                                <x-admin.icon name="external" class="h-4 w-4 text-slate-400" /> 访问店铺前台
                            </a>
                            <div class="my-1 border-t border-slate-100"></div>
                            <form method="POST" action="{{ route('admin.logout') }}">
                                @csrf
                                <button type="submit" role="menuitem" class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-left text-xs font-semibold text-rose-600 transition hover:bg-rose-50">
                                    <x-admin.icon name="logout" class="h-4 w-4 text-rose-500" /> 退出登录
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </header>

            <main class="adm-main flex flex-1 flex-col overflow-y-auto p-4 sm:p-8">
                @if ($queueHealth && ! $queueHealth['ok'])
                    <div role="alert" data-queue-health class="mb-4 flex w-full shrink-0 flex-wrap items-start gap-x-3 gap-y-2 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-[13px] text-amber-900 sm:mb-6">
                        <x-admin.icon name="warn" class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
                        <div class="min-w-0 flex-1 space-y-0.5 font-semibold">
                            @foreach ($queueHealth['problems'] as $problem)
                                <p>{{ $problem }}</p>
                            @endforeach
                        </div>
                        <a href="{{ route('admin.settings.edit', ['tab' => 'mail']) }}#queue-health" class="shrink-0 font-bold text-amber-800 underline-offset-2 hover:underline">查看详情 →</a>
                    </div>
                @endif
                {{ $slot }}
            </main>
        </div>

        <x-admin.confirm-dialog />

        {{ $overlays ?? '' }}

        <div id="adm-toasts" class="pointer-events-none fixed top-5 right-5 z-[100] flex flex-col gap-2" aria-live="polite"></div>
    </body>
</html>
