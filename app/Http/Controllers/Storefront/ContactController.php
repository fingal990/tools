<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\ContactRequest;
use App\Mail\ContactMessageReceived;
use App\Mail\InquiryConfirmation;
use App\Models\ContactMessage;
use App\Services\Sales\LeadAssigner;
use App\Support\Notifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * 留言和询盘（联系我们页、商品页询盘、悬浮客服邮件）：保存到后台「询盘管理」，轮流分配给接收新线索的员工，
 * 通知店铺，并给顾客发确认邮件。
 */
class ContactController extends Controller
{
    /**
     * 同一个邮箱 24 小时内最多收到几封确认邮件（防止有人用表单给别人发垃圾邮件）。
     */
    public const CONFIRMATIONS_PER_DAY = 3;

    public function store(ContactRequest $request, LeadAssigner $assigner): RedirectResponse
    {
        $source = $request->source();
        $back = redirect()->to(url()->previous().$request->anchor())
            ->with($source === ContactMessage::SOURCE_WIDGET ? 'widget_sent' : 'contact_sent', __("Thanks, we've received your message and will reply soon."));

        if ($source === ContactMessage::SOURCE_PRODUCT) {
            // 成功提示显示在提交的那个表单里（页面底部或弹窗）
            $back->with('inquiry_form', $request->formName());
        }

        // 机器人看到的结果和真人一样，但不保存、不分配也不发信（上传的文件也不保存）
        if ($request->looksAutomated()) {
            return $back;
        }

        $data = $request->validated();
        $optional = fn (string $key) => filled($data[$key] ?? null) ? trim((string) $data[$key]) : null;

        $message = DB::transaction(function () use ($request, $data, $source, $optional, $assigner): ContactMessage {
            $message = ContactMessage::query()->create([
                'source' => $source,
                'product_id' => $data['product_id'] ?? null,
                'name' => trim($data['name']),
                'email' => trim($data['email']),
                'company' => $optional('company'),
                'phone' => $optional('phone'),
                'country' => $optional('country'),
                'quantity' => $optional('quantity'),
                'screen_size' => $optional('screen_size'),
                'application' => $optional('application'),
                'expected_lead_time' => $optional('expected_lead_time'),
                'order_number' => $optional('order_number'),
                'message' => trim($data['message']),
                'ip' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            ]);

            foreach ($source === ContactMessage::SOURCE_PRODUCT ? (array) $request->file('attachments', []) : [] as $file) {
                if ($file instanceof UploadedFile) {
                    $this->storeAttachment($message, $file);
                }
            }

            $assigner->assign($message);

            return $message;
        });

        foreach (Notifications::leadRecipients() as $to) {
            Mail::to($to)->queue(new ContactMessageReceived($message));
        }

        RateLimiter::attempt(
            'inquiry-confirmation:'.sha1(mb_strtolower($message->email)),
            self::CONFIRMATIONS_PER_DAY,
            fn () => Mail::to($message->email, $message->name)->queue(new InquiryConfirmation($message)),
            86400,
        );

        return $back;
    }

    /**
     * 存到私有磁盘 inquiries/{询盘 id}/随机名.扩展名；扩展名按文件内容判断。
     */
    private function storeAttachment(ContactMessage $message, UploadedFile $file): void
    {
        $extension = $file->guessExtension() ?: 'bin';
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', (string) $file->getClientOriginalName())));
        $path = $file->storeAs($message->attachmentDirectory(), Str::random(40).'.'.$extension, ContactMessage::ATTACHMENT_DISK);

        $message->attachments()->create([
            'original_name' => Str::limit($name !== '' ? $name : 'attachment.'.$extension, 190, ''),
            'path' => $path,
            'mime' => $file->getMimeType(),
            'size' => (int) $file->getSize(),
        ]);
    }
}
