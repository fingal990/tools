<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 报价单的一条跟进记录（类型见 FollowUpNote）。meta.legacy 是升级时从旧的「内部备注」（quotes.admin_note）复制来的备注。
 */
#[Fillable(['quote_id', 'admin_id', 'type', 'body', 'meta'])]
class QuoteNote extends FollowUpNote
{
    /**
     * @return BelongsTo<Quote, $this>
     */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function isLegacy(): bool
    {
        return ($this->meta['legacy'] ?? false) === true;
    }
}
