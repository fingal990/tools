<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\ReplyTemplateRequest;
use App\Models\ReplyTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * 设置 → 回复模板：「回复客户」框里可选的英文邮件模板。权限跟店铺设置共用（ReplyTemplatePolicy）。
 */
class ReplyTemplateController extends AdminController
{
    public function index(): View
    {
        $this->authorize('viewAny', ReplyTemplate::class);

        return view('admin.reply-templates.index', ['templates' => ReplyTemplate::query()->ordered()->get()]);
    }

    public function create(): View
    {
        $this->authorize('create', ReplyTemplate::class);

        return view('admin.reply-templates.form', ['template' => new ReplyTemplate(['is_active' => true, 'sort' => ReplyTemplate::nextSort()])]);
    }

    public function store(ReplyTemplateRequest $request): RedirectResponse
    {
        $this->authorize('create', ReplyTemplate::class);
        ReplyTemplate::query()->create($request->templateData());

        return redirect()->route('admin.reply-templates.index')->with('success', '回复模板已添加。');
    }

    public function edit(ReplyTemplate $replyTemplate): View
    {
        $this->authorize('view', $replyTemplate);

        return view('admin.reply-templates.form', ['template' => $replyTemplate]);
    }

    public function update(ReplyTemplateRequest $request, ReplyTemplate $replyTemplate): RedirectResponse
    {
        $this->authorize('update', $replyTemplate);
        $replyTemplate->update($request->templateData());

        return redirect()->route('admin.reply-templates.index')->with('success', '回复模板已保存。');
    }

    public function destroy(ReplyTemplate $replyTemplate): RedirectResponse
    {
        $this->authorize('delete', $replyTemplate);
        $replyTemplate->delete();

        return redirect()->route('admin.reply-templates.index')->with('success', '回复模板已删除。');
    }
}
