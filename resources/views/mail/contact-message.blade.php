<x-mail::message>
# {{ $contactMessage->source === \App\Models\ContactMessage::SOURCE_CONTACT ? '新的客户留言' : '新的询盘' }}

**{{ $contactMessage->name }}**（{{ $contactMessage->email }}）通过「{{ $contactMessage->sourceLabel() }}」留言：

<x-mail::panel>
{!! nl2br(e($contactMessage->message)) !!}
</x-mail::panel>

@if ($contactMessage->product)
**询问商品** [{{ $contactMessage->product->name }}]({{ route('products.show', $contactMessage->product) }})
@endif

@if ($contactMessage->company)
**公司** {{ $contactMessage->company }}
@endif

@if ($contactMessage->phone)
**WhatsApp / 电话** {{ $contactMessage->phone }}
@endif

@if ($contactMessage->country)
**国家/地区** {{ config('countries.'.$contactMessage->country, $contactMessage->country) }}
@endif

@if ($contactMessage->order_number)
**订单号** {{ $contactMessage->order_number }}
@endif

@foreach ($contactMessage->requirements() as $label => $value)
**{{ $label }}** {{ $value }}

@endforeach
@if ($contactMessage->attachments->isNotEmpty())
**附件** {{ $contactMessage->attachments->pluck('original_name')->implode('、') }}（在后台下载）

@endif
直接回复这封邮件即可回复顾客。

@if (Route::has('admin.contact-messages.show'))
<x-mail::button :url="route('admin.contact-messages.show', $contactMessage)">
在后台查看
</x-mail::button>
@endif
</x-mail::message>
