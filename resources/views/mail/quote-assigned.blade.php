@php($s = $quote->summary)
<x-mail::message>
@if ($assignedBy)
# 报价单已指派给你

@if ($quote->isSubmitted())
{{ $assignedBy->name }} 把 **{{ $quote->name }}**（{{ $quote->email }}）的报价单 {{ $quote->number }} 指派给了你，请尽快跟进。
@else
{{ $assignedBy->name }} 把报价单 {{ $quote->number }} 指派给了你。顾客还没有提交询盘，所以还没有联系方式。
@endif
@else
# 新报价单分配给你

系统把 **{{ $quote->name }}**（{{ $quote->email }}）的报价单 {{ $quote->number }} 自动分配给了你（顾客第一次提交的报价单在接收新线索的同事之间轮流分配），请尽快跟进。
@endif

<x-mail::table>
| 项目 | 内容 |
|:--|:--|
| 箱体 | {{ $s['product_name'] ?? '' }}（P{{ $s['pixel_pitch'] ?? '' }}） |
| 箱体数量 | {{ $s['columns'] ?? '' }} × {{ $s['rows'] ?? '' }} = {{ $s['cabinets'] ?? '' }} pcs |
| 报价合计 | {{ \App\Support\Money::format($quote->total) }} {{ $quote->currency }} |
@if ($quote->company)
| 公司 | {{ $quote->company }} |
@endif
@if ($quote->phone)
| WhatsApp / 电话 | {{ $quote->phone }} |
@endif
@if ($quote->country)
| 国家/地区 | {{ config('countries.'.$quote->country, $quote->country) }} |
@endif
</x-mail::table>

@if ($quote->message)
<x-mail::panel>
{!! nl2br(e($quote->message)) !!}
</x-mail::panel>
@endif

@if ($quote->email)
直接回复这封邮件即可回复顾客。
@endif

@if (Route::has('admin.quotes.show'))
<x-mail::button :url="route('admin.quotes.show', $quote)">
在后台查看和跟进
</x-mail::button>
@endif
</x-mail::message>
