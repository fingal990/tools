{{--
    询盘、报价单、订单详情页「顾客信息」卡片里的「这位客户的全部记录（N 条）」。
    <x-admin.customer-records-link :link="CustomerTimeline::linkFor($user, $email)" class="mt-4" />
    link：['url' => 客户详情页或往来记录页, 'count' => 当前管理员能看到的条数]；null（没有邮箱）时不显示。外边距由调用的地方加。
--}}
@props(['link'])
@if ($link)
    <a href="{{ $link['url'] }}" {{ $attributes->class(['flex items-center justify-between gap-2 rounded-xl border border-slate-200 px-3 py-2.5 text-[13px] font-bold text-sky-700 transition hover:border-sky-300 hover:bg-sky-50/60']) }}>
        <span class="flex min-w-0 items-center gap-2"><x-admin.icon name="clock" class="h-4 w-4 shrink-0" /> 这位客户的全部记录（{{ $link['count'] }} 条）</span>
        <x-admin.icon name="arrow-right" class="h-4 w-4 shrink-0" />
    </a>
@endif
