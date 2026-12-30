<?php

namespace App\Policies;

/**
 * 系统设置 → 支付方式：查看；编辑（开关、密钥、测试连接和测试付款）。
 */
class PaymentMethodPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'payments';
    }
}
