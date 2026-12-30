<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 顾客随询盘上传的文件（图纸、现场照片）。文件在私有磁盘（ContactMessage::ATTACHMENT_DISK），后台授权后下载。
 */
#[Fillable(['contact_message_id', 'original_name', 'path', 'mime', 'size'])]
class InquiryAttachment extends Model
{
    /**
     * @return BelongsTo<ContactMessage, $this>
     */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(ContactMessage::class, 'contact_message_id');
    }

    /**
     * 「1.2 MB」「350 KB」。
     */
    public function sizeLabel(): string
    {
        return $this->size >= 1024 * 1024
            ? number_format($this->size / 1024 / 1024, 1).' MB'
            : max(1, (int) round($this->size / 1024)).' KB';
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['size' => 'integer'];
    }
}
