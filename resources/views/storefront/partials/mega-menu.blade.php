{{--
    Category mega menu of a top-level item (导航菜单 → 下拉样式「分类大菜单」), desktop only.
    Left: the item's children (top-level categories); right: the highlighted one's children and "View all".
    Without JavaScript the first (or current) entry is shown. Script: resources/js/storefront/mega-menu.js
--}}
@php
    $entries = $node['children'];
    $initial = collect($entries)->search(fn (array $entry) => \App\Support\MainMenu::isActive($entry));
    $initial = $initial === false ? 0 : $initial;
@endphp
<div class="invisible absolute inset-x-4 top-full z-30 opacity-0 transition duration-150 group-focus-within/l1:visible group-focus-within/l1:opacity-100 group-hover/l1:visible group-hover/l1:opacity-100"
     x-data="megaMenu({{ $initial }})" @keydown.escape="$event.target.blur()" data-mega-menu>
    <div class="grid grid-cols-[17rem_minmax(0,1fr)] overflow-hidden rounded-b-2xl border border-t-0 border-slate-200 bg-white text-slate-800 shadow-2xl shadow-slate-900/20 lg:grid-cols-[19rem_minmax(0,1fr)]">
        <ul class="max-h-[70vh] overflow-y-auto border-r border-slate-200 bg-slate-50/80 py-3">
            @foreach ($entries as $i => $entry)
                <li>
                    <a href="{{ $entry['url'] }}"
                       @if (\App\Support\MainMenu::isActive($entry)) aria-current="page" @endif
                       @if ($entry['new_tab']) target="_blank" rel="noopener" @endif
                       @if ($i === $initial) data-active @endif
                       :data-active="active === {{ $i }}"
                       @mouseenter="hover({{ $i }})" @mouseleave="hold()" @focus="pick({{ $i }})"
                       class="relative flex items-center justify-between gap-3 px-7 py-3.5 text-[15px] font-semibold text-slate-700 transition before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-transparent hover:text-sky-700 data-active:bg-sky-600 data-active:text-white data-active:before:bg-sky-300">
                        <span class="min-w-0">{{ $entry['label'] }}</span>
                        <svg class="h-4 w-4 shrink-0 opacity-50" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6"/></svg>
                    </a>
                </li>
            @endforeach
        </ul>

        <div class="min-w-0 px-10 py-8" @mouseenter="hold()">
            @foreach ($entries as $i => $entry)
                <div x-show="active === {{ $i }}" @if ($i !== $initial) x-cloak @endif data-mega-panel>
                    <span class="block h-1 w-14 rounded-full bg-sky-600" aria-hidden="true"></span>
                    <p class="mt-4 text-2xl font-extrabold tracking-tight text-slate-900">
                        <a href="{{ $entry['url'] }}" class="transition hover:text-sky-700" @if ($entry['new_tab']) target="_blank" rel="noopener" @endif tabindex="-1">{{ $entry['label'] }}</a>
                    </p>

                    @if ($entry['children'] !== [])
                        <ul class="mt-5 grid gap-x-10 sm:grid-cols-2 xl:grid-cols-3">
                            @foreach ($entry['children'] as $child)
                                <li class="border-b border-slate-100">
                                    <a href="{{ $child['url'] }}"
                                       @if (\App\Support\MainMenu::isActive($child)) aria-current="page" @endif
                                       @if ($child['new_tab']) target="_blank" rel="noopener" @endif
                                       class="block py-3.5 text-[15px] text-slate-600 transition hover:translate-x-0.5 hover:text-sky-700 aria-[current=page]:font-semibold aria-[current=page]:text-sky-700">
                                        {{ $child['label'] }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    <a href="{{ $entry['url'] }}" @if ($entry['new_tab']) target="_blank" rel="noopener" @endif
                       class="mt-6 inline-flex items-center gap-1.5 rounded-lg text-sm font-bold text-sky-600 transition hover:text-sky-500">
                        {{ __('View all') }} <span class="sr-only">{{ $entry['label'] }}</span><span aria-hidden="true">→</span>
                    </a>
                </div>
            @endforeach
        </div>
    </div>
</div>
