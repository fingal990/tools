@php($s = $quote->summary)
<x-mail::message>
# 新的报价询盘 {{ $quote->number }}

**{{ $quote->name }}**（{{ $quote->email }}）提交了在线报价单：

<x-mail::table>
| 项目 | 内容 |
|:--|:--|
| 箱体 | {{ $s['product_name'] }}（P{{ $s['pixel_pitch'] }}） |
| 箱体数量 | {{ $s['columns'] }} × {{ $s['rows'] }} = {{ $s['cabinets'] }} pcs |
| 实际尺寸 | {{ \App\Services\Quote\ScreenQuote::length($s['actual_width']) }} × {{ \App\Services\Quote\ScreenQuote::length($s['actual_height']) }} |
| 分辨率 | {{ $s['resolution_w'] }} × {{ $s['resolution_h'] }} |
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

直接回复这封邮件即可回复顾客。

<x-mail::button :url="route('quotes.show', $quote)">
查看报价单（顾客看到的页面）
</x-mail::button>

@if (Route::has('admin.quotes.show'))
[在后台处理]({{ route('admin.quotes.show', $quote) }})
@endif
</x-mail::message>
