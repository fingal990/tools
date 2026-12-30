{{-- 商品编辑页「更换参数模板」弹窗：选模板，显示会清除的数据，提交到 products.template（ProductTemplateSwitcher）。 --}}
<x-admin.modal name="switch-template" :title="$template ? '更换参数模板' : '选择参数模板'" width="max-w-xl"
               description="模板决定商品编辑页显示哪些区块、填写哪些参数。更换后立即保存，页面上还没保存的修改会丢失。">
    <form method="POST" action="{{ route('admin.products.template', $product) }}" x-data="{ selected: @js($template?->id ? (string) $template->id : ''), templates: @js($templates) }">
        @csrf
        @method('PATCH')
        <div class="max-h-[50vh] space-y-2 overflow-y-auto pr-1">
            <template x-for="option in templates" :key="option.id">
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border px-4 py-3 transition"
                       :class="selected === String(option.id) ? 'border-sky-400 bg-sky-50/60 ring-2 ring-sky-100' : 'border-slate-200 hover:border-slate-300'">
                    <input type="radio" name="spec_template_id" :value="option.id" x-model="selected" class="mt-1">
                    <span class="min-w-0 flex-1">
                        <span class="flex flex-wrap items-center gap-2">
                            <span class="text-[13px] font-bold text-slate-800" x-text="option.name"></span>
                            <span x-show="String(option.id) === @js($template?->id ? (string) $template->id : '')" class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-500">当前</span>
                        </span>
                        <span class="mt-0.5 block text-[11px] text-slate-500" x-show="option.description" x-text="option.description"></span>
                        <span class="mt-1 block text-[11px] text-slate-400"
                              x-text="option.fields + ' 个参数 · LED 核心参数' + (option.uses_led_specs ? '显示' : '不显示') + ' · 报价配套' + (option.uses_quote_components ? '显示' : '不显示')"></span>
                        <template x-if="selected === String(option.id) && option.clears.length">
                            <span class="mt-2 block rounded-lg bg-amber-50 px-3 py-2 text-[12px] text-amber-800">
                                会清除这个商品的：<span x-text="option.clears.join('、')"></span>。附加参数和参数备注保留。
                            </span>
                        </template>
                    </span>
                </label>
            </template>
        </div>
        <div class="mt-5 flex justify-end gap-2">
            <button type="button" class="adm-btn adm-btn-secondary" @click="$dispatch('close-modal', 'switch-template')">取消</button>
            <button type="submit" class="adm-btn adm-btn-primary" :disabled="! selected || selected === @js($template?->id ? (string) $template->id : '')">
                <span x-text="templates.find((t) => String(t.id) === selected)?.clears.length ? '清除并更换' : '更换模板'">更换模板</span>
            </button>
        </div>
    </form>
</x-admin.modal>
