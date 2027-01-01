@use('App\Models\ReplyTemplate')
@php
    $editing = $template->exists;
    $readonly = $template->exists && ! auth('admin')->user()->can('update', $template);
    $canDelete = $editing && auth('admin')->user()->can('delete', $template);
@endphp
<x-layouts.admin :title="$editing ? '编辑回复模板' : '新增回复模板'">
    <x-admin.edit-page :title="$editing ? '编辑回复模板：'.$template->name : '新增回复模板'"
                       description="业务员在询盘和报价单详情页「回复客户」时选这个模板，主题和正文自动填好，发送前还能修改。"
                       :back="route('admin.reply-templates.index')"
                       :action="$editing ? route('admin.reply-templates.update', $template) : route('admin.reply-templates.store')"
                       :method="$editing ? 'PUT' : 'POST'" :editing="$editing" :readonly="$readonly"
                       :submit="$editing ? '保存修改' : '添加模板'"
                       :status="$editing ? ($template->is_active ? '启用' : '已停用') : null"
                       :status-color="$editing ? ($template->is_active ? 'emerald' : 'slate') : null"
                       :delete-form="$canDelete ? 'delete-reply-template' : null" delete-label="删除模板">
        <x-admin.form-section icon="chat" title="模板内容" en="Template" required
                              description="主题和正文用英文写，客户收到的就是这些文字。可以用「占位符」里列出的词，填进回复框时换成这位客户的信息。">
            <div class="space-y-5">
                <x-admin.input name="name" label="模板名称" en="Template Name" :value="$template->name" required maxlength="100" placeholder="感谢询盘"
                               hint="只在后台显示，回复客户时按这个名字选模板。" />
                <x-admin.input name="subject" label="邮件主题" en="Subject" :value="$template->subject" required maxlength="255" placeholder="Thank you for your inquiry - {store_name}" />
                <x-admin.textarea name="body" label="正文" en="Message" :value="$template->body" required rows="16" maxlength="10000" class="font-mono text-[13px] leading-relaxed"
                                  hint="纯文本，空一行分段。每次要按客户改的地方用方括号标出，例如 [unit price]；业务员没改就点「发送」时会先提醒。不用写签名：邮件最后会自动加上发送人的名字、店铺名称、邮箱、电话和网址，所以写到「Best regards,」就可以。" />
            </div>
        </x-admin.form-section>
        <x-slot:publish>
            <x-admin.switch name="is_active" label="启用" en="Active" :checked="(bool) $template->is_active" hint="停用后，回复客户时不再出现这个模板。" />
            <x-admin.sort-input name="sort" label="排序" en="Sort Order" :value="$template->sort" :max="65535" hint="数字小的排在模板下拉框前面。" />
        </x-slot:publish>
        <x-slot:aside>
            <x-admin.side-card title="占位符" :badge="count(ReplyTemplate::PLACEHOLDERS).' 个'">
                <p>写在主题或正文里，填进回复框时自动换成这位客户的信息。点一下复制。</p>
                <ul class="mt-3 space-y-2.5">
                    @foreach (ReplyTemplate::PLACEHOLDERS as $placeholder => $meaning)
                        <li>
                            <button type="button" @click="$copy(@js($placeholder), '已复制占位符')" title="复制"
                                    class="inline-flex items-center gap-1.5 rounded-md bg-slate-100 px-2 py-0.5 font-mono text-[12px] font-bold text-slate-800 transition hover:bg-sky-50 hover:text-sky-700">
                                {{ $placeholder }} <x-admin.icon name="copy" class="h-3 w-3 text-slate-400" />
                            </button>
                            <p class="mt-1 text-[12px] text-slate-500">{{ $meaning }}</p>
                        </li>
                    @endforeach
                </ul>
            </x-admin.side-card>
        </x-slot:aside>
    </x-admin.edit-page>
    @if ($canDelete)
        <x-admin.delete-form id="delete-reply-template" :action="route('admin.reply-templates.destroy', $template)" title="删除模板"
                             :message="'删除「'.$template->name.'」后，回复客户时不能再选它。已经发出的回复不受影响。'" />
    @endif
</x-layouts.admin>
