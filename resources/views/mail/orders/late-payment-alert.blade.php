<x-mail::message>
# 订单 #{{ $order->number }} 需要退一笔网上付款

顾客用 {{ \App\Services\OrderService::gatewayName($gateway) }} 付了 **{{ \App\Support\Money::format($amount) }}（{{ $order->currency }}）**，但这笔订单已经在按银行转账收款（已收 {{ \App\Support\Money::format($order->amount_paid) }}），网上付款已经关闭。

这笔钱已记在订单的「收款记录」里，标为「未计入，需退款」，没有算进已收金额，订单状态没有改变。请在 {{ \App\Services\OrderService::gatewayName($gateway) }} 后台给顾客退款，并和顾客确认后面的付款方式。

<x-mail::button :url="route('admin.orders.show', $order)">
在后台打开订单
</x-mail::button>
</x-mail::message>
