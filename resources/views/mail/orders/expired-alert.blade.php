<x-mail::message>
# 订单 #{{ $order->number }} 已自动取消

{{ $order->email }} 的订单（{{ \App\Services\OrderService::gatewayName($order->payment_method) }}，应付 **{{ \App\Support\Money::format($order->total) }}（{{ $order->currency }}）**）到付款截止时间还没有付款，已自动取消，库存已释放。顾客已收到取消通知邮件。

之后如果又收到这笔款，请联系顾客退款或重新下单。

@include('mail.orders.partials.items')

<x-mail::button :url="route('admin.orders.show', $order)">
在后台打开订单
</x-mail::button>
</x-mail::message>
