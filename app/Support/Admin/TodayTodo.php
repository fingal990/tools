<?php

namespace App\Support\Admin;

use App\Enums\InquiryStatus;
use App\Enums\OrderStatus;
use App\Enums\QuoteStatus;
use App\Models\Admin;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\Quote;
use App\Support\Money;
use App\Support\Sales\ResponseTime;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * 仪表盘「今日待办」：四栏，每栏只给能查看这类记录（viewAny）的管理员看：
 * - 待回复询盘：新询盘、还没有首次回复（first_responded_at），按提交时间，最早的在前；
 * - 待回复报价：提交了询盘的新报价单（只生成的不算），同样没有首次回复，按提交询盘的时间；
 * - 待收款订单：还有待收的待付款银行转账订单，先按付款截止（网站下单），再按订单号（后台开的订单没有截止）；
 * - 生产中待收尾款：生产中、还有待收的订单，订金到账最早的在前。
 * 等了超过 24 小时的询盘和报价标红；付款截止 24 小时内标黄、已过期标红（和订单列表一样）。
 *
 * 「我的」和「全部」两份都在这里算好，仪表盘只在浏览器里切换显示。「我的」= 分配给自己的询盘和报价单、自己在后台开的订单；
 * 网站下单的订单没有负责人，只在「全部」里（「我的」里提示还有几张）。能被分配线索（能查看询盘或报价单）或能后台开单的人才有「我的」，
 * 打开了「接收新线索」的人默认「我的」，其他人默认「全部」（和询盘、报价单列表一样）。
 * 另外算近 30 天首次回复的中位数（询盘从提交、报价单从提交询盘算到首次回复）。
 * 文字里不要写别的模块的菜单名（订单管理、询盘管理等），权限测试靠这些名字检查仪表盘有没有露出看不到的模块。
 */
final class TodayTodo
{
    public const LIMIT = 5;

    /**
     * 询盘和报价等了这么久（秒）以后标红。
     */
    public const OVERDUE_AFTER = 24 * 3600;

    public const MEDIAN_DAYS = 30;

    /**
     * @return array{
     *     switch: bool,
     *     scopes: list<'mine'|'all'>,
     *     default: 'mine'|'all',
     *     storageKey: string,
     *     intro: string,
     *     mineHint: ?string,
     *     columns: list<array{key: string, title: string, icon: string, hint: string, empty: string, toned: 'meta'|'note', scopes: array<string, array{count: int, items: list<TodoItem>, url: string, extra: ?string}>}>,
     *     medians: list<array{key: string, label: string, scopes: array<string, array{value: string, count: int}>}>,
     * }
     */
    public static function for(Admin $admin): array
    {
        $leads = array_filter([
            'inquiry' => $admin->can('viewAny', ContactMessage::class) ? '询盘' : null,
            'quote' => $admin->can('viewAny', Quote::class) ? '报价单' : null,
        ]);
        $orders = $admin->can('viewAny', Order::class);
        $createsOrders = $orders && $admin->can('create', Order::class);

        $mineParts = array_filter([
            $leads !== [] ? '分配给你的'.implode('和', $leads) : null,
            $createsOrders ? '你在后台开的订单' : null,
        ]);
        $scopes = $mineParts !== [] ? ['mine', 'all'] : ['all'];

        $columns = array_values(array_filter([
            isset($leads['inquiry']) ? self::inquiries($admin, $scopes) : null,
            isset($leads['quote']) ? self::quotes($admin, $scopes) : null,
            $orders ? self::payments($admin, $scopes) : null,
            $orders ? self::production($admin, $scopes) : null,
        ]));

        return [
            'switch' => $columns !== [] && count($scopes) === 2,
            'scopes' => $scopes,
            'default' => count($scopes) === 2 && $admin->receives_leads ? 'mine' : 'all',
            'storageKey' => 'adm_todo_scope_'.$admin->getKey(),
            'intro' => match (true) {
                $leads !== [] && $orders => '等着回复的客户和还没收齐的订单款项，等得最久的排在最前面。',
                $leads !== [] => '等着回复的客户，等得最久的排在最前面。',
                default => '还没收齐的订单款项，付款截止近的排在最前面。',
            },
            'mineHint' => $mineParts !== [] ? '「我的」只看'.implode('、', $mineParts).'。' : null,
            'columns' => $columns,
            'medians' => array_values(array_filter([
                isset($leads['inquiry']) ? self::median($admin, $scopes, 'inquiry', '询盘', ContactMessage::query(), 'created_at') : null,
                isset($leads['quote']) ? self::median($admin, $scopes, 'quote', '报价', Quote::query()->whereNotNull('submitted_at'), 'submitted_at') : null,
            ])),
        ];
    }

    /**
     * @param  list<'mine'|'all'>  $scopes
     */
    private static function inquiries(Admin $admin, array $scopes): array
    {
        return self::column($scopes, [
            'key' => 'inquiry',
            'title' => '待回复询盘',
            'icon' => 'mail',
            'hint' => '还没回复过的新询盘，超过 24 小时标红',
            'empty' => '没有等待回复的询盘',
            'toned' => 'meta',
        ], fn (string $scope) => ContactMessage::query()
            ->where('status', InquiryStatus::New)
            ->whereNull('first_responded_at')
            ->when($scope === 'mine', fn (Builder $q) => $q->where('assigned_admin_id', $admin->getKey())),
            fn (Builder $q) => $q->with('assignee')->orderBy('created_at')->orderBy('id'),
            fn (ContactMessage $message, string $scope) => self::lead(
                $message, $message->created_at, route('admin.contact-messages.show', $message), $message->name, $message->company ?: $message->email, $scope,
            ),
            fn (string $scope) => route('admin.contact-messages.index', ['assignee' => $scope, 'status' => InquiryStatus::New->value, 'sort' => 'created', 'dir' => 'asc']),
        );
    }

    /**
     * @param  list<'mine'|'all'>  $scopes
     */
    private static function quotes(Admin $admin, array $scopes): array
    {
        return self::column($scopes, [
            'key' => 'quote',
            'title' => '待回复报价',
            'icon' => 'receipt',
            'hint' => '顾客提交了、还没回复过，超过 24 小时标红',
            'empty' => '没有等待回复的报价',
            'toned' => 'meta',
        ], fn (string $scope) => Quote::query()
            ->where('status', QuoteStatus::Submitted)
            ->whereNotNull('submitted_at')
            ->whereNull('first_responded_at')
            ->when($scope === 'mine', fn (Builder $q) => $q->where('assigned_admin_id', $admin->getKey())),
            fn (Builder $q) => $q->with('assignee')->orderBy('submitted_at')->orderBy('id'),
            fn (Quote $quote, string $scope) => self::lead(
                $quote, $quote->submitted_at, route('admin.quotes.show', $quote), $quote->name ?: (string) $quote->email,
                implode(' · ', array_filter([$quote->number, $quote->company])), $scope,
            ),
            fn (string $scope) => route('admin.quotes.index', ['assignee' => $scope, 'status' => QuoteStatus::Submitted->value, 'sort' => 'submitted', 'dir' => 'asc']),
        );
    }

    /**
     * @param  list<'mine'|'all'>  $scopes
     */
    private static function payments(Admin $admin, array $scopes): array
    {
        $query = fn (string $scope) => Order::query()
            ->where('status', OrderStatus::Pending)
            ->where('payment_method', 'bank_transfer')
            ->whereColumn('amount_paid', '<', 'total')
            ->when($scope === 'mine', fn (Builder $q) => $q->where('created_by_admin_id', $admin->getKey()));

        $column = self::column($scopes, [
            'key' => 'payment',
            'title' => '待收款订单',
            'icon' => 'money',
            'hint' => '银行转账的待付款订单，付款截止近的在前',
            'empty' => '没有待收款的订单',
            'toned' => 'note',
        ], $query,
            // 有截止时间的（网站下单）按截止排在前面，后台开的订单没有截止，排在后面
            fn (Builder $q) => $q->with('createdByAdmin')->orderByRaw('case when expires_at is null then 1 else 0 end')->orderBy('expires_at')->orderBy('id'),
            function (Order $order, string $scope): TodoItem {
                $left = $order->expires_at ? $order->expires_at->getTimestamp() - now()->getTimestamp() : null;
                [$note, $tone] = match (true) {
                    $order->source === Order::SOURCE_ADMIN => ['后台开单', ''],
                    $left === null => [$order->amount_paid > 0 ? '已收 '.Money::format($order->amount_paid) : '网站下单', ''],
                    $left <= 0 => ['已过期', 'danger'],
                    $left <= 24 * 3600 => ['还剩 '.ResponseTime::short($left), 'warning'],
                    default => ['截止 '.$order->expires_at->format('m-d H:i'), ''],
                };
                $due = $order->depositDue() > 0 ? '待收订金 '.Money::format($order->depositDue()) : '待收 '.Money::format($order->balanceDue());

                return new TodoItem($order->id, route('admin.orders.show', $order), '#'.$order->number, self::customer($order, $scope), $due, $note, $tone);
            },
            fn () => route('admin.orders.index', ['tab' => 'transfer']),
        );

        // 网站下单的转账订单没有负责人，不在「我的」里
        if (isset($column['scopes']['mine'])) {
            $checkout = $query('all')->where('source', Order::SOURCE_CHECKOUT)->count();
            $column['scopes']['mine']['extra'] = $checkout > 0 ? "另有 {$checkout} 张网站下单的转账订单没有负责人，点这里看「全部」" : null;
        }

        return $column;
    }

    /**
     * @param  list<'mine'|'all'>  $scopes
     */
    private static function production(Admin $admin, array $scopes): array
    {
        return self::column($scopes, [
            'key' => 'production',
            'title' => '生产中待收尾款',
            'icon' => 'clock',
            'hint' => '订金已到、尾款还没收齐，订金到得早的在前',
            'empty' => '没有待收尾款的订单',
            'toned' => 'note',
        ], fn (string $scope) => Order::query()
            ->where('status', OrderStatus::InProduction)
            ->whereColumn('amount_paid', '<', 'total')
            ->when($scope === 'mine', fn (Builder $q) => $q->where('created_by_admin_id', $admin->getKey())),
            fn (Builder $q) => $q->with('createdByAdmin')->orderByRaw('coalesce(deposit_paid_at, created_at)')->orderBy('id'),
            fn (Order $order, string $scope) => new TodoItem(
                $order->id, route('admin.orders.show', $order), '#'.$order->number, self::customer($order, $scope),
                '待收尾款 '.Money::format($order->balanceDue()),
                $order->deposit_paid_at ? '订金 '.$order->deposit_paid_at->format('m-d').' 到账' : null,
            ),
            fn () => route('admin.orders.index', ['tab' => 'production']),
        );
    }

    /**
     * 一栏的两份列表：数量、最前面的 LIMIT 条和「查看全部」的网址。
     *
     * @template TModel of Model
     *
     * @param  list<'mine'|'all'>  $scopes
     * @param  array{key: string, title: string, icon: string, hint: string, empty: string, toned: 'meta'|'note'}  $column
     * @param  Closure(string): Builder<TModel>  $query  范围 => 这一栏的记录
     * @param  Closure(Builder<TModel>): Builder<TModel>  $ordered  加上排序和预加载
     * @param  Closure(TModel, string): TodoItem  $item
     * @param  Closure(string): string  $url
     */
    private static function column(array $scopes, array $column, Closure $query, Closure $ordered, Closure $item, Closure $url): array
    {
        foreach ($scopes as $scope) {
            $column['scopes'][$scope] = [
                'count' => $query($scope)->count(),
                'items' => $ordered($query($scope))->limit(self::LIMIT)->get()->map(fn (Model $record) => $item($record, $scope))->all(),
                'url' => $url($scope),
                'extra' => null,
            ];
        }

        return $column;
    }

    /**
     * 询盘或报价单：右边是等了多久（超过 24 小时标红），「全部」里再写负责人。
     */
    private static function lead(ContactMessage|Quote $lead, ?CarbonInterface $since, string $url, string $title, ?string $detail, string $scope): TodoItem
    {
        $waited = max(0, now()->getTimestamp() - ($since ?? now())->getTimestamp());

        return new TodoItem(
            $lead->id, $url, $title, filled($detail) ? $detail : null,
            '等了 '.ResponseTime::short($waited),
            $scope === 'all' ? ($lead->assignee?->name ?? '未分配') : null,
            $waited > self::OVERDUE_AFTER ? 'danger' : '',
        );
    }

    /**
     * 收货人名字（没有时是邮箱），「全部」里后台开的订单再写开单人。
     */
    private static function customer(Order $order, string $scope): string
    {
        $address = $order->shipping_address ?? [];
        $name = trim(($address['first_name'] ?? '').' '.($address['last_name'] ?? ''));
        $creator = $scope === 'all' ? $order->createdByAdmin?->name : null;

        return ($name !== '' ? $name : $order->email).($creator ? ' · 开单人 '.$creator : '');
    }

    /**
     * 近 MEDIAN_DAYS 天里有首次回复的线索，从 $from 列到首次回复的时间的中位数。「我的」= 现在分配给自己的。
     *
     * @param  list<'mine'|'all'>  $scopes
     * @param  Builder<ContactMessage>|Builder<Quote>  $query
     * @return array{key: string, label: string, scopes: array<string, array{value: string, count: int}>}
     */
    private static function median(Admin $admin, array $scopes, string $key, string $label, Builder $query, string $from): array
    {
        $replies = $query->where('first_responded_at', '>=', now()->subDays(self::MEDIAN_DAYS))
            ->get(['id', 'assigned_admin_id', $from, 'first_responded_at'])
            ->map(fn (ContactMessage|Quote $lead) => [
                'admin' => $lead->assigned_admin_id,
                'seconds' => max(0, $lead->first_responded_at->getTimestamp() - $lead->{$from}->getTimestamp()),
            ]);

        $result = ['key' => $key, 'label' => $label, 'scopes' => []];
        foreach ($scopes as $scope) {
            $seconds = $replies->when($scope === 'mine', fn ($all) => $all->where('admin', $admin->getKey()))->pluck('seconds')->values()->all();
            $result['scopes'][$scope] = ['value' => ResponseTime::format(ResponseTime::median($seconds)), 'count' => count($seconds)];
        }

        return $result;
    }
}
