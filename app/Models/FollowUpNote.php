<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 线索的一条跟进记录，询盘（InquiryNote）和报价单（QuoteNote）共用：note 管理员写的备注，status 改了状态（meta.from / meta.to），
 * assign 指派负责人（meta.to = 管理员 id，meta.name = 当时的姓名），auto_assign 新线索轮流分配给的人（没有操作人，meta 同 assign），
 * reply 回复了客户（body = 正文，meta.subject 主题、meta.recipient 收件人、meta.channel：email 在后台发出，external 用自己的邮箱发的）。
 * 只追加，不修改。
 */
abstract class FollowUpNote extends Model
{
    public const UPDATED_AT = null;

    public const TYPE_NOTE = 'note';

    public const TYPE_STATUS = 'status';

    public const TYPE_ASSIGN = 'assign';

    public const TYPE_AUTO_ASSIGN = 'auto_assign';

    public const TYPE_REPLY = 'reply';

    /** 回复在后台「回复客户」里发出。 */
    public const CHANNEL_EMAIL = 'email';

    /** 发信服务器没配好时，管理员用自己的邮箱发出后点了「我已回复」。 */
    public const CHANNEL_EXTERNAL = 'external';

    /**
     * @return BelongsTo<Admin, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
