{{-- 后台登录、两步验证等未进入后台外壳的页面。 --}}
@props(['title'])

<!DOCTYPE html>
<html lang="zh-CN">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="robots" content="noindex, nofollow">
        <title>{{ $title }} · {{ config('app.name') }} 后台</title>
        @vite(['resources/css/admin.css', 'resources/js/admin/app.js'])
    </head>
    <body class="flex min-h-screen flex-col justify-between bg-gradient-to-br from-slate-950 via-sidebar to-slate-900 font-sans text-slate-100 antialiased selection:bg-sky-500 selection:text-white">
        <header class="mx-auto flex w-full max-w-7xl items-center justify-between px-6 py-6">
            <a href="{{ route('home') }}" class="flex items-center gap-2.5 text-xs font-semibold text-slate-400 transition hover:text-white">
                <x-admin.icon name="arrow-left" class="h-4 w-4" stroke="2" />
                <span>返回店铺前台</span>
            </a>
            {{ $headerActions ?? '' }}
        </header>

        <main class="mx-auto w-full max-w-md px-6 py-8">
            <div class="rounded-3xl border border-white/10 bg-white/5 p-8 shadow-2xl shadow-black/50 backdrop-blur-xl sm:p-10">
                <div class="mb-8 text-center">
                    <div class="mb-4 inline-flex h-14 w-14 items-center justify-center rounded-2xl bg-gradient-to-tr from-sky-500 to-indigo-600 text-2xl font-black text-white shadow-lg shadow-sky-500/30">
                        {{ mb_strtoupper(mb_substr(config('app.name'), 0, 1)) }}
                    </div>
                    <h1 class="text-2xl font-extrabold tracking-tight text-white">{{ config('app.name') }}</h1>
                    <p class="mt-1 text-xs font-medium text-slate-400">{{ $title }}</p>
                </div>

                @foreach ([
                    'success' => 'border-emerald-500/30 bg-emerald-500/15 text-emerald-300',
                    'warning' => 'border-amber-500/30 bg-amber-500/15 text-amber-300',
                    'error' => 'border-rose-500/30 bg-rose-500/15 text-rose-300',
                ] as $type => $tone)
                    @if (session($type))
                        <div class="mb-5 rounded-xl border px-4 py-3 text-xs font-semibold {{ $tone }}">{{ session($type) }}</div>
                    @endif
                @endforeach

                @if ($errors->any())
                    <div class="mb-5 rounded-xl border border-rose-500/30 bg-rose-500/15 px-4 py-3 text-xs font-semibold text-rose-300" role="alert">{{ $errors->first() }}</div>
                @endif

                {{ $slot }}
            </div>
        </main>

        <footer class="w-full py-6 text-center text-xs text-slate-500">
            &copy; {{ date('Y') }} {{ config('app.name') }}
        </footer>
    </body>
</html>
