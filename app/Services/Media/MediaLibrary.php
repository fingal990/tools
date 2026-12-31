<?php

namespace App\Services\Media;

use App\Models\Admin;
use App\Models\Banner;
use App\Models\BlogPost;
use App\Models\Brand;
use App\Models\Category;
use App\Models\MediaFile;
use App\Models\MediaFolder;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProjectCase;
use App\Models\Quote;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;

/**
 * The store's shared file library. The file manager page, the file picker in
 * forms and rich editor uploads all go through this class.
 *
 * Files are stored once under media/YYYY/MM/ and never move on disk. Folders
 * and display names live in the database, so renaming or moving a file never
 * breaks a link to it.
 */
class MediaLibrary
{
    public const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'];

    /**
     * SVG is left out on purpose: it can carry scripts that run on the store's domain.
     */
    public const EXTENSIONS = [...self::IMAGE_EXTENSIONS, 'pdf'];

    public const MAX_KILOBYTES = 10240;

    /**
     * Larger photos are scaled down on upload, which keeps pages fast.
     */
    public const MAX_IMAGE_WIDTH = 2000;

    /**
     * Store settings that hold an image => the field's name on the settings page.
     * Both hero images are labelled 背景图 there, so their tab is added.
     */
    private const SETTING_IMAGES = [
        'site_logo' => '网站 Logo',
        'site_favicon' => '网站图标（Favicon）',
        'home_hero_image' => '首页横幅背景图',
        'products_hero_image' => '产品中心首屏背景图',
        'seo_default_image' => '默认分享图',
        'wechat_qr' => '微信二维码',
        'quote_logo' => 'PDF 报价单 Logo',
    ];

    /**
     * Validation rule for one uploaded file.
     */
    public static function uploadRule(bool $imagesOnly = false): File
    {
        return File::types($imagesOnly ? self::IMAGE_EXTENSIONS : self::EXTENSIONS)->max(self::MAX_KILOBYTES);
    }

    /**
     * @throws ValidationException when the file type is not allowed.
     */
    public function store(UploadedFile $upload, ?MediaFolder $folder = null, ?Admin $admin = null): MediaFile
    {
        // The extension comes from the file's content, not from the name the browser sent.
        $extension = strtolower((string) $upload->guessExtension());
        $extension = $extension === 'jpeg' ? 'jpg' : $extension;

        if (! in_array($extension, self::EXTENSIONS, true)) {
            throw ValidationException::withMessages(['file' => '只能上传 '.implode('、', self::EXTENSIONS).' 格式的文件。']);
        }

        $name = $this->cleanName(pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'file';
        $directory = 'media/'.now()->format('Y/m');
        $fileName = Str::limit(Str::slug($name), 60, '') ?: 'file';
        $path = "{$directory}/{$fileName}-".Str::lower(Str::random(6)).".{$extension}";

        $disk = Storage::disk(MediaFile::DISK);
        $disk->putFileAs($directory, $upload, basename($path));

        [$width, $height] = $this->resizeIfTooWide($disk->path($path), $extension);

        return MediaFile::query()->create([
            'media_folder_id' => $folder?->id,
            'name' => "{$name}.{$extension}",
            'path' => $path,
            'mime_type' => $upload->getMimeType() ?: 'application/octet-stream',
            'size' => filesize($disk->path($path)) ?: $upload->getSize(),
            'width' => $width,
            'height' => $height,
            'uploaded_by' => $admin?->id,
        ]);
    }

    /**
     * @throws ValidationException when the name is invalid or already taken.
     */
    public function createFolder(string $name, ?MediaFolder $parent = null): MediaFolder
    {
        $name = $this->validFolderName($name, $parent?->id);

        return MediaFolder::query()->create(['name' => $name, 'parent_id' => $parent?->id]);
    }

    /**
     * @throws ValidationException
     */
    public function renameFolder(MediaFolder $folder, string $name): void
    {
        $folder->update(['name' => $this->validFolderName($name, $folder->parent_id, $folder->id)]);
    }

    /**
     * Only empty folders can be deleted, so files are never removed by accident.
     *
     * @throws ValidationException when the folder is not empty.
     */
    public function deleteFolder(MediaFolder $folder): void
    {
        if ($folder->children()->exists() || $folder->files()->exists()) {
            throw ValidationException::withMessages(['folder' => "文件夹「{$folder->name}」不是空的，请先移走或删除里面的文件和子文件夹。"]);
        }

        $folder->delete();
    }

    /**
     * Keeps the extension; only the part before it can be changed.
     *
     * @throws ValidationException
     */
    public function renameFile(MediaFile $file, string $name): void
    {
        $extension = strtolower(pathinfo($file->name, PATHINFO_EXTENSION));
        $base = $this->cleanName(preg_replace('/\.'.preg_quote($extension, '/').'$/i', '', trim($name)));

        if ($base === '') {
            throw ValidationException::withMessages(['name' => '请输入名称。']);
        }

        $file->update(['name' => $extension !== '' ? "{$base}.{$extension}" : $base]);
    }

    /**
     * @param  list<int>  $fileIds
     * @return int number of files moved
     */
    public function moveFiles(array $fileIds, ?MediaFolder $folder): int
    {
        return MediaFile::query()->whereKey($fileIds)->update(['media_folder_id' => $folder?->id]);
    }

    /**
     * Deletes files that are not used anywhere. Files still in use are kept.
     *
     * @param  list<int>  $fileIds
     * @return array{deleted: int, kept: array<string, list<string>>} kept: file name => where it is used
     */
    public function deleteFiles(array $fileIds): array
    {
        $deleted = 0;
        $kept = [];

        foreach (MediaFile::query()->whereKey($fileIds)->get() as $file) {
            if ($usages = $this->usages($file->path)) {
                $kept[$file->name] = $usages;

                continue;
            }

            DB::transaction(fn () => $file->delete());
            Storage::disk(MediaFile::DISK)->delete($file->path);
            $deleted++;
        }

        return ['deleted' => $deleted, 'kept' => $kept];
    }

    /**
     * Where the file is used, e.g. "商品图片：Rain Jacket".
     *
     * @return list<string>
     */
    public function usages(string $path): array
    {
        $usages = [];

        foreach (Product::query()->whereJsonContains('images', $path)->limit(20)->pluck('name') as $name) {
            $usages[] = "商品图片：{$name}";
        }

        array_push($usages, ...$this->mentionedIn(Product::query(), 'name', ['description' => '商品描述', 'description_zh' => '商品描述'], $path));

        foreach (Category::query()->where('image', $path)->pluck('name') as $name) {
            $usages[] = "分类图片：{$name}";
        }

        foreach (Brand::query()->where('logo', $path)->pluck('name') as $name) {
            $usages[] = "品牌 Logo：{$name}";
        }

        array_push(
            $usages,
            ...$this->mentionedIn(Page::query(), 'title', ['content' => '页面', 'content_zh' => '页面'], $path),
            ...$this->mentionedIn(Banner::query(), 'title', ['image' => '首页轮播图', 'mobile_image' => '首页轮播图'], $path),
            ...$this->mentionedIn(BlogPost::query(), 'title', ['cover_image' => '博客封面', 'content' => '博客正文', 'content_zh' => '博客正文'], $path),
            ...$this->mentionedIn(ProjectCase::query(), 'title', [
                'cover' => '工程案例封面', 'images' => '工程案例图集', 'content' => '工程案例正文', 'content_zh' => '工程案例正文',
            ], $path),
        );

        $settings = Setting::query()->whereKey(array_keys(self::SETTING_IMAGES))->pluck('value', 'key');

        foreach (self::SETTING_IMAGES as $key => $label) {
            if ($this->mentions($settings[$key] ?? null, $path)) {
                $usages[] = "店铺设置：{$label}";
            }
        }

        // Quotations keep a copy of the product photos (summary.images, JSON strings), so
        // the quoted path is exact. There can be many, so they are counted in one entry.
        $quotes = Quote::query()->where(function (Builder $query) use ($path) {
            foreach (self::spellings($path) as $spelling) {
                $query->orWhere('summary', 'like', '%"'.addcslashes($spelling, '%_\\').'"%');
            }
        })->count();

        if ($quotes > 0) {
            $usages[] = "报价单（{$quotes} 张）";
        }

        return array_values(array_unique($usages));
    }

    /**
     * Labels for the rows whose columns mention the file, e.g. "博客正文：Rental Tips".
     *
     * @param  array<string, string>  $columns  column => label
     * @return list<string>
     */
    private function mentionedIn(Builder $query, string $titleColumn, array $columns, string $path): array
    {
        $rows = $this->whereMentions($query, array_keys($columns), $path)
            ->limit(20)
            ->toBase()
            ->get([$titleColumn, ...array_keys($columns)]);
        $usages = [];

        foreach ($rows as $row) {
            foreach ($columns as $column => $label) {
                if ($this->mentions($row->{$column}, $path)) {
                    $usages[] = "{$label}：{$row->{$titleColumn}}";
                }
            }
        }

        return $usages;
    }

    /**
     * Rows where any of the columns contains the path, as written by the file
     * picker ("media/2027/01/a.jpg"), inside a full URL from the rich editor,
     * or JSON-escaped ("media\/2027\/01\/a.jpg"). mentions() checks the hits.
     *
     * @param  list<string>  $columns
     */
    private function whereMentions(Builder $query, array $columns, string $path): Builder
    {
        return $query->where(function (Builder $query) use ($columns, $path) {
            foreach ($columns as $column) {
                foreach (self::spellings($path) as $spelling) {
                    $query->orWhere($column, 'like', '%'.addcslashes($spelling, '%_\\').'%');
                }
            }
        });
    }

    /**
     * Whether the text refers to this file, not just to one whose name ends or
     * starts the same ("summer-banner.jpg" or "banner.jpg.webp" for "banner.jpg").
     */
    private function mentions(?string $text, string $path): bool
    {
        foreach (self::spellings($path) as $spelling) {
            if (preg_match('~(?<![\w.\-])'.preg_quote($spelling, '~').'(?![\w\-]|\.\w)~u', (string) $text)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private static function spellings(string $path): array
    {
        return array_values(array_unique([$path, str_replace('/', '\/', $path)]));
    }

    /**
     * Adds files that are on the public disk but not in the library yet,
     * e.g. images uploaded before the file manager existed. Their folders
     * follow the directories on disk ("products", "categories"...).
     *
     * @return int number of files added
     */
    public function importExisting(): int
    {
        $disk = Storage::disk(MediaFile::DISK);
        $known = MediaFile::query()->pluck('path')->flip();
        $folders = [];
        $added = 0;

        foreach ($disk->allFiles() as $path) {
            $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

            if (isset($known[$path]) || str_starts_with(basename($path), '.') || str_starts_with($path, 'livewire-tmp/')
                || ! in_array($extension, self::EXTENSIONS, true)) {
                continue;
            }

            $directory = dirname($path);
            $folder = null;

            if ($directory !== '.' && ! str_starts_with($directory, 'media')) {
                $folder = $folders[$directory] ??= $this->folderForDirectory($directory);
            }

            $size = @getimagesize($disk->path($path)) ?: [null, null];

            MediaFile::query()->create([
                'media_folder_id' => $folder?->id,
                'name' => basename($path),
                'path' => $path,
                'mime_type' => $disk->mimeType($path) ?: 'application/octet-stream',
                'size' => $disk->size($path),
                'width' => $size[0],
                'height' => $size[1],
            ]);
            $added++;
        }

        return $added;
    }

    private function folderForDirectory(string $directory): MediaFolder
    {
        $parent = null;

        foreach (explode('/', $directory) as $segment) {
            $name = Str::headline($segment);
            $parent = MediaFolder::query()->firstOrCreate(['parent_id' => $parent?->id, 'name' => $name]);
        }

        return $parent;
    }

    /**
     * @throws ValidationException
     */
    private function validFolderName(string $name, ?int $parentId, ?int $ignoreId = null): string
    {
        $name = $this->cleanName($name);

        if ($name === '') {
            throw ValidationException::withMessages(['name' => '请输入文件夹名称。']);
        }

        $taken = MediaFolder::query()
            ->where('parent_id', $parentId)
            ->whereRaw('LOWER(name) = ?', [Str::lower($name)])
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => "这里已经有名为「{$name}」的文件夹。"]);
        }

        return $name;
    }

    /**
     * Removes slashes, control characters and extra spaces.
     */
    private function cleanName(?string $name): string
    {
        $name = preg_replace('/[\/\\\\\x00-\x1F\x7F]+/u', ' ', (string) $name);

        return Str::limit(trim(preg_replace('/\s+/u', ' ', $name)), 100, '');
    }

    /**
     * Scales JPEG, PNG and WebP images wider than MAX_IMAGE_WIDTH down in
     * place. GIFs are kept as they are, so animations survive.
     *
     * @return array{0: ?int, 1: ?int} width and height after resizing
     */
    private function resizeIfTooWide(string $absolutePath, string $extension): array
    {
        $size = @getimagesize($absolutePath);

        if ($size === false) {
            return [null, null];
        }

        [$width, $height] = $size;

        if ($width <= self::MAX_IMAGE_WIDTH || ! in_array($extension, ['jpg', 'png', 'webp'], true) || ! function_exists('imagecreatetruecolor')) {
            return [$width, $height];
        }

        $source = match ($extension) {
            'jpg' => @imagecreatefromjpeg($absolutePath),
            'png' => @imagecreatefrompng($absolutePath),
            'webp' => @imagecreatefromwebp($absolutePath),
        };

        if (! $source) {
            return [$width, $height];
        }

        $newWidth = self::MAX_IMAGE_WIDTH;
        $newHeight = (int) round($height * $newWidth / $width);
        $target = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        match ($extension) {
            'jpg' => imagejpeg($target, $absolutePath, 85),
            'png' => imagepng($target, $absolutePath, 6),
            'webp' => imagewebp($target, $absolutePath, 85),
        };

        imagedestroy($source);
        imagedestroy($target);

        return [$newWidth, $newHeight];
    }
}
