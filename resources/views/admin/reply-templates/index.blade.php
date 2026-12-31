@php
    $listAdmin = auth('admin')->user();
    $canUpdate = $listAdmin->can('update', App\Models\ReplyTemplate::class);
    $canDelete = $listAdmin->can('deleteAny', App\Models\ReplyTemplate::class);
@endphp
<x-layouts.admin title="回复模板">
    <div class="w-full space-y-6">
        <x-admin.page-header title="回复模板" description="在询盘和报价单详情页「回复客户」时可以选这些模板，主题和正文会自动填好，发送前还能修改。模板是发给客户的英文邮件。">
            <x-slot:actions>
                @can('create', App\Models\ReplyTemplate::class)
                    <a href="{{ route('admin.reply-templates.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 新增模板</a>
                @endcan
            </x-slot:actions>
        </x-admin.page-header>
        <x-admin.table :is-empty="$templates->isEmpty()" empty="还没有回复模板" empty-hint="没有模板时，业务员回复客户要自己写主题和正文。常用的回复（感谢询盘、发送报价、跟进）可以各做一个模板。">
            <x-slot:emptyAction>
                @can('create', App\Models\ReplyTemplate::class)
                    <a href="{{ route('admin.reply-templates.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 添加第一个模板</a>
                @endcan
            </x-slot:emptyAction>
            <x-slot:head>
                <th>模板名称</th>
                <th>邮件主题</th>
                <th>状态</th>
                <th>排序</th>
                <th class="w-24 text-right">操作</th>
            </x-slot:head>
            @foreach ($templates as $template)
                <tr>
                    <td class="font-bold whitespace-nowrap text-slate-800">{{ $template->name }}</td>
                    <td class="max-w-md truncate text-slate-600" title="{{ $template->subject }}">{{ $template->subject }}</td>
                    <td>
                        @if ($template->is_active)
                            <x-admin.badge color="success">启用</x-admin.badge>
                        @else
                            <x-admin.badge>停用</x-admin.badge>
                        @endif
                    </td>
                    <td class="font-mono text-slate-500">{{ $template->sort }}</td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            <x-admin.edit-link :href="route('admin.reply-templates.edit', $template)" :editable="$canUpdate" />
                            @if ($canDelete)
                                <x-admin.delete-button :action="route('admin.reply-templates.destroy', $template)" title="删除模板" :message="'删除「'.$template->name.'」后，回复客户时不能再选它。已经发出的回复不受影响。'" />
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-admin.table>
    </div>
</x-layouts.admin>
