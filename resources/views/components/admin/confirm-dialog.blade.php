{{-- 全局确认弹窗，配合 resources/js/admin/confirm.js 的 $store.confirm 使用。布局里只放一个。 --}}
<div x-data x-show="$store.confirm.open" x-cloak data-confirm-dialog
     class="fixed inset-0 z-[95] flex items-center justify-center bg-slate-950/50 px-4 backdrop-blur-sm"
     @keydown.escape.window="$store.confirm.open && $store.confirm.close(false)"
     role="dialog" aria-modal="true">
    <div x-show="$store.confirm.open" x-transition @click.outside="$store.confirm.close(false)" class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl">
        <div class="flex items-start gap-4">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl"
                  :class="$store.confirm.danger ? 'bg-rose-50 text-rose-600' : 'bg-sky-50 text-sky-600'">
                <x-admin.icon name="warn" class="h-5 w-5" />
            </span>
            <div class="min-w-0">
                <h3 class="text-[15px] font-extrabold text-slate-900" x-text="$store.confirm.title"></h3>
                <p class="mt-1.5 text-[13px] whitespace-pre-line text-slate-500" x-show="$store.confirm.message" x-text="$store.confirm.message"></p>
            </div>
        </div>
        <div class="mt-6 flex justify-end gap-2">
            <button type="button" class="adm-btn adm-btn-secondary" @click="$store.confirm.close(false)" x-text="$store.confirm.cancelText"></button>
            <button type="button" class="adm-btn" :class="$store.confirm.danger ? 'adm-btn-danger' : 'adm-btn-primary'"
                    @click="$store.confirm.close(true)" x-text="$store.confirm.confirmText" x-init="$watch('$store.confirm.open', (v) => v && $nextTick(() => $el.focus()))"></button>
        </div>
    </div>
</div>
