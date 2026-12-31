<?php

namespace App\Services\Sales;

use App\Enums\AdminPermission;
use App\Enums\InquiryStatus;
use App\Enums\QuoteStatus;
use App\Mail\InquiryAssigned;
use App\Mail\QuoteAssigned;
use App\Models\Admin;
use App\Models\ContactMessage;
use App\Models\FollowUpNote;
use App\Models\Quote;
use App\Models\QuoteNote;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * 跟进线索（询盘和报价单）：改状态、指派负责人、写备注。每个变化记一条跟进记录，更新「最后跟进」时间；
 * 指派给别人时发邮件提醒负责人（询盘 InquiryAssigned，报价单 QuoteAssigned；指派给自己不发）。
 * 没有操作人（$by = null）是系统操作：新线索轮流分配（LeadAssigner）记成 auto_assign，
 * 照样发邮件提醒负责人，但不算跟进，不更新「最后跟进」时间。
 * 回复了客户（reply()）记一条 reply，第一次回复记首次回复时间，新线索的状态往前走一步。
 */
final class FollowUp
{
    /**
     * 可以指派的管理员：启用的、能查看这类线索的（询盘 contact_messages.view，报价单 quotes.view）。
     *
     * @param  class-string<ContactMessage|Quote>  $lead
     * @return Collection<int, Admin>
     */
    public static function assignees(string $lead): Collection
    {
        $permission = $lead === Quote::class ? AdminPermission::QuotesView : AdminPermission::ContactMessagesView;

        return Admin::query()->where('is_active', true)->with('role')->orderBy('name')->get()
            ->filter(fn (Admin $admin) => $admin->hasPermission($permission))
            ->values();
    }

    /**
     * @param  InquiryStatus|QuoteStatus|null  $status  询盘用 InquiryStatus，报价单用 QuoteStatus
     * @param  int|null|false  $assigneeId  false = 不改负责人
     * @return list<string> 改了什么（给提示用）
     */
    public function apply(ContactMessage|Quote $lead, ?Admin $by, InquiryStatus|QuoteStatus|null $status, int|null|false $assigneeId, ?string $note): array
    {
        $changes = [];
        $notify = null;

        DB::transaction(function () use ($lead, $by, $status, $assigneeId, $note, &$changes, &$notify): void {
            if ($status !== null && $status !== $lead->status) {
                $this->changeStatus($lead, $by, $status);
                $changes[] = "状态改为「{$status->label()}」";
            }

            if ($assigneeId !== false && $assigneeId !== $lead->assigned_admin_id) {
                $assignee = $assigneeId ? Admin::query()->find($assigneeId) : null;
                $automatic = $by === null && $assignee !== null;
                $lead->notes()->create([
                    'admin_id' => $by?->id,
                    'type' => $automatic ? FollowUpNote::TYPE_AUTO_ASSIGN : FollowUpNote::TYPE_ASSIGN,
                    'meta' => ['from' => $lead->assigned_admin_id, 'to' => $assignee?->id, 'name' => $assignee?->name],
                ]);
                $changes[] = match (true) {
                    $assignee === null => '取消了负责人',
                    $automatic => "系统自动分配给 {$assignee->name}",
                    default => "指派给 {$assignee->name}",
                };
                $lead->assigned_admin_id = $assignee?->id;
                $notify = $assignee && $assignee->id !== $by?->id ? $assignee : null;
            }

            if (filled($note)) {
                $lead->notes()->create(['admin_id' => $by?->id, 'type' => FollowUpNote::TYPE_NOTE, 'body' => trim((string) $note)]);
                $changes[] = '添加了跟进备注';
            }

            if ($changes !== []) {
                if ($by !== null) {
                    $lead->last_activity_at = now();
                }
                $lead->save();
            }
        });

        if ($notify) {
            Mail::to($notify)->queue($lead instanceof Quote ? new QuoteAssigned($lead, $by) : new InquiryAssigned($lead, $by));
        }

        return $changes;
    }

    /**
     * 记下一次回复客户：调用前邮件已经发出（$channel = email），或管理员说已用自己的邮箱发出（external）。
     * 写 reply 记录；第一次回复时记首次回复时间；更新最后跟进时间；还是新线索时状态改成询盘「跟进中」/ 报价单「已联系」（记一条状态记录）。
     */
    public function reply(ContactMessage|Quote $lead, Admin $by, string $subject, string $body, string $channel): void
    {
        DB::transaction(function () use ($lead, $by, $subject, $body, $channel): void {
            $next = match (true) {
                $lead instanceof Quote => $lead->status === QuoteStatus::Submitted ? QuoteStatus::Contacted : null,
                default => $lead->status === InquiryStatus::New ? InquiryStatus::Following : null,
            };
            if ($next !== null) {
                $this->changeStatus($lead, $by, $next);
            }
            // 状态记录在前，回复排在时间线最上面
            $lead->notes()->create([
                'admin_id' => $by->id,
                'type' => FollowUpNote::TYPE_REPLY,
                'body' => $body,
                'meta' => ['subject' => $subject, 'recipient' => (string) $lead->email, 'channel' => $channel],
            ]);
            $lead->first_responded_at ??= now();
            $lead->last_activity_at = now();
            $lead->save();
        });
    }

    private function changeStatus(ContactMessage|Quote $lead, ?Admin $by, InquiryStatus|QuoteStatus $status): void
    {
        $lead->notes()->create([
            'admin_id' => $by?->id,
            'type' => FollowUpNote::TYPE_STATUS,
            'meta' => ['from' => $lead->status->value, 'to' => $status->value],
        ]);
        $lead->status = $status;
    }

    /**
     * 跟进记录的一行说明。回复写成「Ada 回复了客户：主题」，正文在时间线里展开看。
     */
    public static function describe(FollowUpNote $note): string
    {
        $meta = $note->meta ?? [];
        $assigneeName = $meta['name'] ?? '#'.($meta['to'] ?? '');
        $statuses = $note instanceof QuoteNote ? QuoteStatus::class : InquiryStatus::class;
        $statusLabel = fn (string $key): string => $statuses::tryFrom((string) ($meta[$key] ?? ''))?->label() ?? '—';

        return match ($note->type) {
            FollowUpNote::TYPE_STATUS => '状态：'.$statusLabel('from').' → '.$statusLabel('to'),
            FollowUpNote::TYPE_ASSIGN => filled($meta['to'] ?? null) ? '指派给 '.$assigneeName : '取消了负责人',
            FollowUpNote::TYPE_AUTO_ASSIGN => '系统自动分配给 '.$assigneeName,
            FollowUpNote::TYPE_REPLY => self::actor($note)
                .(($meta['channel'] ?? null) === FollowUpNote::CHANNEL_EXTERNAL ? ' 用其他邮箱回复了客户：' : ' 回复了客户：')
                .($meta['subject'] ?? ''),
            default => (string) $note->body,
        };
    }

    /**
     * 时间线上显示的操作人：管理员姓名；系统分配显示「系统」，升级前的内部备注显示「旧内部备注」。
     */
    public static function actor(FollowUpNote $note): string
    {
        return $note->admin?->name ?? match (true) {
            $note->type === FollowUpNote::TYPE_AUTO_ASSIGN => '系统',
            $note instanceof QuoteNote && $note->isLegacy() => '旧内部备注',
            default => '已删除的管理员',
        };
    }
}
