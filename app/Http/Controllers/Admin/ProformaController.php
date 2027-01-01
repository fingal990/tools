<?php

namespace App\Http\Controllers\Admin;

use App\Mail\CustomerReply;
use App\Models\Address;
use App\Models\Order;
use App\Services\Orders\ProformaPdf;
use App\Support\Admin\MailDiagnostics;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Mail\Mailables\Address as MailAddress;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * 订单详情页的「形式发票（PI）」：下载 PDF（能查看订单就行），或者附在邮件里发给客户（OrderPolicy::sendProforma）。
 * 发送和「回复客户」一样：CustomerReply 当场发出（不排队），客户点回复时回到当前管理员的邮箱；
 * 发送成功后才在订单的状态记录里记一条（状态不变）。失败或发信服务器没配好时什么都不记，带着写好的内容回到详情页。
 * 发送路由用命名限流器 customer-reply。
 */
class ProformaController extends AdminController
{
    public function download(Order $order, ProformaPdf $pdf): Response
    {
        $this->authorize('view', $order);

        return $pdf->response($order);
    }

    public function send(Request $request, Order $order, ProformaPdf $pdf, MailDiagnostics $diagnostics): RedirectResponse
    {
        $this->authorize('sendProforma', $order);

        $data = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:10000'],
        ], [], ['subject' => '邮件主题', 'body' => '正文']);

        $back = redirect()->to(route('admin.orders.show', $order).'#proforma');
        $number = $pdf->number($order);

        if (! $diagnostics->mailer()['delivers']) {
            return $back->withInput()->with('proforma_error', '发信服务器还没配好，形式发票没有发出，也没有记录。请下载 PI，用自己的邮箱发给客户。');
        }

        $admin = $this->admin();
        $name = $order->user?->name ?: (new Address($order->shipping_address ?? []))->fullName();
        try {
            Mail::to(new MailAddress($order->email, $name ?: null))
                ->send(new CustomerReply(trim($data['subject']), str_replace("\r\n", "\n", $data['body']), $admin, $pdf->attachment($order)));
        } catch (Throwable $e) {
            report($e);

            return $back->withInput()->with('proforma_error', '发送失败，形式发票没有发出，也没有记录。写好的主题和正文还在，可以稍后再发；一直发不出去请联系技术人员。错误信息：'.MailDiagnostics::safeMessage($e));
        }

        $order->history()->create([
            'from_status' => $order->status,
            'to_status' => $order->status,
            'note' => "Proforma invoice {$number} sent to {$order->email}.",
            'admin_id' => $admin->id,
        ]);

        return $back->with('success', "形式发票 {$number} 已发给 {$order->email}。");
    }
}
