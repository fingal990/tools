<?php

namespace App\Services\Inquiries;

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
 * 询盘跟进：改状态、指派负责人、写备注。每个变化记一条跟进记录，更新「最后跟进」时间；
 * 指派给别人时发邮件提醒负责人（指派给自己不发）。
 */
final class InquiryFollowUp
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
    public function apply(ContactMessage $inquiry, Admin $by, ?InquiryStatus $status, int|null|false $assigneeId, ?string $note): array
    {
        $changes = [];
        $notify = null;

        DB::transaction(function () use ($inquiry, $by, $status, $assigneeId, $note, &$changes, &$notify): void {
            if ($status !== null && $status !== $inquiry->status) {
                $inquiry->notes()->create([
                    'admin_id' => $by->id,
                    'type' => InquiryNote::TYPE_STATUS,
                    'meta' => ['from' => $inquiry->status->value, 'to' => $status->value],
                ]);
                $changes[] = "状态改为「{$status->label()}」";
                $inquiry->status = $status;
            }

            if ($assigneeId !== false && $assigneeId !== $inquiry->assigned_admin_id) {
                $assignee = $assigneeId ? Admin::query()->find($assigneeId) : null;
                $inquiry->notes()->create([
                    'admin_id' => $by->id,
                    'type' => InquiryNote::TYPE_ASSIGN,
                    'meta' => ['from' => $inquiry->assigned_admin_id, 'to' => $assignee?->id, 'name' => $assignee?->name],
                ]);
                $changes[] = $assignee ? "指派给 {$assignee->name}" : '取消了负责人';
                $inquiry->assigned_admin_id = $assignee?->id;
                $notify = $assignee && $assignee->id !== $by->id ? $assignee : null;
            }

            if (filled($note)) {
                $inquiry->notes()->create(['admin_id' => $by->id, 'type' => InquiryNote::TYPE_NOTE, 'body' => trim((string) $note)]);
                $changes[] = '添加了跟进备注';
            }

            if ($changes !== []) {
                $inquiry->last_activity_at = now();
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

        return match ($note->type) {
            InquiryNote::TYPE_STATUS => '状态：'.(InquiryStatus::tryFrom((string) ($meta['from'] ?? ''))?->label() ?? '—').' → '.(InquiryStatus::tryFrom((string) ($meta['to'] ?? ''))?->label() ?? '—'),
            InquiryNote::TYPE_ASSIGN => filled($meta['to'] ?? null) ? '指派给 '.($meta['name'] ?? '#'.$meta['to']) : '取消了负责人',
            default => (string) $note->body,
        };
    }
}
