<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 询盘的一条跟进记录（类型见 FollowUpNote）。
 */
#[Fillable(['contact_message_id', 'admin_id', 'type', 'body', 'meta'])]
class InquiryNote extends FollowUpNote
{
    /**
     * @return BelongsTo<ContactMessage, $this>
     */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(ContactMessage::class, 'contact_message_id');
    }
}
