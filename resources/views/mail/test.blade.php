<x-mail::message>
# 测试邮件

这是从 {{ config('app.name') }} 后台「店铺设置 → 邮件与安全」发出的测试邮件{{ $adminName ? '（'.$adminName.' 发送）' : '' }}。

收到这封邮件说明当前的邮件配置可以正常发信。订单确认、发货通知、客户留言和报价询盘都用同一个配置发送。

发送时间：{{ now()->format('Y-m-d H:i:s') }}（{{ config('app.timezone') }}）
</x-mail::message>
