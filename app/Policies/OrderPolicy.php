<?php

namespace App\Policies;

use App\Models\Admin;

/**
 * 订单只由结算流程创建，永不删除；后台可以查看、登记收款、变更状态和导出。
 */
class OrderPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'orders';
    }

    public function ship(Admin $admin): bool
    {
        return $this->allowed($admin, 'ship');
    }

    public function complete(Admin $admin): bool
    {
        return $this->allowed($admin, 'complete');
    }

    public function cancel(Admin $admin): bool
    {
        return $this->allowed($admin, 'cancel');
    }

    public function refund(Admin $admin): bool
    {
        return $this->allowed($admin, 'refund');
    }

    /**
     * 银行转账订单：确认收款。
     */
    public function confirmPayment(Admin $admin): bool
    {
        return $this->allowed($admin, 'confirm_payment');
    }

    /**
     * 登记一笔收款（订金、尾款或部分付款）。
     */
    public function recordPayment(Admin $admin): bool
    {
        return $this->allowed($admin, 'record_payment');
    }

    public function export(Admin $admin): bool
    {
        return $this->allowed($admin, 'export');
    }
}
