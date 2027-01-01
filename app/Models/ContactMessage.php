<?php

namespace App\Models;

use App\Enums\InquiryStatus;
use Database\Factories\ContactMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * 询盘（后台「询盘管理」）：「联系我们」页面留言、商品页询盘表单、悬浮客服的邮件询盘。
 * status 是跟进状态（InquiryStatus），assigned_admin_id 是负责人，notes 是跟进记录，attachments 是顾客上传的附件，
 * first_responded_at 是第一次在后台回复客户的时间（「回复客户」发出或点了「我已回复」）。
 *
 * @property InquiryStatus $status
 * @property Carbon|null $last_activity_at
 * @property Carbon|null $first_responded_at
 */
#[Fillable([
    'source', 'status', 'assigned_admin_id', 'product_id', 'name', 'email', 'company', 'phone', 'country',
    'quantity', 'screen_size', 'application', 'expected_lead_time', 'order_number', 'message', 'ip', 'user_agent', 'last_activity_at',
])]
class ContactMessage extends Model
{
    /** @use HasFactory<ContactMessageFactory> */
    use HasFactory;

    public const SOURCE_CONTACT = 'contact';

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
     * 商品询盘表单的应用场景选项（前台英文）。
     */
    public const APPLICATIONS = [
        'Indoor fixed installation', 'Outdoor fixed installation', 'Rental & stage', 'Retail & shop',
        'Advertising billboard', 'Conference & control room', 'Sports', 'Other',
    ];

    /**
     * 附件磁盘：私有（storage/app/private），只能在后台下载。
     */
    public const ATTACHMENT_DISK = 'local';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['source' => self::SOURCE_CONTACT, 'status' => 'new'];

    protected static function booted(): void
    {
        // 删除询盘时一起删除附件文件（附件记录由外键级联删除）
        static::deleting(function (ContactMessage $message): void {
            $paths = $message->attachments()->pluck('path')->all();

            if ($paths !== []) {
                $disk = Storage::disk(self::ATTACHMENT_DISK);
                $disk->delete($paths);
                $disk->deleteDirectory($message->attachmentDirectory());
            }
        });
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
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
     * @return HasMany<InquiryNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(InquiryNote::class)->latest('created_at')->latest('id');
    }

    /**
     * @return HasMany<InquiryAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(InquiryAttachment::class)->orderBy('id');
    }

    public function attachmentDirectory(): string
    {
        return 'inquiries/'.$this->getKey();
    }

    public function sourceLabel(): string
    {
        return self::SOURCES[$this->source] ?? self::SOURCES[self::SOURCE_CONTACT];
    }

    /**
     * 还没开始跟进的新询盘（导航菜单的数字）。
     *
     * @param  Builder<ContactMessage>  $query
     */
    public function scopeAwaitingReply(Builder $query): void
    {
        $query->where('status', InquiryStatus::New->value);
    }

    public function isNew(): bool
    {
        return $this->status === InquiryStatus::New;
    }

    /**
     * 顾客填写的需求（商品询盘）：名称 => 值，空的不列出。
     *
     * @return array<string, string>
     */
    public function requirements(): array
    {
        return array_filter([
            '需求数量' => $this->quantity,
            '屏幕尺寸' => $this->screen_size,
            '应用场景' => $this->application,
            '期望交期' => $this->expected_lead_time,
        ], fn ($value) => filled($value));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => InquiryStatus::class,
            'last_activity_at' => 'datetime',
            'first_responded_at' => 'datetime',
        ];
    }
}
