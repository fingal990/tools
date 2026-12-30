<?php

namespace App\Models;

use Database\Factories\ContactMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 顾客留言和询盘：「联系我们」页面、商品页询盘表单、悬浮客服的邮件询盘。handled_at 有值表示已处理。
 *
 * @property Carbon|null $handled_at
 */
#[Fillable(['source', 'product_id', 'name', 'email', 'company', 'phone', 'country', 'order_number', 'message', 'ip', 'user_agent', 'handled_at'])]
class ContactMessage extends Model
{
    /** @use HasFactory<ContactMessageFactory> */
    use HasFactory;

    public const SOURCE_CONTACT = 'contact';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['source' => self::SOURCE_CONTACT];

    public const SOURCE_PRODUCT = 'product';

    public const SOURCE_WIDGET = 'widget';

    /**
     * 来源 => 后台显示的名称。
     */
    public const SOURCES = [
        self::SOURCE_CONTACT => '联系页留言',
        self::SOURCE_PRODUCT => '商品询盘',
        self::SOURCE_WIDGET => '在线客服邮件',
    ];

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function sourceLabel(): string
    {
        return self::SOURCES[$this->source] ?? self::SOURCES[self::SOURCE_CONTACT];
    }

    /**
     * @param  Builder<ContactMessage>  $query
     */
    public function scopeUnhandled(Builder $query): void
    {
        $query->whereNull('handled_at');
    }

    /**
     * @param  Builder<ContactMessage>  $query
     */
    public function scopeHandled(Builder $query): void
    {
        $query->whereNotNull('handled_at');
    }

    public function isHandled(): bool
    {
        return $this->handled_at !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'handled_at' => 'datetime',
        ];
    }
}
