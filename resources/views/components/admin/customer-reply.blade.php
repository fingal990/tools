{{--
    询盘和报价单详情页的「回复客户」卡片，放在跟进记录上面，只给有这条线索编辑权限的管理员输出。
    <x-admin.customer-reply :action="route('admin.contact-messages.reply', $contactMessage)" :email="$contactMessage->email" :name="$contactMessage->name"
                            :templates="$replyTemplates" :subject="$replySubject" :delivers="$mailDelivers" />
    action      提交地址（CustomerReplyController），字段 channel / subject / body
    email/name  客户（收件人）
    templates   ReplyComposer::templates()：启用的模板，占位符已经换好；选一个时 Alpine 填进主题和正文（components/customer-reply.js）
    subject     不选模板时的主题
    delivers    MailDiagnostics::mailer()['delivers']。false 时上方黄色提示，没有「发送」，换成「复制内容 / 用我的邮箱打开 / 我已回复」；true 时「发送」下面还有「我已用其他方式回复」小链接（发送失败后用别的办法回复了）
    「发送」前，正文或主题里还留着所选模板的方括号待填内容（例如 [number]）时先确认。
    发送失败（session reply_error）时显示原因，主题和正文用 old() 留在框里。
--}}
@use('App\Models\ReplyTemplate')
@props(['action', 'email', 'name' => null, 'templates' => [], 'subject' => '', 'delivers' => true])
@php
    $admin = auth('admin')->user();
    $state = [
        'templates' => $templates,
        'subject' => (string) old('subject', $subject),
        'body' => (string) old('body', ''),
        'email' => $email,
    ];
@endphp
<x-admin.card id="customer-reply" title="回复客户" data-customer-reply class="scroll-mt-6"
              :description="$delivers ? '点「发送」马上发到客户邮箱，发送成功后记在跟进记录里。' : '用自己的邮箱发给客户以后，点「我已回复」记在跟进记录里。'">
    @if ($admin->can('viewAny', ReplyTemplate::class))
        <x-slot:actions>
            <a href="{{ route('admin.reply-templates.index') }}" class="text-[12px] font-bold text-sky-700 hover:underline">管理模板</a>
        </x-slot:actions>
    @endif
    <div x-data="adminCustomerReply(@js($state))" @pageshow.window="submitting = false">
        @unless ($delivers)
            <div role="alert" class="mb-5 flex gap-2.5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-[13px] leading-relaxed text-amber-800" data-mail-not-delivered>
                <x-admin.icon name="warn" class="mt-0.5 h-4 w-4 shrink-0 text-amber-500" />
                <p>发信服务器还没配好，邮件发不出去。请联系技术人员；现在可以复制内容，用自己的邮箱回复。</p>
            </div>
        @endunless
        @if (session('reply_error'))
            <p role="alert" class="mb-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-[13px] break-words text-rose-700">{{ session('reply_error') }}</p>
        @endif
        <form method="POST" action="{{ $action }}" x-ref="form" @submit="send($event)" class="space-y-4">
            @csrf
            <input type="hidden" name="channel" value="email" x-ref="channel">
            <p class="text-[13px] text-slate-500">收件人：<span class="font-semibold break-words text-slate-800">{{ $name ? $name.' <'.$email.'>' : $email }}</span></p>
            @if ($templates !== [])
                <x-admin.field label="选择模板" for="reply-template" hint="选好后主题和正文自动填好，可以再修改。">
                    <select id="reply-template" class="adm-input" x-model="templateId" @change="pick()">
                        <option value="">不用模板，自己写</option>
                        @foreach ($templates as $template)
                            <option value="{{ $template['id'] }}">{{ $template['name'] }}</option>
                        @endforeach
                    </select>
                </x-admin.field>
            @endif
            <x-admin.input name="subject" label="邮件主题" :value="$state['subject']" required maxlength="255" x-model="subject" />
            <x-admin.textarea name="body" label="正文" :value="$state['body']" required rows="10" maxlength="10000" x-model="body" x-ref="body"
                              placeholder="Dear …"
                              hint="写英文纯文本，空一行分段。邮件最后会自动加上你的名字、店铺名称和联系方式。" />
            @if ($delivers)
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
                    <p class="min-w-0 flex-1 text-[12px] text-slate-500">客户看到的发件人是「{{ config('app.name') }}」，点回复时回到你的邮箱 {{ $admin->email }}。</p>
                    <button type="submit" class="adm-btn adm-btn-primary" data-reply-send :disabled="submitting">
                        <x-admin.icon name="mail" class="h-4 w-4" /> <span x-text="submitting ? '正在发送…' : '发送'">发送</span>
                    </button>
                </div>
                {{-- 发送失败后用自己的邮箱发了，或者打电话 / WhatsApp 回复了：写一句回复内容，点这里记下来（channel=external，不发邮件） --}}
                <p class="text-[12px] leading-relaxed text-slate-500">
                    发送失败、或者已经打电话 / 发 WhatsApp 回复了？在上面写下回复内容，再点
                    <button type="button" class="font-semibold text-sky-700 hover:underline" data-reply-external @click="markReplied()" :disabled="submitting">我已用其他方式回复（电话、WhatsApp 或其他邮箱）</button>，记在跟进记录里，不发邮件。
                </p>
            @else
                <div class="space-y-3 border-t border-slate-100 pt-4">
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="adm-btn adm-btn-secondary" @click="copy()"><x-admin.icon name="copy" class="h-4 w-4" /> 复制内容</button>
                        <a href="mailto:{{ $email }}" :href="mailto" class="adm-btn adm-btn-secondary"><x-admin.icon name="external" class="h-4 w-4" /> 用我的邮箱打开</a>
                        <button type="button" class="adm-btn adm-btn-primary" @click="markReplied()" :disabled="submitting"><x-admin.icon name="check" class="h-4 w-4" /> 我已回复</button>
                    </div>
                    <p x-show="truncated" x-cloak class="rounded-lg bg-amber-50 px-3 py-2 text-[12px] text-amber-800">正文太长，「用我的邮箱打开」只带了前面一部分。请先点「复制内容」，在邮件里把正文换成完整的内容。</p>
                    <p class="text-[12px] text-slate-500">「复制内容」复制正文；「用我的邮箱打开」用电脑上的邮件程序新建一封发给 {{ $email }} 的邮件，主题和正文已经填好。用自己的邮箱发出以后，点「我已回复」记下来。</p>
                </div>
            @endif
        </form>
    </div>
</x-admin.card>
