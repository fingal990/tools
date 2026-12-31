<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 询盘的一条跟进记录：note 管理员写的备注，status 改了状态（meta.from / meta.to），assign 指派负责人（meta.to = 管理员 id），
 * auto_assign 新询盘轮流分配给的人（没有操作人，meta 同 assign）。
 */
#[Fillable(['contact_message_id', 'admin_id', 'type', 'body', 'meta'])]
class InquiryNote extends Model
{
    public const UPDATED_AT = null;

    public const TYPE_NOTE = 'note';

    public const TYPE_STATUS = 'status';

    public const TYPE_ASSIGN = 'assign';

    public const TYPE_AUTO_ASSIGN = 'auto_assign';

    /**
     * @return BelongsTo<ContactMessage, $this>
     */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(ContactMessage::class, 'contact_message_id');
    }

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
