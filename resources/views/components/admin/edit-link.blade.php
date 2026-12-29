{{-- 列表行里的编辑入口：有编辑权限时是铅笔「编辑」，只有查看权限时是眼睛「查看」（打开只读编辑页）。 --}}
@props(['href', 'editable' => true])
<a href="{{ $href }}" class="adm-icon-btn" title="{{ $editable ? '编辑' : '查看' }}" aria-label="{{ $editable ? '编辑' : '查看' }}">
    <x-admin.icon :name="$editable ? 'pencil' : 'eye'" class="h-4 w-4" />
</a>
