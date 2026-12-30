<x-mail::message>
# 询盘已指派给你

{{ $assignedBy ? $assignedBy->name.' 把' : '' }}**{{ $contactMessage->name }}**（{{ $contactMessage->email }}）的{{ $contactMessage->sourceLabel() }}指派给了你，请尽快跟进。

@if ($contactMessage->product)
**询问商品** {{ $contactMessage->product->name }}

@endif
@foreach ($contactMessage->requirements() as $label => $value)
**{{ $label }}** {{ $value }}

@endforeach
@if ($contactMessage->country)
**国家/地区** {{ config('countries.'.$contactMessage->country, $contactMessage->country) }}

@endif
<x-mail::panel>
{!! nl2br(e($contactMessage->message)) !!}
</x-mail::panel>

直接回复这封邮件即可回复顾客。

@if (Route::has('admin.contact-messages.show'))
<x-mail::button :url="route('admin.contact-messages.show', $contactMessage)">
在后台查看和跟进
</x-mail::button>
@endif
</x-mail::message>
