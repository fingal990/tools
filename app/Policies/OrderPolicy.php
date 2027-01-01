<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Order;

/**
 * 订单：顾客在网站结账生成，或者业务员在后台开单（orders.create）；永不删除。
 * 后台可以查看、登记收款、变更状态和导出；后台开的订单在收到钱之前可以修改。
 */
class OrderPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'orders';
    }

    /**
     * 修改订单明细和金额：要「后台开单」权限，并且是后台开的、一分钱还没收、还在待付款的订单
     * （Order::isEditableByStaff）。网站结账的订单、收过钱的订单只能查看。
     */
    public function update(Admin $admin, ?Order $order = null): bool
    {
        return $this->allowed($admin, 'create') && ($order === null || $order->isEditableByStaff());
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

    /**
     * 把形式发票（PI）发给客户：和后台开单是同一批人（业务员）。下载 PI 只要能查看订单。
     */
    public function sendProforma(Admin $admin): bool
    {
        return $this->allowed($admin, 'create');
    }
}
