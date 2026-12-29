<?php

namespace App\Policies;

use App\Models\Admin;

/**
 * 文件管理器（MediaFile / MediaFolder 共用）。update 包括重命名、移动文件和管理文件夹。
 */
class MediaFilePolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'media';
    }

    public function upload(Admin $admin): bool
    {
        return $this->allowed($admin, 'upload');
    }
}
