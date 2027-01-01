<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\CustomerRequest;
use App\Models\User;
use App\Notifications\CustomerAccountCreated;
use App\Services\CustomerInvitations;
use App\Support\Admin\ListQuery;
use App\Support\Admin\MailDiagnostics;
use App\Support\Sales\CustomerTimeline;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * 顾客（店铺前台的账号）。后台可以添加、编辑和停用顾客；管理员看不到顾客密码，
 * 添加时可以发邀请邮件让顾客自己设置密码，或者设置一个初始密码。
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
            ->search(['name', 'email', 'phone', 'company'])
            ->filter('verified', function (Builder $query, mixed $value): void {
                $value === 'yes' ? $query->whereNotNull('email_verified_at') : $query->whereNull('email_verified_at');
            })
            ->filter('status', function (Builder $query, mixed $value): void {
                match ($value) {
                    'active' => $query->where('is_active', true),
                    'disabled' => $query->where('is_active', false),
                    'invited' => $query->whereNotNull('invited_at'),
                    default => null,
                };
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
            'timeline' => CustomerTimeline::for($user, $user->email),
        ]);
    }

    /**
     * 还没注册的客户的往来记录（?email=）：用这个邮箱提交的询盘、报价单和订单。
     * 能看其中一种就能打开；这个邮箱已经注册、并且能查看客户时转到客户详情页。
     */
    public function lookup(Request $request): View|RedirectResponse
    {
        $admin = $this->admin();
        abort_if(CustomerTimeline::visibleTypes($admin) === [], 403);

        if (Validator::make($request->query(), ['email' => ['required', 'string', 'email', 'max:255']])->fails()) {
            return redirect()->back(fallback: route('admin.dashboard'))->with('error', '邮箱地址不正确，没法查找这位客户的往来记录。');
        }

        $email = mb_strtolower(trim((string) $request->query('email')));
        $user = CustomerTimeline::userFor($email);

        if ($user && $admin->can('view', $user)) {
            return redirect()->route('admin.customers.show', $user);
        }

        $timeline = CustomerTimeline::for($user, $user->email ?? $email);
        $contact = $timeline->contact();

        return view('admin.customers.lookup', [
            'email' => $email,
            'user' => $user,
            'timeline' => $timeline,
            'contact' => $contact,
            // 「为他创建客户账号」：预填添加客户页
            'createUrl' => ! $user && $admin->can('create', User::class)
                ? route('admin.customers.create', array_filter(['email' => $email, ...$contact]))
                : null,
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', User::class);

        return view('admin.customers.form', ['customer' => $this->prefilled($request), 'countries' => config('countries')]);
    }

    public function store(CustomerRequest $request, CustomerInvitations $invitations): RedirectResponse
    {
        $invite = $request->invites();

        $customer = DB::transaction(function () use ($request, $invite): User {
            $customer = new User($request->profileData());
            $customer->forceFill([
                // 邀请方式：随机密码（谁也不知道），顾客用邀请链接自己设置
                'password' => $invite ? Str::password(40) : $request->validated('password'),
                'admin_note' => $request->adminNote(),
                'is_active' => true,
                // 管理员设置的初始密码：邮箱当作已确认（管理员和顾客核对过）
                'email_verified_at' => $invite ? null : now(),
            ])->save();

            return $customer;
        });

        $back = redirect()->route('admin.customers.show', $customer);

        try {
            if ($invite) {
                $invitations->send($customer);

                return $back->with('success', "已添加客户，并向 {$customer->email} 发送了邀请邮件（链接 7 天有效）。");
            }

            if ($request->boolean('send_welcome')) {
                $customer->notify(new CustomerAccountCreated);

                return $back->with('success', "已添加客户，并向 {$customer->email} 发送了开户通知（不含密码）。");
            }
        } catch (Throwable $e) {
            report($e);

            return $back->with('warning', '客户已添加，但邮件发送失败：'.MailDiagnostics::safeMessage($e).'。可以稍后在这里重新发送。');
        }

        return $back->with('success', "已添加客户 {$customer->email}。请通过安全的方式把初始密码告诉客户。");
    }

    public function edit(User $user): View
    {
        $this->authorize('update', $user);

        return view('admin.customers.form', ['customer' => $user, 'countries' => config('countries'), 'orderCount' => $user->orders()->count()]);
    }

    public function update(CustomerRequest $request, User $user): RedirectResponse
    {
        $oldEmail = $user->email;
        $emailChanged = $request->validated('email') !== $oldEmail;
        $disabling = $user->isActive() && ! $request->boolean('is_active');

        $user->fill($request->profileData());
        $user->forceFill([
            'admin_note' => $request->adminNote(),
            'is_active' => $request->boolean('is_active'),
        ]);

        // 换了邮箱要重新确认（邀请链接也跟着失效，需要时重新发送）
        if ($emailChanged) {
            $user->forceFill(['email_verified_at' => null]);
        }

        // 停用：「记住我」的登录也失效，已登录的会话在下一次请求时退出（EnsureCustomerIsActive）
        if ($disabling) {
            $user->forceFill(['remember_token' => Str::random(60)]);
        }

        $user->save();

        $message = '客户资料已保存。';

        if ($emailChanged) {
            DB::table(config('auth.passwords.invites.table'))->where('email', $oldEmail)->delete();

            try {
                if ($user->hasPendingInvitation()) {
                    app(CustomerInvitations::class)->send($user);
                    $message .= "邀请邮件已重新发送到 {$user->email}。";
                } else {
                    $user->sendEmailVerificationNotification();
                    $message .= "已向 {$user->email} 发送确认邮箱的邮件。";
                }
            } catch (Throwable $e) {
                report($e);

                return redirect()->route('admin.customers.show', $user)->with('warning', $message.'但邮件发送失败：'.MailDiagnostics::safeMessage($e));
            }
        }

        if (! $user->isActive()) {
            $message .= '账号已停用，顾客不能再登录前台。';
        }

        return redirect()->route('admin.customers.show', $user)->with('success', $message);
    }

    /**
     * 往来记录页「为他创建客户账号」带过来的资料（?email=&name=&company=&phone=&country_code=），只用来预填表单，
     * 保存时照常校验。
     */
    private function prefilled(Request $request): User
    {
        $customer = new User;

        foreach (['name', 'email', 'phone', 'company'] as $field) {
            $value = $request->query($field);

            if (is_string($value) && trim($value) !== '') {
                $customer->{$field} = mb_substr(trim($value), 0, 255);
            }
        }

        $country = $request->query('country_code');

        if (is_string($country) && array_key_exists($country, config('countries'))) {
            $customer->country_code = $country;
        }

        return $customer;
    }

    /**
     * 重新发送邀请邮件（新的 7 天链接，旧链接失效）。
     */
    public function invite(User $user, CustomerInvitations $invitations): RedirectResponse
    {
        $this->authorize('update', $user);

        if (! $user->hasPendingInvitation()) {
            return back()->with('error', '这位客户已经设置过密码，不需要邀请。需要时可以发送重置密码邮件。');
        }

        if (! $user->isActive()) {
            return back()->with('error', '账号已停用，请先启用再发送邀请。');
        }

        try {
            $invitations->send($user);
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', '邀请邮件发送失败：'.MailDiagnostics::safeMessage($e));
        }

        return back()->with('success', "已向 {$user->email} 重新发送邀请邮件，旧链接已失效。");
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
