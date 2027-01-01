{{-- ⌘K 命令面板：顶栏的搜索按钮 + 弹窗。菜单项来自 App\Support\Admin\Navigation。 --}}
@props(['items' => []])
<div x-data="adminPalette({ items: @js($items), searchUrl: @js(route('admin.search')) })" class="hidden md:block">
    <button type="button" @click="show()"
            class="flex w-56 items-center gap-2 rounded-xl border border-slate-200 bg-slate-100 py-2 pr-2 pl-3 text-xs font-medium text-slate-400 transition hover:bg-slate-200/70 hover:text-slate-600" aria-label="快速跳转和搜索">
        <x-admin.icon name="search" class="h-4 w-4" />
        <span class="flex-1 text-left">快速跳转 / 搜索…</span>
        <span class="adm-kbd">⌘K</span>
    </button>

    <template x-teleport="body">
        <div x-show="open" x-cloak class="fixed inset-0 z-[96] flex items-start justify-center bg-slate-950/50 px-4 pt-[12vh] backdrop-blur-sm" role="dialog" aria-modal="true" aria-label="命令面板"
             @keydown.escape.window="open && hide()">
            <div class="w-full max-w-xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl" @click.outside="hide()">
                <div class="flex items-center gap-3 border-b border-slate-100 px-4 py-3.5">
                    <x-admin.icon name="search" class="h-5 w-5 text-slate-400" />
                    <input x-ref="input" x-model="q" type="text" placeholder="跳转到页面，或搜索订单号、报价单、询盘、商品、顾客…" class="flex-1 border-0 bg-transparent text-sm focus:outline-none"
                           @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter.prevent="go()" aria-label="搜索">
                    <span x-show="loading" class="text-[11px] text-sky-600">搜索中…</span>
                    <span class="adm-kbd text-slate-400">ESC</span>
                </div>
                <ul class="max-h-[55vh] overflow-y-auto p-2" x-ref="list" role="listbox">
                    <template x-for="(entry, index) in entries" :key="entry.kind + entry.url + entry.label">
                        <li role="option" :aria-selected="index === highlighted" :data-index="index">
                            <a :href="entry.url" @mouseenter="highlighted = index"
                               class="flex items-center justify-between gap-3 rounded-lg px-3 py-2.5 text-sm" :class="index === highlighted ? 'bg-sky-50' : ''">
                                <span class="flex min-w-0 items-center gap-2.5">
                                    <span class="shrink-0 rounded-md px-1.5 py-0.5 text-[10px] font-bold" :class="entry.kind === 'page' ? 'bg-slate-100 text-slate-500' : 'bg-sky-100 text-sky-700'" x-text="entry.kind === 'page' ? '页面' : entry.group"></span>
                                    <span class="truncate font-semibold text-slate-800" x-text="entry.label"></span>
                                </span>
                                <span class="truncate text-[11px] text-slate-400" x-text="entry.sub"></span>
                            </a>
                        </li>
                    </template>
                    <li x-show="entries.length === 0" class="py-8 text-center text-xs text-slate-400" x-text="q.trim().length >= 2 && !loading ? '没有找到匹配的内容' : '输入关键字开始搜索'"></li>
                </ul>
                <div class="flex items-center gap-4 border-t border-slate-100 px-4 py-2 text-[11px] text-slate-400">
                    <span><span class="adm-kbd">↑</span> <span class="adm-kbd">↓</span> 选择</span>
                    <span><span class="adm-kbd">Enter</span> 打开</span>
                    <span>输入 2 个字以上会搜索订单、报价单、询盘、商品和顾客</span>
                </div>
            </div>
        </div>
    </template>
</div>
