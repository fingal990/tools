@php
    $listAdmin = auth('admin')->user();
    $canDelete = $listAdmin->can('deleteAny', App\Models\ContactMessage::class);
    $contactPage = App\Models\Page::query()->where('template', 'contact')->first();
@endphp
<x-layouts.admin title="客户留言与询盘">
    <div class="w-full space-y-6">
        <x-admin.page-header title="客户留言与询盘" description="「联系我们」页面留言、商品页询盘和悬浮客服的邮件询盘。每条新留言也会发到店铺设置里的联系邮箱，直接回复邮件就是回复顾客。在线报价单的询盘在「报价单」里。">
            <x-slot:actions>
                @can('export', App\Models\ContactMessage::class)
                    <a href="{{ route('admin.contact-messages.export', request()->only(['status', 'source', 'q', 'sort', 'dir'])) }}" class="adm-btn adm-btn-secondary"><x-admin.icon name="download" class="h-4 w-4" /> 导出 CSV</a>
                @endcan
                @if ($contactPage?->is_published)
                    <a href="{{ route('pages.show', $contactPage) }}" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary"><x-admin.icon name="external" class="h-4 w-4" /> 查看联系页</a>
                @endif
            </x-slot:actions>
        </x-admin.page-header>

        @if (! $contactPage)
            <div class="flex items-center gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-5 py-3 text-[13px] text-amber-900" role="status">
                <x-admin.icon name="info" class="h-4 w-4 shrink-0" />
                <span>还没有使用「联系我们」模板的页面，顾客无法留言。到 页面管理 新建页面，或把已有页面的「页面模板」改成联系我们。</span>
            </div>
        @endif

        <x-admin.tabs param="status" :tabs="[
            'all' => ['全部', $counts['all']],
            'unhandled' => ['未处理', $counts['unhandled']],
            'handled' => ['已处理', $counts['handled']],
        ]" />

        <x-admin.filter-bar placeholder="搜索姓名、邮箱、公司、电话、订单号或留言内容…" :keep="['status']" :filters="['source']">
            <select name="source" class="adm-input w-auto py-2.5" onchange="this.form.submit()" aria-label="来源">
                <option value="">全部来源</option>
                @foreach (App\Models\ContactMessage::SOURCES as $value => $label)
                    <option value="{{ $value }}" @selected(request('source') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-admin.filter-bar>

        <div x-data="adminBulk(@js($messages->pluck('id')))">
            <x-admin.table :paginator="$messages" empty="还没有留言" empty-hint="顾客在联系页提交后会出现在这里。">
                <x-slot:toolbar>
                    @if ($canDelete)
                        <x-admin.bulk-bar :delete="route('admin.contact-messages.bulk-destroy')" label="条留言" />
                    @endif
                </x-slot:toolbar>
                <x-slot:head>
                    @if ($canDelete)
                        <th class="w-10"><input type="checkbox" @change="toggleAll()" :checked="allSelected" aria-label="全选"></th>
                    @endif
                    <th><x-admin.sort-link column="name" label="顾客" :current="$sort" /></th>
                    <th>留言</th>
                    <th>来源</th>
                    <th>订单号</th>
                    <th>状态</th>
                    <th><x-admin.sort-link column="created" label="提交时间" :current="$sort" /></th>
                    <th class="w-24 text-right">操作</th>
                </x-slot:head>
                @foreach ($messages as $message)
                    <tr @class(['bg-sky-50/40' => ! $message->isHandled()])>
                        @if ($canDelete)
                            <td><input type="checkbox" x-model.number="selected" value="{{ $message->id }}" aria-label="选择 {{ $message->name }} 的留言"></td>
                        @endif
                        <td>
                            <a href="{{ route('admin.contact-messages.show', $message) }}" class="block">
                                <span @class(['block text-slate-800 hover:text-sky-700', 'font-extrabold' => ! $message->isHandled(), 'font-semibold' => $message->isHandled()])>{{ $message->name }}</span>
                                <span class="block text-[11px] text-slate-400">{{ $message->email }}</span>
                            </a>
                        </td>
                        <td class="max-w-md">
                            <a href="{{ route('admin.contact-messages.show', $message) }}" class="line-clamp-2 text-slate-600 hover:text-slate-900">{{ $message->message }}</a>
                        </td>
                        <td>
                            <x-admin.badge :color="['product' => 'primary', 'widget' => 'info'][$message->source] ?? 'gray'">{{ $message->sourceLabel() }}</x-admin.badge>
                            @if ($message->product)
                                <span class="mt-1 block max-w-[180px] truncate text-[11px] text-slate-400">{{ $message->product->name }}</span>
                            @endif
                        </td>
                        <td class="font-mono text-xs text-slate-500">{{ $message->order_number ?: '—' }}</td>
                        <td>
                            @if ($message->isHandled())
                                <x-admin.badge color="success">已处理</x-admin.badge>
                            @else
                                <x-admin.badge color="warning">未处理</x-admin.badge>
                            @endif
                        </td>
                        <td class="text-slate-500" title="{{ $message->created_at?->format('Y-m-d H:i:s') }}">{{ $message->created_at?->diffForHumans() }}</td>
                        <td>
                            <div class="flex items-center justify-end gap-1">
                                <a href="{{ route('admin.contact-messages.show', $message) }}" class="adm-icon-btn" title="查看" aria-label="查看"><x-admin.icon name="eye" class="h-4 w-4" /></a>
                                @if ($canDelete)
                                    <x-admin.delete-button :action="route('admin.contact-messages.destroy', $message)" title="删除留言" :message="'删除 '.$message->name.' 的留言后无法恢复。'" />
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>
        </div>
    </div>
</x-layouts.admin>
