<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\QuoteStatus;
use App\Services\Quote\ScreenQuote;
use App\Support\StoreSettings;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A saved screen quotation. The customer opens it by its secret token.
 * 后台跟进：assigned_admin_id 负责人，notes 跟进记录，last_activity_at 最后跟进时间，first_responded_at 首次回复时间。
 * admin_note 是升级前的内部备注，已复制成一条跟进记录，不再写入。
 *
 * @property QuoteStatus $status
 * @property Carbon|null $last_activity_at
 * @property Carbon|null $first_responded_at
 */
#[Fillable([
    'token', 'number', 'product_id', 'user_id', 'status', 'assigned_admin_id', 'summary', 'items', 'total', 'currency',
    'name', 'email', 'company', 'phone', 'country', 'message', 'ip', 'user_agent', 'submitted_at', 'last_activity_at',
])]
class Quote extends Model
{
    /**
     * Saves a calculated quotation and gives it a token and a number such as Q-20261229-0012.
     */
    public static function fromScreenQuote(ScreenQuote $screen, ?User $user, ?string $ip, ?string $userAgent): self
    {
        $quote = self::query()->create([
            'token' => Str::random(40),
            'product_id' => $screen->summary['product_id'],
            'user_id' => $user?->id,
            'status' => QuoteStatus::Generated,
            'summary' => $screen->summary,
            'items' => $screen->items,
            'total' => $screen->total,
            'currency' => $screen->currency,
            'ip' => $ip,
            'user_agent' => $userAgent ? Str::limit($userAgent, 250, '') : null,
        ]);

        $quote->update(['number' => 'Q-'.$quote->created_at->format('Ymd').'-'.str_pad((string) $quote->id, 4, '0', STR_PAD_LEFT)]);

        return $quote;
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Admin, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'assigned_admin_id');
    }

    /**
     * 跟进记录，最新的在前。
     *
     * @return HasMany<QuoteNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(QuoteNote::class)->latest('created_at')->latest('id');
    }

    /**
     * Orders made from this quotation in the admin (后台开单 → 生成订单).
     *
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->latest('id');
    }

    /**
     * The order made from this quotation that still counts: one quotation gives one order,
     * a canceled order lets staff generate a new one.
     */
    public function activeOrder(): ?Order
    {
        return $this->orders()->where('status', '!=', OrderStatus::Canceled)->first();
    }

    public function screen(): ScreenQuote
    {
        return ScreenQuote::fromSnapshot($this->summary, $this->items, $this->total, $this->currency);
    }

    public function isSubmitted(): bool
    {
        return $this->submitted_at !== null;
    }

    /**
     * The date the quotation stops being valid, from the quote_validity_days setting.
     */
    public function validUntil(): ?Carbon
    {
        $days = (int) app(StoreSettings::class)->get('quote_validity_days');

        return $days > 0 ? $this->created_at?->copy()->addDays($days) : null;
    }

    /**
     * Customer inquiries still waiting for a reply.
     *
     * @param  Builder<Quote>  $query
     */
    public function scopeAwaitingReply(Builder $query): void
    {
        $query->where('status', QuoteStatus::Submitted);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => QuoteStatus::class,
            'summary' => 'array',
            'items' => 'array',
            'total' => 'integer',
            'submitted_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'first_responded_at' => 'datetime',
        ];
    }
}
