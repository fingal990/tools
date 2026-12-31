@use('App\Enums\InquiryStatus')
@use('App\Http\Controllers\Admin\ContactMessageController')
@php
    $listAdmin = auth('admin')->user();
    $canDelete = $listAdmin->can('deleteAny', App\Models\ContactMessage::class);
    $canUpdate = $listAdmin->can('update', App\Models\ContactMessage::class);
    $canBulk = $canDelete || $canUpdate;
    $contactPage = App\Models\Page::query()->where('template', 'contact')->first();
    // 「全部状态」和左边负责人的「全部」区分开
    $tabs = ['all' => ['全部状态', $counts['all']]];
    foreach (InquiryStatus::cases() as $case) {
        $tabs[$case->value] = [$case->label(), $counts[$case->value]];
    }
    $scopeTabs = collect(ContactMessageController::SCOPES)->map(fn (string $label, string $key) => [$label, $scopeCounts[$key]])->all();
    // 按某个负责人筛选时「全部」标签亮着，人在「全部」下面的负责人下拉框里选
    $byPerson = ! array_key_exists($scope, ContactMessageController::SCOPES);
    $scopeTab = $byPerson ? 'all' : $scope;
@endphp
<x-layouts.admin title="询盘管理">
    <div class="w-full space-y-6">
        <x-admin.page-header title="询盘管理" description="顾客在商品页、「联系我们」页和悬浮客服提交的询盘，也会发邮件到线索通知邮箱，直接回复邮件就能回复顾客。报价器的询盘在「报价单」里。">
            <x-slot:actions>
                @can('export', App\Models\ContactMessage::class)
                    <a href="{{ route('admin.contact-messages.export', [...request()->only(['status', 'source', 'product', 'q', 'sort', 'dir']), 'assignee' => $scope]) }}" class="adm-btn adm-btn-secondary"><x-admin.icon name="download" class="h-4 w-4" /> 导出 CSV</a>
                @endcan
                @if ($contactPage?->is_published)
                    <a href="{{ route('pages.show', $contactPage) }}" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary"><x-admin.icon name="external" class="h-4 w-4" /> 查看联系页</a>
                @endif
            </x-slot:actions>
        </x-admin.page-header>

        @if (! $contactPage)
            <div class="flex items-center gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-5 py-3 text-[13px] text-amber-900" role="status">
                <x-admin.icon name="info" class="h-4 w-4 shrink-0" />
                <span>还没有使用「联系我们」模板的页面，顾客无法从联系页留言（商品页询盘不受影响）。到 页面管理 新建页面，或把已有页面的「页面模板」改成联系我们。</span>
            </div>
        @endif

        <div class="flex flex-wrap items-center gap-x-4 gap-y-3">
            <x-admin.tabs param="assignee" :tabs="$scopeTabs" :default="$defaultScope" :current="$scopeTab" aria-label="负责人" />
            <span class="hidden h-5 w-px bg-slate-300 sm:block" aria-hidden="true"></span>
            <x-admin.tabs param="status" :tabs="$tabs" aria-label="状态" />
        </div>

        <x-admin.filter-bar placeholder="搜索姓名、邮箱、公司、电话、订单号或留言内容…" :keep="$scopeTab === 'all' ? ['status', 'product'] : ['status', 'product', 'assignee']"
                              :reset-keep="$byPerson ? ['status', 'product'] : ['status', 'product', 'assignee']" :filters="['source', 'product', ...($byPerson ? ['assignee'] : [])]">
            <select name="source" class="adm-input w-auto py-2.5" onchange="this.form.submit()" aria-label="来源">
                <option value="">全部来源</option>
                @foreach (App\Models\ContactMessage::SOURCES as $value => $label)
                    <option value="{{ $value }}" @selected(request('source') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @if ($scopeTab === 'all')
                <select name="assignee" class="adm-input w-auto py-2.5" onchange="this.form.submit()" aria-label="负责人">
                    <option value="all">全部负责人</option>
                    @foreach ($assignees as $assignee)
                        <option value="{{ $assignee->id }}" @selected($scope === (string) $assignee->id)>{{ $assignee->name }}</option>
                    @endforeach
                </select>
            @endif
            @if ($filterProduct)
                <a href="{{ route('admin.contact-messages.index', request()->except(['product', 'page'])) }}" class="inline-flex items-center gap-1.5 rounded-xl bg-sky-50 px-3 py-2 text-[12px] font-bold text-sky-700 ring-1 ring-sky-100 hover:bg-sky-100" title="取消商品筛选">
                    商品：{{ Str::limit($filterProduct->name_zh ?: $filterProduct->name, 30) }} <x-admin.icon name="x" class="h-3.5 w-3.5" />
                </a>
            @endif
        </x-admin.filter-bar>

        <div x-data="adminBulk(@js($messages->pluck('id')))">
            <x-admin.table :paginator="$messages" :empty="$scope === 'mine' ? '还没有分配给你的询盘' : '还没有询盘'"
                           :empty-hint="$scope === 'mine' ? '新询盘在打开了「接收新线索」的同事之间轮流分配。点「全部」或「未分配」查看其他询盘。' : '顾客在商品页、联系页或悬浮客服提交后会出现在这里。'">
                <x-slot:toolbar>
                    @if ($canBulk)
                        <x-admin.bulk-bar :delete="$canDelete ? route('admin.contact-messages.bulk-destroy') : null" label="条询盘" confirm="附件会一起删除。">
                            @if ($canUpdate)
                                {{-- 下拉框和它的按钮放在一组，手机上换行时不分开 --}}
                                <span class="flex items-center gap-2">
                                    <select name="status" class="adm-input w-auto py-1.5 text-xs" aria-label="批量设置状态">
                                        @foreach (InquiryStatus::cases() as $case)
                                            <option value="{{ $case->value }}">{{ $case->label() }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" formaction="{{ route('admin.contact-messages.bulk-status') }}" data-skip-confirm class="adm-btn adm-btn-secondary adm-btn-sm">改状态</button>
                                </span>
                                <span class="hidden h-5 w-px bg-sky-200 sm:block" aria-hidden="true"></span>
                                <span class="flex items-center gap-2">
                                    <select name="assignee" class="adm-input w-auto py-1.5 text-xs" aria-label="批量指派给">
                                        <option value="">选择负责人…</option>
                                        @foreach ($assignees as $assignee)
                                            <option value="{{ $assignee->id }}">{{ $assignee->name }}</option>
                                        @endforeach
                                        <option value="none">取消负责人</option>
                                    </select>
                                    <button type="submit" formaction="{{ route('admin.contact-messages.bulk-assign') }}" data-skip-confirm class="adm-btn adm-btn-secondary adm-btn-sm">批量指派</button>
                                </span>
                            @endif
                        </x-admin.bulk-bar>
                    @endif
                </x-slot:toolbar>
                <x-slot:head>
                    @if ($canBulk)
                        <th class="w-10"><input type="checkbox" @change="toggleAll()" :checked="allSelected" aria-label="全选"></th>
                    @endif
                    <th><x-admin.sort-link column="name" label="顾客" :current="$sort" /></th>
                    <th>内容</th>
                    <th>来源与商品</th>
                    <th>负责人</th>
                    <th>状态</th>
                    <th><x-admin.sort-link column="activity" label="最后跟进" :current="$sort" /></th>
                    <th><x-admin.sort-link column="created" label="提交时间" :current="$sort" /></th>
                    <th class="w-24 text-right">操作</th>
                </x-slot:head>
                @foreach ($messages as $message)
                    @php($isNew = $message->isNew())
                    <tr @class(['bg-sky-50/40' => $isNew])>
                        @if ($canBulk)
                            <td><input type="checkbox" x-model.number="selected" value="{{ $message->id }}" aria-label="选择 {{ $message->name }} 的询盘"></td>
                        @endif
                        <td>
                            <a href="{{ route('admin.contact-messages.show', $message) }}" class="block">
                                <span @class(['block text-slate-800 hover:text-sky-700', 'font-extrabold' => $isNew, 'font-semibold' => ! $isNew])>{{ $message->name }}</span>
                                <span class="block text-[11px] text-slate-400">{{ $message->email }}{{ $message->country ? ' · '.config('countries.'.$message->country, $message->country) : '' }}</span>
                            </a>
                        </td>
                        <td class="max-w-md">
                            <a href="{{ route('admin.contact-messages.show', $message) }}" class="line-clamp-2 text-slate-600 hover:text-slate-900">{{ $message->message }}</a>
                            @if ($message->requirements())
                                <span class="mt-1 flex flex-wrap gap-1">
                                    @foreach ($message->requirements() as $label => $value)
                                        <span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] text-slate-600" title="{{ $label }}">{{ Str::limit($value, 24) }}</span>
                                    @endforeach
                                </span>
                            @endif
                        </td>
                        <td>
                            <x-admin.badge :color="['product' => 'primary', 'widget' => 'info'][$message->source] ?? 'gray'">{{ $message->sourceLabel() }}</x-admin.badge>
                            @if ($message->product)
                                <span class="mt-1 block max-w-[180px] truncate text-[11px] text-slate-400">{{ $message->product->name }}</span>
                            @endif
                        </td>
                        <td @class(['text-[13px] whitespace-nowrap', 'text-slate-600' => $message->assignee, 'text-slate-400' => ! $message->assignee])>{{ $message->assignee?->name ?? '未分配' }}</td>
                        <td><x-admin.badge :color="$message->status->color()">{{ $message->status->label() }}</x-admin.badge></td>
                        <td class="text-slate-500" title="{{ $message->last_activity_at?->format('Y-m-d H:i:s') }}">{{ $message->last_activity_at?->diffForHumans() ?? '—' }}</td>
                        <td class="text-slate-500" title="{{ $message->created_at?->format('Y-m-d H:i:s') }}">{{ $message->created_at?->diffForHumans() }}</td>
                        <td>
                            <div class="flex items-center justify-end gap-1">
                                <a href="{{ route('admin.contact-messages.show', $message) }}" class="adm-icon-btn" title="查看" aria-label="查看"><x-admin.icon name="eye" class="h-4 w-4" /></a>
                                @if ($canDelete)
                                    <x-admin.delete-button :action="route('admin.contact-messages.destroy', $message)" title="删除询盘" :message="'删除 '.$message->name.' 的询盘后无法恢复，附件会一起删除。'" />
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>
        </div>
    </div>
</x-layouts.admin>
