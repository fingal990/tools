{{--
    批量操作栏，放在 x-admin.table 的 toolbar 插槽里，外层要有 x-data="adminBulk([...ids])"。
    delete：批量删除的地址（POST ids[]）；插槽里可以放其他按钮，用 formaction 指向各自的地址。
--}}
@props(['delete' => null, 'label' => '条记录', 'confirm' => '删除后无法恢复。'])
<div x-show="selected.length > 0" x-cloak x-transition class="flex flex-wrap items-center justify-between gap-3 border-b border-sky-200/80 bg-sky-50/90 px-5 py-3 text-xs">
    <div class="flex items-center gap-2 font-bold text-sky-900">
        <span class="flex h-5 min-w-5 items-center justify-center rounded-md bg-sky-600 px-1 font-mono text-[11px] text-white" x-text="selected.length"></span>
        <span>已选择 <span x-text="selected.length"></span> {{ $label }}</span>
    </div>
    <form method="POST" action="{{ $delete ?? url()->current() }}" class="flex flex-wrap items-center gap-2" x-ref="bulkForm"
          @if ($delete) x-confirm="{ title: '批量删除', message: '确定删除选中的 ' + selected.length + ' {{ $label }}吗？{{ $confirm }}', danger: true }" @endif>
        @csrf
        <template x-for="id in selected" :key="id">
            <input type="hidden" name="ids[]" :value="id">
        </template>
        {{ $slot }}
        <button type="button" @click="selected = []" class="adm-btn adm-btn-secondary adm-btn-sm">取消选择</button>
        @if ($delete)
            <button type="submit" class="adm-btn adm-btn-danger adm-btn-sm"><x-admin.icon name="trash" class="h-3.5 w-3.5" /> 批量删除</button>
        @endif
    </form>
</div>
