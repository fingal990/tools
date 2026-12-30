<x-mail::message>
# 新银行转账订单 #{{ $order->number }}

{{ $order->email }} 选择银行转账，应付 **{{ \App\Support\Money::format($order->total) }}（{{ $order->currency }}）**，付款截止 {{ $order->expires_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') }}。顾客已收到银行信息，转账备注是订单号。

收到款后请在后台打开订单，点「确认收款」，顾客会收到付款确认邮件。截止日期前没有确认，订单会自动取消并释放库存。

@include('mail.orders.partials.items')

<x-mail::button :url="route('admin.orders.show', $order)">
在后台打开订单
</x-mail::button>
</x-mail::message>
