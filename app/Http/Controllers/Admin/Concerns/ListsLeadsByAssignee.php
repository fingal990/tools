<?php

namespace App\Http\Controllers\Admin\Concerns;

use App\Models\Admin;
use App\Models\ContactMessage;
use App\Models\Quote;
use App\Services\Sales\FollowUp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * 询盘和报价单列表共用：负责人范围和批量指派（用在 AdminController 的子类里）。
 * 范围 ?assignee=mine（我的）/ all（全部）/ none（未分配）/ 管理员 id；没带参数（或看不懂）时，
 * 打开了「接收新线索」的人默认看「我的」，其他人看「全部」。
 * 「未分配」只放还在等人跟进的线索，哪些记录算线索由使用的控制器在 leadsOnly() 里决定。
 */
trait ListsLeadsByAssignee
{
    /**
     * 列表上方的负责人范围标签。
     */
    public const SCOPES = ['mine' => '我的', 'all' => '全部', 'none' => '未分配'];

    private function scope(Request $request): string
    {
        $value = $request->query('assignee');
        $value = is_string($value) ? $value : '';

        return array_key_exists($value, self::SCOPES) || ctype_digit($value) ? $value : $this->defaultScope();
    }

    private function defaultScope(): string
    {
        return $this->admin()->receives_leads ? 'mine' : 'all';
    }

    /**
     * 只留下算作线索的记录（「未分配」用）。
     *
     * @template TModel of ContactMessage|Quote
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    abstract private function leadsOnly(Builder $query): Builder;

    /**
     * @template TModel of ContactMessage|Quote
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function scoped(Builder $query, string $scope): Builder
    {
        return match ($scope) {
            'all' => $query,
            'mine' => $query->where('assigned_admin_id', $this->admin()->id),
            'none' => $this->leadsOnly($query)->whereNull('assigned_admin_id'),
            default => $query->where('assigned_admin_id', (int) $scope),
        };
    }

    /**
     * 负责人标签上的数量（调用方先加上当前的状态筛选）。
     *
     * @param  Builder<ContactMessage|Quote>  $query
     * @return array{mine: int, all: int, none: int}
     */
    private function scopeCounts(Builder $query): array
    {
        // 和列表用同一个 scoped()，标签上的数和点进去看到的条数一致
        return [
            'mine' => $this->scoped(clone $query, 'mine')->count(),
            'all' => $this->scoped(clone $query, 'all')->count(),
            'none' => $this->scoped(clone $query, 'none')->count(),
        ];
    }

    /**
     * 批量指派（assignee = 管理员 id，none = 取消负责人）。逐条走 FollowUp：每条都记指派记录，指派给别人时发邮件提醒。
     *
     * @param  class-string<ContactMessage|Quote>  $model
     * @param  string  $noun  询盘 / 报价单
     * @param  string  $unit  条 / 张
     */
    private function assignInBulk(Request $request, FollowUp $followUp, string $model, string $noun, string $unit): RedirectResponse
    {
        $this->authorize('update', $model);
        $validator = Validator::make($request->all(), [
            'ids' => ['required', 'array'],
            'ids.*' => ['integer'],
            'assignee' => ['required', Rule::in(['none', ...array_map('strval', FollowUp::assignees($model)->modelKeys())])],
        ], [
            'ids.required' => "请先勾选{$noun}。",
            'assignee.required' => '请选择负责人。',
            'assignee.in' => "只能指派给能查看{$noun}的启用管理员。",
        ]);

        if ($validator->fails()) {
            return back()->with('error', $validator->errors()->first());
        }

        $data = $validator->validated();
        $assignee = $data['assignee'] === 'none' ? null : Admin::query()->find((int) $data['assignee']);
        $changed = 0;
        foreach ($model::query()->whereKey($data['ids'])->get() as $lead) {
            $changed += $followUp->apply($lead, $this->admin(), null, $assignee?->id, null) === [] ? 0 : 1;
        }

        return back()->with('success', $assignee ? "已把 {$changed} {$unit}{$noun}指派给 {$assignee->name}。" : "已取消 {$changed} {$unit}{$noun}的负责人。");
    }
}
