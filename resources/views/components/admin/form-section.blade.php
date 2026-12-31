{{--
    编辑页左边的一张内容卡片（放在 x-admin.edit-page 里）：左上角彩色图标 + 标题（h2），下面是字段。
    <x-admin.form-section icon="tag" tone="sky" title="基本信息" en="Basic Info" description="…" required> 字段 </x-admin.form-section>
    title / en     标题显示成「基本信息 (Basic Info)」，en 可不传；卡片标题不加序号
    icon           x-admin.icon 的图标名，可不传
    tone           图标底色：sky（默认）、indigo、emerald、amber、rose、violet、slate
    description    标题下面的一句说明，可不传
    required       右上角显示「* 标记为必填字段」
    langs          卡片里有分语言的字段：用 x-admin.lang-pane lang="en" / lang="zh" 包起来。前台开启中文时右上角出现
                   「English | 中文」切换（components/lang-tabs.js），默认打开 English，有服务器错误的语言优先打开并标红点；
                   没开启中文时没有切换按钮，只显示英文。lang-pane 以外的字段两种语言下都显示。
                   名称这类短字段不用 langs：中英文并排，中文包在 x-admin.zh 里。
--}}
@props(['title', 'en' => null, 'icon' => null, 'tone' => 'sky', 'description' => null, 'required' => false, 'langs' => false])
@php
    $iconTone = [
        'sky' => 'bg-sky-50 text-sky-600',
        'indigo' => 'bg-indigo-50 text-indigo-600',
        'emerald' => 'bg-emerald-50 text-emerald-600',
        'amber' => 'bg-amber-50 text-amber-600',
        'rose' => 'bg-rose-50 text-rose-600',
        'violet' => 'bg-violet-50 text-violet-600',
        'slate' => 'bg-slate-100 text-slate-600',
    ][$tone];
    $tabs = $langs && \App\Support\Locales::chineseEnabled();
    if ($tabs) {
        // x-admin.lang-pane 在有错误的那块上加 data-has-errors
        preg_match_all('/data-lang-pane="(en|zh)"\s+data-has-errors/', (string) $slot, $found);
        $errorLangs = array_values(array_unique($found[1]));
        $tab = in_array('en', $errorLangs, true) ? 'en' : ($errorLangs[0] ?? 'en');
    }
@endphp
<section {{ $attributes->class(['adm-card space-y-5 p-6']) }}
         @if ($tabs) x-data="adminLangTabs(@js($tab))" data-lang-tab="{{ $tab }}" x-bind:data-lang-tab="tab" x-on:invalid.capture="onInvalid($event)" @endif>
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3 sm:flex-nowrap">
        <div class="flex min-w-0 items-start gap-2">
            @if ($icon)
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg {{ $iconTone }}"><x-admin.icon :name="$icon" class="h-4 w-4" /></span>
            @endif
            <div class="flex min-h-7 min-w-0 flex-col justify-center">
                <h2 class="text-sm font-extrabold text-slate-900">{{ $title }}@if ($en) ({{ $en }})@endif</h2>
                @if ($description)
                    <p class="mt-0.5 text-[11px] leading-relaxed text-slate-500">{{ $description }}</p>
                @endif
            </div>
        </div>
        @if ($required || $tabs)
            <div class="flex shrink-0 items-center gap-3">
                @if ($required)
                    <span class="font-mono text-[11px] text-slate-400">* 标记为必填字段</span>
                @endif
                @if ($tabs)
                    <div class="flex items-center gap-1 rounded-xl bg-slate-100 p-1 text-xs" role="group" aria-label="内容语言">
                        @foreach (['en' => 'English', 'zh' => '中文'] as $lang => $langName)
                            <button type="button" aria-pressed="{{ $tab === $lang ? 'true' : 'false' }}" x-bind:aria-pressed="(tab === @js($lang)).toString()" x-on:click="tab = @js($lang)"
                                    class="flex items-center gap-1.5 rounded-lg px-3 py-1 text-slate-600 transition aria-pressed:bg-white aria-pressed:font-bold aria-pressed:text-sky-700 aria-pressed:shadow-sm">{{ $langName }}@if (in_array($lang, $errorLangs, true))<span class="h-1.5 w-1.5 rounded-full bg-rose-500" aria-hidden="true"></span><span class="sr-only">（有错误）</span>@endif</button>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif
    </div>
    {{ $slot }}
</section>
