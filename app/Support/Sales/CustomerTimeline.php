<?php

namespace App\Support\Sales;

use App\Models\Admin;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\Quote;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * 一位客户的往来记录：询盘、报价单和订单，按「user_id 是这位客户，或者邮箱小写后相同」合并，最新的在前。
 * 询盘没有 user_id，只按邮箱。只包含管理员能查看（viewAny）的类型；每类只取最近 LIMIT 条，count() 是全部的条数。
 * 用在客户详情页的「往来记录」卡片、游客的往来记录页（admin/customers/lookup）和详情页的「全部记录」链接。
 */
final class CustomerTimeline
{
    public const LIMIT = 50;

    /**
     * 类型 => [模型, 标签上的名称, 文字里的名称]，也是标签的顺序。
     */
    private const TYPES = [
        'inquiry' => [ContactMessage::class, '询盘', '询盘'],
        'quote' => [Quote::class, '报价', '报价单'],
        'order' => [Order::class, '订单', '订单'],
    ];

    /** @var array<string, int> */
    private array $counts = [];

    /** @var array<string, Collection<int, ContactMessage|Quote|Order>> */
    private array $records = [];

    /**
     * @param  array<string, Builder<ContactMessage>|Builder<Quote>|Builder<Order>>  $queries  能查看的类型 => 匹配这位客户的查询
     */
    private function __construct(private readonly array $queries, public readonly string $email) {}

    public static function for(?User $user, string $email, ?Admin $admin = null): self
    {
        $admin ??= auth('admin')->user();
        $email = mb_strtolower(trim($email));

        $byEmail = fn (Builder $query): Builder => $email === '' ? $query->whereRaw('1 = 0') : $query->whereRaw('lower(email) = ?', [$email]);
        $byAccountOrEmail = fn (Builder $query): Builder => $query->where(function (Builder $query) use ($byEmail, $user): void {
            $byEmail($query);

            if ($user) {
                $query->orWhere('user_id', $user->getKey());
            }
        });

        $queries = [];

        foreach (array_keys($admin ? self::visibleTypes($admin) : []) as $type) {
            $queries[$type] = match ($type) {
                'inquiry' => $byEmail(ContactMessage::query()),
                'quote' => $byAccountOrEmail(Quote::query()),
                'order' => $byAccountOrEmail(Order::query()),
            };
        }

        return new self($queries, $email);
    }

    /**
     * 管理员能查看的类型 => 标签上的名称。
     *
     * @return array<string, string>
     */
    public static function visibleTypes(Admin $admin): array
    {
        return collect(self::TYPES)
            ->filter(fn (array $type): bool => $admin->can('viewAny', $type[0]))
            ->map(fn (array $type): string => $type[1])
            ->all();
    }

    /**
     * 询盘、报价单、订单详情页的「这位客户的全部记录（N 条）」。有客户账号（记录上的账号，或者用同一个邮箱注册的账号）
     * 并且能查看客户时链接到客户详情页，否则到往来记录页；N 和打开的页面上的条数一样。没有邮箱时返回 null。
     *
     * @return array{url: string, count: int}|null
     */
    public static function linkFor(?User $user, ?string $email, ?Admin $admin = null): ?array
    {
        $admin ??= auth('admin')->user();
        $user ??= filled($email) ? self::userFor($email) : null;
        $email = $user?->email ?? $email;

        if (! $admin || blank($email)) {
            return null;
        }

        return [
            'url' => $user && $admin->can('view', $user) ? route('admin.customers.show', $user) : self::lookupUrl($email),
            'count' => self::for($user, $email, $admin)->count(),
        ];
    }

    /**
     * 用这个邮箱（不分大小写）注册的客户账号。
     */
    public static function userFor(string $email): ?User
    {
        return User::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first();
    }

    public static function lookupUrl(string $email): string
    {
        return route('admin.customers.lookup', ['email' => mb_strtolower(trim($email))]);
    }

    /**
     * 能显示的类型 => 标签上的名称。
     *
     * @return array<string, string>
     */
    public function types(): array
    {
        return array_map(fn (string $type): string => self::TYPES[$type][1], array_combine(array_keys($this->queries), array_keys($this->queries)));
    }

    /**
     * 文字里的名称：「报价单」。
     */
    public function noun(string $type): string
    {
        return self::TYPES[$type][2];
    }

    /**
     * 「询盘、报价单和订单」：能显示的类型连在一起，页面说明里用。
     */
    public function nouns(): string
    {
        $names = array_map(fn (string $type): string => self::TYPES[$type][2], array_keys($this->queries));
        $last = array_pop($names);

        return $names === [] ? (string) $last : implode('、', $names).'和'.$last;
    }

    /**
     * 全部条数（不受 LIMIT 限制）；不传类型时是能显示的类型加起来。
     */
    public function count(?string $type = null): int
    {
        if ($type === null) {
            return array_sum(array_map(fn (string $type): int => $this->count($type), array_keys($this->queries)));
        }

        if (! isset($this->queries[$type])) {
            return 0;
        }

        return $this->counts[$type] ??= (clone $this->queries[$type])->count();
    }

    /**
     * 这一类超过 LIMIT 条，只显示了最近的 LIMIT 条。
     */
    public function isCut(string $type): bool
    {
        return $this->count($type) > self::LIMIT;
    }

    /**
     * 最新的在前；不传类型时合并全部类型（每类最多 LIMIT 条）。
     *
     * @return Collection<int, TimelineEntry>
     */
    public function entries(?string $type = null): Collection
    {
        $types = $type === null ? array_keys($this->queries) : array_intersect([$type], array_keys($this->queries));

        return collect($types)
            ->flatMap(fn (string $type): Collection => $this->records($type))
            ->sortByDesc(fn (Model $record): int => $record->created_at?->getTimestamp() ?? 0)
            ->map(fn (ContactMessage|Quote|Order $record): TimelineEntry => self::entry($record))
            ->values();
    }

    /**
     * 列表页按邮箱搜索这一类（只显示了最近 LIMIT 条时，去列表看全部）。
     */
    public function listUrl(string $type): string
    {
        return match ($type) {
            'inquiry' => route('admin.contact-messages.index', ['q' => $this->email, 'assignee' => 'all']),
            'quote' => route('admin.quotes.index', ['q' => $this->email, 'assignee' => 'all']),
            'order' => route('admin.orders.index', ['q' => $this->email]),
        };
    }

    /**
     * 客户在最近的记录里留下的资料，先看询盘和报价单，再看订单的收货地址（收货人可能不是客户本人）。
     * 用来预填「为他创建客户账号」。
     *
     * @return array{name: ?string, company: ?string, phone: ?string, country_code: ?string}
     */
    public function contact(): array
    {
        $contact = ['name' => null, 'company' => null, 'phone' => null, 'country_code' => null];

        $leads = collect(['inquiry', 'quote'])
            ->filter(fn (string $type): bool => isset($this->queries[$type]))
            ->flatMap(fn (string $type): Collection => $this->records($type))
            ->sortByDesc(fn (Model $record): int => $record->created_at?->getTimestamp() ?? 0);
        $orders = isset($this->queries['order']) ? $this->records('order') : collect();

        foreach ($leads->concat($orders) as $record) {
            $address = $record instanceof Order ? ($record->shipping_address ?? []) : [];
            $values = $record instanceof Order
                ? [
                    'name' => trim(($address['first_name'] ?? '').' '.($address['last_name'] ?? '')),
                    'company' => $address['company'] ?? null,
                    'phone' => $address['phone'] ?? null,
                    'country_code' => $address['country_code'] ?? null,
                ]
                : ['name' => $record->name, 'company' => $record->company, 'phone' => $record->phone, 'country_code' => $record->country];

            foreach ($values as $key => $value) {
                if ($contact[$key] === null && filled($value)) {
                    $contact[$key] = trim((string) $value);
                }
            }
        }

        return $contact;
    }

    /**
     * @return Collection<int, ContactMessage|Quote|Order>
     */
    private function records(string $type): Collection
    {
        return $this->records[$type] ??= (match ($type) {
            'inquiry' => (clone $this->queries[$type])->with(['assignee', 'product']),
            'quote' => (clone $this->queries[$type])->with('assignee'),
            'order' => (clone $this->queries[$type])->withSum('items as quantity_total', 'quantity'),
        })->latest('created_at')->latest('id')->limit(self::LIMIT)->get();
    }

    private static function entry(ContactMessage|Quote|Order $record): TimelineEntry
    {
        return match (true) {
            $record instanceof ContactMessage => new TimelineEntry(
                type: 'inquiry',
                at: $record->created_at,
                title: $record->sourceLabel().($record->product ? '：'.$record->product->name : ''),
                detail: Str::limit(Str::squish((string) $record->message), 90) ?: null,
                statusLabel: $record->status->label(),
                statusColor: $record->status->color(),
                assignee: $record->assignee?->name,
                amount: null,
                url: route('admin.contact-messages.show', $record),
            ),
            $record instanceof Quote => new TimelineEntry(
                type: 'quote',
                at: $record->created_at,
                title: (string) $record->number,
                detail: self::quoteDetail($record),
                statusLabel: $record->status->shortLabel(),
                statusColor: $record->status->color(),
                assignee: $record->assignee?->name,
                amount: Money::format($record->total),
                url: route('admin.quotes.show', $record),
            ),
            $record instanceof Order => new TimelineEntry(
                type: 'order',
                at: $record->created_at,
                title: '#'.$record->number,
                detail: '共 '.(int) $record->getAttribute('quantity_total').' 件商品',
                statusLabel: $record->status->getLabel(),
                statusColor: $record->status->getColor(),
                assignee: null,
                amount: Money::format($record->total),
                url: route('admin.orders.show', $record),
            ),
        };
    }

    /**
     * 「P4.81 Rental Cabinet · 3000 × 2000 mm」：报价的箱体和屏幕实际尺寸。
     */
    private static function quoteDetail(Quote $quote): ?string
    {
        $summary = $quote->summary ?? [];
        $size = isset($summary['actual_width'], $summary['actual_height']) ? $summary['actual_width'].' × '.$summary['actual_height'].' mm' : null;

        return implode(' · ', array_filter([$summary['product_name'] ?? null, $size])) ?: null;
    }
}
