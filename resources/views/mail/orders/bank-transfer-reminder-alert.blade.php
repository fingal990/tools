<x-mail::message>
# 转账订单 #{{ $order->number }} 快到付款截止时间

{{ $order->email }} 的银行转账还没有到账，应付 **{{ \App\Support\Money::format($order->total) }}（{{ $order->currency }}）**，付款截止 {{ $order->expires_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') }}。系统已给顾客发付款提醒邮件，附上了银行信息。

收到款后请在后台打开订单，点「确认收款」。截止时间前没有确认，订单会自动取消并释放库存。

@include('mail.orders.partials.items')

<x-mail::button :url="route('admin.orders.show', $order)">
在后台打开订单
</x-mail::button>
</x-mail::message>
