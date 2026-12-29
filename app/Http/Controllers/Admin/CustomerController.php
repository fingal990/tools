<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Support\Admin\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

/**
 * 顾客（店铺前台的注册账号）。后台只读，不能修改顾客资料或密码。
 */
class CustomerController extends AdminController
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', User::class);

        $query = User::query()
            ->withCount('orders')
            ->withSum(['orders as revenue_total' => fn (Builder $q) => $q->revenue()], 'total');

        $list = ListQuery::for($query, $request)
            ->search(['name', 'email'])
            ->filter('verified', function (Builder $query, mixed $value): void {
                $value === 'yes' ? $query->whereNotNull('email_verified_at') : $query->whereNull('email_verified_at');
            })
            ->sorts([
                'created' => 'created_at',
                'name' => 'name',
                'orders' => 'orders_count',
                'spent' => 'revenue_total',
            ], default: 'created', defaultDirection: 'desc');

        return view('admin.customers.index', [
            'customers' => $list->paginate(),
            'sort' => [$list->sortKey(), $list->sortDirection()],
        ]);
    }

    public function show(User $user): View
    {
        $this->authorize('view', $user);

        return view('admin.customers.show', [
            'customer' => $user,
            'addresses' => $user->addresses()->orderByDesc('is_default')->oldest('id')->get(),
            'orders' => $user->orders()->latest('id')->paginate(10),
            'paidOrders' => $user->orders()->revenue()->count(),
            'totalSpent' => (int) $user->orders()->revenue()->sum('total'),
        ]);
    }

    /**
     * 给顾客发送重置密码邮件。管理员看不到、也不能设置顾客密码。
     */
    public function sendPasswordReset(User $user): RedirectResponse
    {
        $this->authorize('sendPasswordReset', $user);

        $status = Password::broker('users')->sendResetLink(['email' => $user->email]);

        return back()->with(
            $status === Password::RESET_LINK_SENT ? 'success' : 'error',
            $status === Password::RESET_LINK_SENT ? "已向 {$user->email} 发送重置密码邮件。" : '发送失败：'.__($status),
        );
    }
}
