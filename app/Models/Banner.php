<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedFields;
use Database\Factories\BannerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Homepage carousel slide.
 */
#[Fillable([
    'title', 'title_zh', 'subtitle', 'subtitle_zh', 'button_text', 'button_text_zh', 'link',
    'image', 'mobile_image', 'image_alt', 'sort_order', 'is_active', 'starts_at', 'ends_at',
])]
class Banner extends Model
{
    /** @use HasFactory<BannerFactory> */
    use HasFactory, HasLocalizedFields;

    /**
     * Switched on and inside its date range.
     *
     * @param  Builder<Banner>  $query
     */
    public function scopeShowing(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function imageUrl(): string
    {
        return Storage::disk('public')->url($this->image);
    }

    public function mobileImageUrl(): ?string
    {
        return $this->mobile_image ? Storage::disk('public')->url($this->mobile_image) : null;
    }

    public function altText(): string
    {
        return $this->image_alt ?: (string) $this->localized('title');
    }

    /**
     * 后台列表上的状态：显示中 / 未开始 / 已结束 / 已停用。
     *
     * @return array{0: string, 1: string} label, badge color
     */
    public function scheduleStatus(): array
    {
        return match (true) {
            ! $this->is_active => ['已停用', 'gray'],
            $this->starts_at?->isFuture() === true => ['未开始', 'info'],
            $this->ends_at !== null && $this->ends_at->isPast() => ['已结束', 'gray'],
            default => ['显示中', 'success'],
        };
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }
}
