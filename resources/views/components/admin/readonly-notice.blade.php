{{-- 只读编辑页顶部的提示（有查看权限、没有编辑权限时）。 --}}
@props(['message' => '你的角色没有编辑权限，只能查看。需要修改请联系超级管理员。'])
<div {{ $attributes->class(['flex items-center gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-5 py-3 text-[13px] text-amber-800']) }} role="status">
    <x-admin.icon name="lock" class="h-4 w-4 shrink-0" />
    <span><strong>只读：</strong>{{ $message }}</span>
</div>
