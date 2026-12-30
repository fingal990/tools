<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\ContactRequest;
use App\Mail\ContactMessageReceived;
use App\Models\ContactMessage;
use App\Support\StoreSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * 联系我们页面的留言：保存到后台「客户留言」，并通知店铺。
 */
class ContactController extends Controller
{
    public function store(ContactRequest $request, StoreSettings $store): RedirectResponse
    {
        $source = $request->source();
        $back = redirect()->to(url()->previous().$request->anchor())
            ->with($source === ContactMessage::SOURCE_WIDGET ? 'widget_sent' : 'contact_sent', __("Thanks, we've received your message and will reply soon."));

        // 机器人看到的结果和真人一样，但不保存也不发信
        if ($request->looksAutomated()) {
            return $back;
        }

        $data = $request->validated();
        $optional = fn (string $key) => filled($data[$key] ?? null) ? trim((string) $data[$key]) : null;

        $message = ContactMessage::query()->create([
            'source' => $source,
            'product_id' => $data['product_id'] ?? null,
            'name' => trim($data['name']),
            'email' => trim($data['email']),
            'company' => $optional('company'),
            'phone' => $optional('phone'),
            'country' => $optional('country'),
            'order_number' => filled($data['order_number'] ?? null) ? trim($data['order_number']) : null,
            'message' => trim($data['message']),
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
        ]);

        // 默认发到店铺设置的「联系邮箱」，没填时用「新订单通知邮箱」
        $to = $store->get('contact_email') ?: config('shop.order_notification_email');

        if (filled($to)) {
            Mail::to($to)->queue(new ContactMessageReceived($message));
        }

        return $back;
    }
}
