<?php

namespace App\Services\Sales;

use App\Enums\AdminPermission;
use App\Models\Admin;
use App\Models\ContactMessage;
use App\Models\Quote;
use Illuminate\Support\Facades\DB;

/**
 * 新线索轮流分配。候选人：启用的、打开了「接收新线索」、没有暂停接单、能编辑这类线索的员工
 * （询盘 contact_messages.update，报价单 quotes.update）。轮到上次分到线索最早的人（从没分到过的最先，再按账号 id），
 * 记下这次分配时间；没有候选人时不分配，线索留在「未分配」。
 * 在事务里锁住候选人的行，同时进来的两条线索不会分给同一个人。
 */
final class LeadAssigner
{
    public function __construct(private readonly FollowUp $followUp) {}

    public function assign(ContactMessage|Quote $lead): ?Admin
    {
        $permission = $lead instanceof Quote ? AdminPermission::QuotesUpdate : AdminPermission::ContactMessagesUpdate;

        return DB::transaction(function () use ($lead, $permission): ?Admin {
            $admin = Admin::query()
                ->where('is_active', true)
                ->where('receives_leads', true)
                ->where('leads_paused', false)
                ->orderByRaw('last_lead_assigned_at is not null')
                ->orderBy('last_lead_assigned_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->with('role')
                ->get()
                ->first(fn (Admin $candidate) => $candidate->hasPermission($permission));

            if ($admin === null) {
                return null;
            }

            // 存到微秒：同一秒里连续进来的线索也按顺序轮下去
            $now = now();
            DB::table('admins')->where('id', $admin->id)->update(['last_lead_assigned_at' => $now->format('Y-m-d H:i:s.u')]);
            $admin->last_lead_assigned_at = $now;
            $admin->syncOriginalAttribute('last_lead_assigned_at');

            $this->followUp->apply($lead, null, null, $admin->id, null);

            return $admin;
        });
    }
}
