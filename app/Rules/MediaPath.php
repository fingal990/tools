<?php

namespace App\Rules;

use App\Models\MediaFile;
use App\Services\Media\MediaLibrary;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Storage;

/**
 * 图片选择器提交的文件路径：必须是媒体库磁盘上真实存在的文件，扩展名在白名单内，
 * 不能用 ".." 跳出目录（例如 ../../.env）。
 */
class MediaPath implements ValidationRule
{
    public function __construct(private readonly bool $imagesOnly = true) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $extension = strtolower(pathinfo((string) $value, PATHINFO_EXTENSION));
        $allowed = $this->imagesOnly ? MediaLibrary::IMAGE_EXTENSIONS : MediaLibrary::EXTENSIONS;

        if (! is_string($value)
            || str_contains($value, '..')
            || str_starts_with($value, '/')
            || ! in_array($extension, $allowed, true)
            || ! Storage::disk(MediaFile::DISK)->exists($value)) {
            $fail('请从文件管理器中选择有效的文件。');
        }
    }
}
