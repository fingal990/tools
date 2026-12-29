{{-- 删除按钮（DELETE 表单 + 确认弹窗）。 --}}
@props(['action', 'title' => '确认删除', 'message' => '删除后无法恢复。', 'label' => null, 'icon' => true])
<form method="POST" action="{{ $action }}" x-data x-confirm="{ title: @js($title), message: @js($message), danger: true, confirmText: '删除' }" {{ $attributes->only('class')->class(['inline']) }}>
    @csrf
    @method('DELETE')
    @if ($label)
        <button type="submit" class="adm-btn adm-btn-secondary text-rose-600 hover:text-rose-700">
            <x-admin.icon name="trash" class="h-4 w-4" /> {{ $label }}
        </button>
    @else
        <button type="submit" class="adm-icon-btn is-danger" title="删除" aria-label="删除">
            <x-admin.icon name="trash" class="h-4 w-4" />
        </button>
    @endif
</form>
