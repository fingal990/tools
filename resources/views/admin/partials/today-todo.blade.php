{{--
    仪表盘「今日待办」（App\Support\Admin\TodayTodo::for()）。「我的」和「全部」两份列表都由服务器渲染好，
    有两份时用 todo-all: 变体切换显示（<html> 带 adm-todo-all 时显示「全部」，见 components/today-todo.js）。
--}}
@php
    // 两份列表时，「我的」的元素在显示「全部」时藏起来，「全部」的元素反过来（类名写全，Tailwind 才能扫描到）
    $shown = fn (string $scope, string $display = 'block'): string => match (true) {
        ! $todo['switch'] => '',
        $scope === 'mine' => 'todo-all:hidden',
        $display === 'inline' => 'hidden todo-all:inline',
        $display === 'inline-flex' => 'hidden todo-all:inline-flex',
        default => 'hidden todo-all:block',
    };
    $columnCount = count($todo['columns']);
    $grid = match ($columnCount) {
        1 => '',
        2 => 'md:grid-cols-2',
        3 => 'md:grid-cols-2 xl:grid-cols-3',
        default => 'md:grid-cols-2 xl:grid-cols-4',
    };
    $toneClass = fn (string $tone, string $plain): string => match ($tone) {
        'danger' => 'text-rose-600',
        'warning' => 'text-amber-700',
        default => $plain,
    };
@endphp
<section id="today-todo" aria-labelledby="today-todo-title" class="adm-card overflow-hidden"
         @if ($todo['switch']) x-data="adminTodoScope(@js($todo['storageKey']))" @endif>
    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 px-5 py-4 sm:px-6">
        <div class="flex min-w-0 flex-1 items-start gap-3">
            <div class="hidden h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-600 ring-1 ring-amber-100 sm:flex"><x-admin.icon name="bolt" class="h-5 w-5" /></div>
            <div class="min-w-0">
                <h2 id="today-todo-title" class="text-sm font-extrabold text-slate-900">今日待办</h2>
                <p class="mt-0.5 text-xs text-slate-500">{{ $todo['intro'] }}{{ $todo['mineHint'] }}</p>
            </div>
        </div>
        @if ($todo['switch'])
            <div class="flex shrink-0 items-center gap-1 rounded-xl bg-slate-100 p-1 text-xs" role="group" aria-label="显示范围">
                <button type="button" x-on:click="set('mine')" aria-pressed="{{ $todo['default'] === 'mine' ? 'true' : 'false' }}" x-bind:aria-pressed="(scope === 'mine').toString()"
                        class="rounded-lg bg-white px-3 py-1 font-bold text-sky-700 shadow-sm transition todo-all:bg-transparent todo-all:text-slate-500 todo-all:shadow-none">我的</button>
                <button type="button" x-on:click="set('all')" aria-pressed="{{ $todo['default'] === 'all' ? 'true' : 'false' }}" x-bind:aria-pressed="(scope === 'all').toString()"
                        class="rounded-lg px-3 py-1 font-bold text-slate-500 transition todo-all:bg-white todo-all:text-sky-700 todo-all:shadow-sm">全部</button>
            </div>
        @endif
    </div>

    <div class="grid gap-px bg-slate-100 {{ $grid }}">
        @foreach ($todo['columns'] as $index => $column)
            <div data-todo-column="{{ $column['key'] }}"
                 @class(['flex min-w-0 flex-col bg-white px-5 py-4 sm:px-6', 'md:col-span-2 xl:col-span-1' => $columnCount === 3 && $index === 2])>
                <div class="flex items-center justify-between gap-2">
                    <h3 class="flex min-w-0 items-center gap-2 text-[13px] font-extrabold text-slate-900">
                        <x-admin.icon :name="$column['icon']" class="h-4 w-4 shrink-0 text-slate-400" />
                        <span class="truncate">{{ $column['title'] }}</span>
                        @foreach ($todo['scopes'] as $scope)
                            @php($count = $column['scopes'][$scope]['count'])
                            <span data-todo-count="{{ $column['key'] }}:{{ $scope }}"
                                  @class(['shrink-0 rounded-full px-2 py-0.5 text-[11px] font-bold tabular-nums', 'bg-amber-50 text-amber-700' => $count > 0, 'bg-slate-100 text-slate-500' => $count === 0, $shown($scope, 'inline')])>{{ $count }}</span>
                        @endforeach
                    </h3>
                    @foreach ($todo['scopes'] as $scope)
                        <a href="{{ $column['scopes'][$scope]['url'] }}" data-todo-link="{{ $column['key'] }}:{{ $scope }}"
                           @class(['shrink-0 items-center gap-1 text-xs font-bold text-sky-600 hover:text-sky-700', 'inline-flex' => ! $todo['switch'] || $scope === 'mine', $shown($scope, 'inline-flex')])>查看全部 <x-admin.icon name="arrow-right" class="h-3.5 w-3.5" /></a>
                    @endforeach
                </div>
                <p class="mt-0.5 text-[11px] text-slate-400">{{ $column['hint'] }}</p>

                @foreach ($todo['scopes'] as $scope)
                    @php($list = $column['scopes'][$scope])
                    <div @class(['mt-2', $shown($scope)])>
                        @if ($list['items'] === [])
                            <p class="py-6 text-center text-xs text-slate-400">{{ $column['empty'] }} 🎉</p>
                        @else
                            <ul class="divide-y divide-slate-100">
                                @foreach ($list['items'] as $item)
                                    <li data-todo-item="{{ $column['key'] }}:{{ $scope }}:{{ $item->id }}" data-tone="{{ $item->tone }}">
                                        <a href="{{ $item->url }}" class="group flex items-start justify-between gap-3 py-2.5">
                                            <span class="min-w-0">
                                                <span class="block truncate text-[13px] font-semibold text-slate-800 group-hover:text-sky-700" title="{{ $item->title }}">{{ $item->title }}</span>
                                                @if ($item->detail)
                                                    <span class="block truncate text-[11px] text-slate-400" title="{{ $item->detail }}">{{ $item->detail }}</span>
                                                @endif
                                            </span>
                                            <span class="shrink-0 text-right">
                                                <span @class(['block text-xs font-bold whitespace-nowrap', $column['toned'] === 'meta' ? $toneClass($item->tone, 'text-slate-700') : 'text-slate-700'])>{{ $item->meta }}</span>
                                                @if ($item->note)
                                                    <span @class(['block text-[11px] whitespace-nowrap', $column['toned'] === 'note' ? $toneClass($item->tone, 'text-slate-400') : 'text-slate-400', 'font-bold' => $column['toned'] === 'note' && $item->tone !== ''])>{{ $item->note }}</span>
                                                @endif
                                            </span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($list['extra'])
                            <button type="button" x-on:click="set('all')" class="mt-1 text-left text-[11px] font-semibold text-sky-600 hover:text-sky-700">{{ $list['extra'] }}</button>
                        @endif
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>

    @if ($todo['medians'] !== [])
        {{-- 近 30 天首次回复中位数：和上面的列表用同一个「我的 / 全部」 --}}
        <div class="border-t border-slate-100 bg-slate-50/70 px-5 py-4 sm:px-6">
            <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <h3 class="text-xs font-extrabold text-slate-700">近 30 天首次回复中位数</h3>
                <p class="text-[11px] text-slate-400">从客户提交到第一次回复客户（发出回复或点了「我已回复」），一半的客户在这个时间内得到回复。</p>
            </div>
            <div @class(['mt-3 grid gap-3', 'sm:grid-cols-2' => count($todo['medians']) > 1])>
                @foreach ($todo['medians'] as $median)
                    <div class="flex items-center justify-between gap-3 rounded-xl bg-white px-4 py-3 ring-1 ring-slate-200/70">
                        <div class="min-w-0">
                            <span class="block text-[11px] font-bold tracking-wider text-slate-400">{{ $median['label'] }}</span>
                            @foreach ($todo['scopes'] as $scope)
                                @php($figure = $median['scopes'][$scope])
                                <div class="{{ $shown($scope) }}">
                                    <span data-median="{{ $median['key'] }}:{{ $scope }}" class="text-xl font-extrabold tracking-tight text-slate-900 tabular-nums">{{ $figure['value'] }}</span>
                                    <span class="block text-[11px] text-slate-500">{{ $figure['count'] > 0 ? '近 30 天回复了 '.$figure['count'].' 条' : '近 30 天还没有回复记录' }}</span>
                                </div>
                            @endforeach
                        </div>
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-sky-50 text-sky-600 ring-1 ring-sky-100"><x-admin.icon name="clock" class="h-5 w-5" /></div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</section>
