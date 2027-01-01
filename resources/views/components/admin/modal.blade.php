{{--
    弹窗。打开：$dispatch('open-modal', 'ship')；关闭：$dispatch('close-modal', 'ship') 或 Esc。
    :show="true" 时页面加载后直接打开（例如表单校验失败返回时）。
    弹窗里的表单可以用 x-confirm：点确认框里的按钮不会把弹窗关掉。
--}}
@props(['name', 'title', 'description' => null, 'show' => false, 'width' => 'max-w-lg'])
<div x-data="{ open: @js((bool) $show) }"
     x-on:open-modal.window="if ($event.detail === @js($name)) { open = true; $nextTick(() => { const f = $refs.panel.querySelector('input:not([type=hidden]),textarea,select'); f && f.focus(); }) }"
     x-on:close-modal.window="if ($event.detail === @js($name)) open = false"
     x-on:keydown.escape.window="open = false"
     x-show="open" x-cloak
     class="adm-overlay fixed inset-0 z-[90] flex items-start justify-center overflow-y-auto bg-slate-950/50 px-4 pt-[10vh] pb-10 backdrop-blur-sm"
     role="dialog" aria-modal="true" aria-labelledby="modal-{{ $name }}-title">
    <div x-ref="panel" x-show="open" x-transition @click.outside="if (! $event.target.closest('[data-confirm-dialog]')) open = false" {{ $attributes->class(['w-full rounded-2xl border border-slate-200 bg-white shadow-2xl', $width]) }}>
        <div class="flex items-start justify-between gap-4 border-b border-slate-100 px-6 py-4">
            <div>
                <h3 id="modal-{{ $name }}-title" class="text-[15px] font-extrabold text-slate-900">{{ $title }}</h3>
                @if ($description)
                    <p class="mt-1 text-xs whitespace-pre-line text-slate-500">{{ $description }}</p>
                @endif
            </div>
            <button type="button" class="adm-icon-btn -mt-1 -mr-2" @click="open = false" aria-label="关闭"><x-admin.icon name="x" class="h-4 w-4" /></button>
        </div>
        <div class="px-6 py-5">
            {{ $slot }}
        </div>
        @isset($footer)
            <div class="flex justify-end gap-2 border-t border-slate-100 px-6 py-4">{{ $footer }}</div>
        @endisset
    </div>
</div>
