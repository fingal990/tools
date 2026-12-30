{{--
    编辑页的删除表单：隐藏，放在主表单外面（表单不能嵌套），提交前弹出确认框。
    按钮在主表单里用 form 属性关联，一般交给 x-admin.form-actions 的 delete-form：
    <x-admin.delete-form id="delete-tax-rate" :action="route('admin.tax-rates.destroy', $rate)" title="删除税率" message="…" />
--}}
@props(['id', 'action', 'title' => '确认删除', 'message' => '删除后无法恢复。'])
<form id="{{ $id }}" method="POST" action="{{ $action }}" class="hidden" x-data x-confirm="{ title: @js($title), message: @js($message), danger: true, confirmText: '删除' }">
    @csrf
    @method('DELETE')
</form>
