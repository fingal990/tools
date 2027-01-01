{{-- 还没注册的客户的往来记录（admin/customers/lookup?email=），从询盘、报价单、订单详情页的「这位客户的全部记录」进来。 --}}
@use('App\Models\User')
@php
    $title = $user?->name ?: ($contact['name'] ?: $email);
    $country = $contact['country_code'] ? (config('countries')[$contact['country_code']] ?? $contact['country_code']) : null;
    $canListCustomers = auth('admin')->user()->can('viewAny', User::class);
@endphp
<x-layouts.admin title="客户往来记录">
    <div class="w-full space-y-6">
        <x-admin.page-header :title="$title" :back="$canListCustomers ? route('admin.customers.index') : null"
                             :description="$user
                                 ? $email.' 已经注册了客户账号，你没有查看客户资料的权限，这里只显示往来记录。'
                                 : $email.' 还没有注册客户账号。这里是用这个邮箱提交的'.$timeline->nouns().'。'">
            <x-slot:actions>
                @if ($createUrl)
                    <a href="{{ $createUrl }}" class="adm-btn adm-btn-primary"><x-admin.icon name="user-plus" class="h-4 w-4" /> 为他创建客户账号</a>
                @endif
            </x-slot:actions>
        </x-admin.page-header>

        <div class="grid gap-6 xl:grid-cols-3">
            <div class="min-w-0 xl:col-span-2">
                @include('admin.customers.partials.timeline', [
                    'description' => $user
                        ? '这个账号的记录，加上用同一个邮箱（不分大小写）提交的'.$timeline->nouns().'，最新的在前。'
                        : '用这个邮箱（不分大小写）提交的'.$timeline->nouns().'，最新的在前。',
                ])
            </div>

            <div class="min-w-0 space-y-6">
                <x-admin.card title="联系信息">
                    <dl class="space-y-3 text-[13px]">
                        @foreach ([
                            '邮箱' => $email,
                            '姓名' => $contact['name'],
                            '公司' => $contact['company'],
                            '电话' => $contact['phone'],
                            '国家 / 地区' => $country,
                        ] as $label => $value)
                            <div class="flex justify-between gap-4">
                                <dt class="shrink-0 text-slate-400">{{ $label }}</dt>
                                <dd class="min-w-0 text-right font-semibold break-words text-slate-800">{{ $value ?: '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    <p class="mt-4 border-t border-slate-100 pt-3 text-[12px] leading-relaxed text-slate-500">
                        取自这位客户最近的{{ $timeline->nouns() }}@if (isset($timeline->types()['order']) && count($timeline->types()) > 1)，询盘和报价单里填的优先，其次是订单的收货地址@endif。
                        @if ($createUrl)
                            点「为他创建客户账号」会把这些资料填进添加客户页，保存前可以修改。
                        @endif
                    </p>
                </x-admin.card>
            </div>
        </div>
    </div>
</x-layouts.admin>
