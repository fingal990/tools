{{--
    批量操作栏里的「批量指派」：负责人下拉框（含「取消负责人」）和按钮放在一组，手机上换行时不分开。
    <x-admin.bulk-assign :assignees="$assignees" :action="route('admin.quotes.bulk-assign')" />，放在 x-admin.bulk-bar 的插槽里。
    提交 assignee = 管理员 id 或 none（见 ListsLeadsByAssignee::assignInBulk()）。
--}}
@props(['assignees', 'action'])
<span class="flex items-center gap-2">
    <select name="assignee" class="adm-input w-auto py-1.5 text-xs" aria-label="批量指派给">
        <option value="">选择负责人…</option>
        @foreach ($assignees as $assignee)
            <option value="{{ $assignee->id }}">{{ $assignee->name }}</option>
        @endforeach
        <option value="none">取消负责人</option>
    </select>
    <button type="submit" formaction="{{ $action }}" data-skip-confirm class="adm-btn adm-btn-secondary adm-btn-sm">批量指派</button>
</span>
