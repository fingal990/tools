<?php

namespace App\Http\Controllers\Admin;

use App\Enums\InquiryStatus;
use App\Http\Controllers\Admin\Concerns\ListsLeadsByAssignee;
use App\Models\ContactMessage;
use App\Models\InquiryAttachment;
use App\Models\InquiryNote;
use App\Models\Order;
use App\Models\Product;
use App\Services\Sales\FollowUp;
use App\Services\Sales\ReplyComposer;
use App\Support\Admin\ListQuery;
use App\Support\Admin\MailDiagnostics;
use App\Support\Csv;
use App\Support\Sales\CustomerTimeline;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 询盘管理（联系我们页留言、商品页询盘、悬浮客服邮件）：按状态跟进、指派负责人、写跟进记录、下载附件、导出。
 * 负责人范围（我的 / 全部 / 未分配）和批量指派见 ListsLeadsByAssignee。
 */
class ContactMessageController extends AdminController
{
    use ListsLeadsByAssignee;

    public function index(Request $request): View
    {
        $this->authorize('viewAny', ContactMessage::class);

        $scope = $this->scope($request);
        $list = $this->filtered($request);
        // 状态标签的数量只算当前负责人范围，负责人标签的数量只算当前状态
        $counts = $this->scoped(ContactMessage::query(), $scope)->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $status = InquiryStatus::tryFrom((string) $request->query('status'));
        $scopeCounts = $this->scopeCounts(ContactMessage::query()->when($status, fn (Builder $q) => $q->where('status', $status)));

        return view('admin.contact-messages.index', [
            'messages' => $list->paginate(),
            'sort' => [$list->sortKey(), $list->sortDirection()],
            'scope' => $scope,
            'defaultScope' => $this->defaultScope(),
            'counts' => ['all' => (int) $counts->sum(), ...collect(InquiryStatus::cases())->mapWithKeys(fn (InquiryStatus $s) => [$s->value => (int) $counts->get($s->value, 0)])->all()],
            'scopeCounts' => $scopeCounts,
            'assignees' => FollowUp::assignees(ContactMessage::class),
            'filterProduct' => $request->filled('product') ? Product::query()->find((int) $request->query('product')) : null,
        ]);
    }

    /**
     * 按当前筛选导出 CSV（Excel 可直接打开）。
     */
    public function export(Request $request): StreamedResponse
    {
        $this->authorize('export', ContactMessage::class);

        $query = $this->filtered($request)->query()->with(['product', 'assignee'])
            ->withCount(['notes as follow_ups' => fn (Builder $q) => $q->where('type', InquiryNote::TYPE_NOTE)]);
        $countries = config('countries');

        return response()->streamDownload(function () use ($query, $countries): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['提交时间', '来源', '状态', '负责人', '跟进次数', '最后跟进', '姓名', '邮箱', '公司', 'WhatsApp/电话', '国家/地区', '询问商品', '需求数量', '屏幕尺寸', '应用场景', '期望交期', '订单号', '留言'], escape: '');

            $query->chunk(500, function ($messages) use ($out, $countries): void {
                foreach ($messages as $message) {
                    Csv::write($out, [
                        $message->created_at?->format('Y-m-d H:i'),
                        $message->sourceLabel(),
                        $message->status->label(),
                        $message->assignee?->name,
                        (int) $message->follow_ups,
                        $message->last_activity_at?->format('Y-m-d H:i'),
                        $message->name,
                        $message->email,
                        $message->company,
                        $message->phone,
                        $message->country ? ($countries[$message->country] ?? $message->country) : '',
                        $message->product ? $message->product->name.($message->product->sku ? " ({$message->product->sku})" : '') : '',
                        $message->quantity,
                        $message->screen_size,
                        $message->application,
                        $message->expected_lead_time,
                        $message->order_number,
                        $message->message,
                    ]);
                }
            });

            fclose($out);
        }, 'inquiries-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function show(ContactMessage $contactMessage, ReplyComposer $composer, MailDiagnostics $diagnostics): View
    {
        $this->authorize('view', $contactMessage);
        $contactMessage->load(['product', 'assignee', 'attachments', 'notes.admin']);

        $order = $this->matchingOrder($contactMessage);
        $admin = $this->admin();

        return view('admin.contact-messages.show', [
            'contactMessage' => $contactMessage,
            'order' => $order && $admin->can('view', $order) ? $order : null,
            'assignees' => FollowUp::assignees(ContactMessage::class),
            'records' => CustomerTimeline::linkFor(null, $contactMessage->email),
            // 「回复客户」卡片：只给能编辑这条询盘的人
            'reply' => $admin->can('update', $contactMessage) ? [
                'templates' => $composer->templates($contactMessage, $admin),
                'subject' => $composer->defaultSubject($contactMessage),
                'delivers' => $diagnostics->mailer()['delivers'],
            ] : null,
        ]);
    }

    /**
     * 跟进：改状态、负责人，写备注（都可以单独提交）。
     */
    public function update(Request $request, ContactMessage $contactMessage, FollowUp $followUp): RedirectResponse
    {
        $this->authorize('update', $contactMessage);

        $data = $request->validate([
            'status' => ['sometimes', 'required', Rule::enum(InquiryStatus::class)],
            'assigned_admin_id' => ['sometimes', 'nullable', 'integer', Rule::in(FollowUp::assignees(ContactMessage::class)->modelKeys())],
            'note' => ['nullable', 'string', 'max:5000'],
        ], ['assigned_admin_id.in' => '只能指派给能查看询盘的启用管理员。'], ['status' => '状态', 'assigned_admin_id' => '负责人', 'note' => '跟进备注']);

        $changes = $followUp->apply(
            $contactMessage,
            $this->admin(),
            isset($data['status']) ? InquiryStatus::from($data['status']) : null,
            array_key_exists('assigned_admin_id', $data) ? ($data['assigned_admin_id'] === null ? null : (int) $data['assigned_admin_id']) : false,
            $data['note'] ?? null,
        );

        return back()->with('success', $changes === [] ? '没有修改。' : '已保存：'.implode('、', $changes).'。');
    }

    /**
     * 列表里批量改状态。
     */
    public function bulkStatus(Request $request, FollowUp $followUp): RedirectResponse
    {
        $this->authorize('update', ContactMessage::class);

        $data = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer'],
            'status' => ['required', Rule::enum(InquiryStatus::class)],
        ]);
        $status = InquiryStatus::from($data['status']);

        $changed = 0;

        foreach (ContactMessage::query()->whereKey($data['ids'])->get() as $message) {
            $changed += $followUp->apply($message, $this->admin(), $status, false, null) === [] ? 0 : 1;
        }

        return back()->with('success', "已把 {$changed} 条询盘改为「{$status->label()}」。");
    }

    /**
     * 列表里批量指派负责人（assignee = 管理员 id，none = 取消负责人）。每条都记指派记录，指派给别人时发邮件提醒。
     */
    public function bulkAssign(Request $request, FollowUp $followUp): RedirectResponse
    {
        return $this->assignInBulk($request, $followUp, ContactMessage::class, '询盘', '条');
    }

    /**
     * 下载顾客上传的附件（私有磁盘）。
     */
    public function attachment(ContactMessage $contactMessage, InquiryAttachment $attachment): StreamedResponse
    {
        $this->authorize('view', $contactMessage);
        abort_unless($attachment->contact_message_id === $contactMessage->id, 404);

        $disk = Storage::disk(ContactMessage::ATTACHMENT_DISK);
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->download($attachment->path, $attachment->original_name);
    }

    public function destroy(ContactMessage $contactMessage): RedirectResponse
    {
        $this->authorize('delete', $contactMessage);

        $contactMessage->delete();

        return redirect()->route('admin.contact-messages.index')->with('success', '询盘已删除。');
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $this->authorize('deleteAny', ContactMessage::class);
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];

        // 逐条删除：模型事件会删掉附件文件
        $messages = ContactMessage::query()->whereKey($ids)->get();
        $messages->each->delete();

        return redirect()->route('admin.contact-messages.index')->with('success', "已删除 {$messages->count()} 条询盘。");
    }

    /**
     * 每条询盘都是线索，没有负责人的都进「未分配」。
     *
     * @param  Builder<ContactMessage>  $query
     * @return Builder<ContactMessage>
     */
    private function leadsOnly(Builder $query): Builder
    {
        return $query;
    }

    private function filtered(Request $request): ListQuery
    {
        return ListQuery::for($this->scoped(ContactMessage::query()->with(['product', 'assignee']), $this->scope($request)), $request)
            ->search(['name', 'email', 'company', 'phone', 'message', 'order_number'])
            ->filter('status', fn (Builder $q, mixed $v) => InquiryStatus::tryFrom((string) $v) ? $q->where('status', $v) : null)
            ->filter('source', fn (Builder $q, mixed $v) => array_key_exists((string) $v, ContactMessage::SOURCES) ? $q->where('source', $v) : null)
            ->filter('product', fn (Builder $q, mixed $v) => is_numeric($v) ? $q->where('product_id', (int) $v) : null)
            ->sorts(['created' => 'created_at', 'name' => 'name', 'activity' => 'last_activity_at'], default: 'created', defaultDirection: 'desc');
    }

    /**
     * 顾客填的订单号（可能带 #）对应的订单，并且邮箱一致时才算匹配。
     */
    private function matchingOrder(ContactMessage $message): ?Order
    {
        $number = ltrim(trim((string) $message->order_number), '#');

        if ($number === '' || ! ctype_digit($number)) {
            return null;
        }

        return Order::query()->where('number', $number)->whereRaw('lower(email) = ?', [mb_strtolower($message->email)])->first();
    }
}
