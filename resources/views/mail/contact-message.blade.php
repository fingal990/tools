<x-mail::message>
# 新的客户留言

**{{ $contactMessage->name }}**（{{ $contactMessage->email }}）通过「联系我们」页面留言：

<x-mail::panel>
{!! nl2br(e($contactMessage->message)) !!}
</x-mail::panel>

@if ($contactMessage->order_number)
**订单号** {{ $contactMessage->order_number }}
@endif

直接回复这封邮件即可回复顾客。

@if (Route::has('admin.contact-messages.show'))
<x-mail::button :url="route('admin.contact-messages.show', $contactMessage)">
在后台查看
</x-mail::button>
@endif
</x-mail::message>
