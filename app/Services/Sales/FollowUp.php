<?php

namespace App\Services\Sales;

use App\Enums\AdminPermission;
use App\Enums\InquiryStatus;
use App\Mail\InquiryAssigned;
use App\Models\Admin;
use App\Models\ContactMessage;
use App\Models\InquiryNote;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * 跟进线索：改状态、指派负责人、写备注。每个变化记一条跟进记录，更新「最后跟进」时间；
 * 指派给别人时发邮件提醒负责人（指派给自己不发）。
 * 没有操作人（$by = null）是系统操作：新线索轮流分配（LeadAssigner）记成 auto_assign，
 * 照样发邮件提醒负责人，但不算跟进，不更新「最后跟进」时间。
 */
final class FollowUp
{
    /**
     * 可以指派的管理员：启用的、能查看询盘的。
     *
     * @return Collection<int, Admin>
     */
    public static function assignees(): Collection
    {
        return Admin::query()->where('is_active', true)->with('role')->orderBy('name')->get()
            ->filter(fn (Admin $admin) => $admin->hasPermission(AdminPermission::ContactMessagesView))
            ->values();
    }

    /**
     * @param  int|null|false  $assigneeId  false = 不改负责人
     * @return list<string> 改了什么（给提示用）
     */
    public function apply(ContactMessage $inquiry, ?Admin $by, ?InquiryStatus $status, int|null|false $assigneeId, ?string $note): array
    {
        $changes = [];
        $notify = null;

        DB::transaction(function () use ($inquiry, $by, $status, $assigneeId, $note, &$changes, &$notify): void {
            if ($status !== null && $status !== $inquiry->status) {
                $inquiry->notes()->create([
                    'admin_id' => $by?->id,
                    'type' => InquiryNote::TYPE_STATUS,
                    'meta' => ['from' => $inquiry->status->value, 'to' => $status->value],
                ]);
                $changes[] = "状态改为「{$status->label()}」";
                $inquiry->status = $status;
            }

            if ($assigneeId !== false && $assigneeId !== $inquiry->assigned_admin_id) {
                $assignee = $assigneeId ? Admin::query()->find($assigneeId) : null;
                $automatic = $by === null && $assignee !== null;
                $inquiry->notes()->create([
                    'admin_id' => $by?->id,
                    'type' => $automatic ? InquiryNote::TYPE_AUTO_ASSIGN : InquiryNote::TYPE_ASSIGN,
                    'meta' => ['from' => $inquiry->assigned_admin_id, 'to' => $assignee?->id, 'name' => $assignee?->name],
                ]);
                $changes[] = match (true) {
                    $assignee === null => '取消了负责人',
                    $automatic => "系统自动分配给 {$assignee->name}",
                    default => "指派给 {$assignee->name}",
                };
                $inquiry->assigned_admin_id = $assignee?->id;
                $notify = $assignee && $assignee->id !== $by?->id ? $assignee : null;
            }

            if (filled($note)) {
                $inquiry->notes()->create(['admin_id' => $by?->id, 'type' => InquiryNote::TYPE_NOTE, 'body' => trim((string) $note)]);
                $changes[] = '添加了跟进备注';
            }

            if ($changes !== []) {
                if ($by !== null) {
                    $inquiry->last_activity_at = now();
                }
                $inquiry->save();
            }
        });

        if ($notify) {
            Mail::to($notify)->queue(new InquiryAssigned($inquiry, $by));
        }

        return $changes;
    }

    /**
     * 跟进记录的一行说明。
     */
    public static function describe(InquiryNote $note): string
    {
        $meta = $note->meta ?? [];
        $assigneeName = $meta['name'] ?? '#'.($meta['to'] ?? '');

        return match ($note->type) {
            InquiryNote::TYPE_STATUS => '状态：'.(InquiryStatus::tryFrom((string) ($meta['from'] ?? ''))?->label() ?? '—').' → '.(InquiryStatus::tryFrom((string) ($meta['to'] ?? ''))?->label() ?? '—'),
            InquiryNote::TYPE_ASSIGN => filled($meta['to'] ?? null) ? '指派给 '.$assigneeName : '取消了负责人',
            InquiryNote::TYPE_AUTO_ASSIGN => '系统自动分配给 '.$assigneeName,
            default => (string) $note->body,
        };
    }

    /**
     * 时间线上显示的操作人：管理员姓名；系统分配显示「系统」。
     */
    public static function actor(InquiryNote $note): string
    {
        return $note->admin?->name ?? ($note->type === InquiryNote::TYPE_AUTO_ASSIGN ? '系统' : '已删除的管理员');
    }
}
