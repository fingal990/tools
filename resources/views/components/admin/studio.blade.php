{{--
    全屏 Studio 编辑页外壳（参考 ziyuan 后台）：顶栏（关闭、侧栏折叠、标题与保存状态、完成度、保存按钮）
    + 左侧章节导航 + 中间表单 + 右侧侧栏。贴着左侧后台菜单展开，菜单折叠时自动跟随。

    sections：[['id' => 'basic', 'label' => '基本信息'], ...]，表单里每个章节的元素用同样的 id。
    checks：完成度清单 [['label' => '主图', 'section' => 'media', 'fields' => ['images[]']], ...]。
    插槽：默认插槽是表单内容（放在 <form id="$formId"> 之外由调用方包好）；aside 右侧栏；actions 保存按钮前的按钮。
--}}
@props(['title', 'subtitle' => null, 'closeUrl', 'formId', 'sections' => [], 'checks' => [], 'saveText' => '保存', 'readonly' => false])
<div x-data="adminStudio({ sections: @js($sections), checks: @js($checks), closeUrl: @js($closeUrl), formId: @js($formId), readonly: @js((bool) $readonly) })"
     class="adm-studio fixed inset-y-0 right-0 z-[60] flex flex-col border-l border-slate-200 bg-slate-100 shadow-2xl">

    <div class="flex h-[68px] shrink-0 items-center justify-between gap-3 border-b border-slate-200 bg-white px-3 sm:px-6">
        <div class="flex min-w-0 items-center gap-2 sm:gap-3">
            <button type="button" @click="close()" class="flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 text-slate-500 transition hover:bg-slate-50 hover:text-slate-900" title="关闭（Esc）" aria-label="关闭">
                <x-admin.icon name="x" class="h-4 w-4" />
            </button>
            <button type="button" @click="toggleSidebar()"
                    class="hidden h-9 w-9 items-center justify-center rounded-xl border border-slate-200 text-slate-500 transition hover:bg-slate-50 hover:text-slate-900 lg:flex" title="折叠 / 展开侧栏（[）" aria-label="折叠侧栏">
                <x-admin.icon name="sidebar" class="h-4 w-4" />
            </button>
            <div class="min-w-0">
                <h2 class="truncate text-[15px] font-extrabold text-slate-900">{{ $title }}</h2>
                <p class="truncate text-[11px]">
                    @if ($readonly)
                        <span class="font-semibold text-amber-600">只读</span>
                    @else
                        <span x-show="saving" class="font-semibold text-sky-600">正在保存…</span>
                        <span x-show="!saving && dirty" x-cloak class="font-semibold text-amber-600">● 有未保存的修改</span>
                        <span x-show="!saving && !dirty" class="font-semibold text-emerald-600">✓ 已保存</span>
                    @endif
                    @if ($subtitle)
                        <span class="text-slate-400"> · {{ $subtitle }}</span>
                    @endif
                </p>
            </div>
        </div>

        @if ($checks)
            <div class="hidden max-w-xs flex-1 items-center gap-3 md:flex" title="资料完整度">
                <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100">
                    <div class="h-full rounded-full transition-all duration-500" :class="progress >= 100 ? 'bg-emerald-500' : 'bg-gradient-to-r from-sky-400 to-sky-600'" :style="`width: ${progress}%`"></div>
                </div>
                <span class="font-mono text-xs font-extrabold" :class="progress >= 100 ? 'text-emerald-600' : 'text-slate-600'" x-text="progress + '%'"></span>
            </div>
        @endif

        <div class="flex shrink-0 items-center gap-2">
            <button type="button" @click="close()" class="hidden px-3 py-2 text-xs font-semibold text-slate-500 hover:text-slate-800 sm:inline-flex">取消</button>
            {{ $actions ?? '' }}
            @unless ($readonly)
                <button type="button" @click="save()" :disabled="saving" class="adm-btn adm-btn-primary px-5">
                    <span x-text="saving ? '正在保存…' : @js($saveText)">{{ $saveText }}</span>
                    <span class="hidden rounded border border-white/30 px-1 font-mono text-[10px] opacity-70 lg:inline">⌘S</span>
                </button>
            @endunless
        </div>
    </div>

    <div class="flex-1 overflow-y-auto" @scroll.passive="onScroll($event)">
        <div class="mx-auto grid max-w-[1800px] grid-cols-12 gap-6 px-3 py-6 sm:px-6">
            <nav class="hidden lg:col-span-2 lg:block">
                <div class="adm-studio-nav sticky top-0 space-y-1">
                    <template x-for="(section, i) in sections" :key="section.id">
                        <a @click="scrollTo(section.id)" :class="active === section.id && 'active'">
                            <span class="adm-dot" :class="sectionDone(section.id) ? 'bg-emerald-500 text-white' : (active === section.id ? 'bg-sky-600 text-white' : 'bg-slate-200 text-slate-500')"
                                  x-text="sectionDone(section.id) ? '✓' : i + 1"></span>
                            <span class="truncate" x-text="section.label"></span>
                        </a>
                    </template>
                    <div class="px-3 pt-4 text-[11px] leading-relaxed text-slate-400">
                        <div class="mb-1 font-bold text-slate-500">快捷键</div>
                        <div><span class="adm-kbd">⌘S</span> 保存</div>
                        <div class="mt-1"><span class="adm-kbd">Esc</span> 关闭</div>
                    </div>
                </div>
            </nav>

            <div @class(['col-span-12 min-w-0 space-y-6 lg:col-span-10', 'xl:col-span-7' => isset($aside), 'xl:col-span-10' => ! isset($aside)])>
                @if ($readonly)
                    <x-admin.readonly-notice />
                @endif
                <fieldset @disabled($readonly) class="min-w-0 space-y-6">
                    {{ $slot }}
                </fieldset>
            </div>

            @isset($aside)
                <aside class="col-span-12 xl:col-span-3">
                    <div class="sticky top-0 space-y-6">
                        @if ($checks)
                            <div class="adm-card p-5">
                                <div class="mb-3 flex items-center justify-between">
                                    <h3 class="text-sm font-extrabold text-slate-900">资料完整度</h3>
                                    <span class="font-mono text-xs font-bold" :class="progress >= 100 ? 'text-emerald-600' : 'text-slate-500'" x-text="progress + '%'"></span>
                                </div>
                                <ul class="space-y-1.5 text-[13px]">
                                    <template x-for="(check, i) in checks" :key="i">
                                        <li>
                                            <button type="button" class="flex w-full items-center gap-2 rounded-lg px-2 py-1 text-left hover:bg-slate-50" @click="scrollTo(check.section)">
                                                <span class="flex h-4 w-4 items-center justify-center rounded-full text-[9px] font-black" :class="done[i] ? 'bg-emerald-500 text-white' : 'bg-slate-200 text-slate-400'" x-text="done[i] ? '✓' : ''"></span>
                                                <span :class="done[i] ? 'text-slate-500 line-through decoration-slate-300' : 'font-semibold text-slate-700'" x-text="check.label"></span>
                                            </button>
                                        </li>
                                    </template>
                                </ul>
                            </div>
                        @endif
                        {{ $aside }}
                    </div>
                </aside>
            @endisset
        </div>
    </div>
</div>
