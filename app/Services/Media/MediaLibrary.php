<?php

namespace App\Services\Media;

use App\Models\Admin;
use App\Models\Brand;
use App\Models\Category;
use App\Models\MediaFile;
use App\Models\MediaFolder;
use App\Models\Page;
use App\Models\Product;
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
            throw ValidationException::withMessages(['file' => 'Only '.implode(', ', self::EXTENSIONS).' files can be uploaded.']);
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
            throw ValidationException::withMessages(['folder' => "“{$folder->name}” is not empty. Move or delete its files and folders first."]);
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
            throw ValidationException::withMessages(['name' => 'Enter a name.']);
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
     * Where the file is used, e.g. "Product: Rain Jacket".
     *
     * @return list<string>
     */
    public function usages(string $path): array
    {
        $like = '%'.addcslashes($path, '%_\\').'%';
        $usages = [];

        foreach (Product::query()->whereJsonContains('images', $path)->limit(20)->pluck('name') as $name) {
            $usages[] = "Product image: {$name}";
        }

        foreach (Product::query()->where('description', 'like', $like)->limit(20)->pluck('name') as $name) {
            $usages[] = "Product description: {$name}";
        }

        foreach (Category::query()->where('image', $path)->pluck('name') as $name) {
            $usages[] = "Category: {$name}";
        }

        foreach (Brand::query()->where('logo', $path)->pluck('name') as $name) {
            $usages[] = "Brand logo: {$name}";
        }

        foreach (Page::query()->where('content', 'like', $like)->pluck('title') as $title) {
            $usages[] = "Page: {$title}";
        }

        return array_values(array_unique($usages));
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
            throw ValidationException::withMessages(['name' => 'Enter a folder name.']);
        }

        $taken = MediaFolder::query()
            ->where('parent_id', $parentId)
            ->whereRaw('LOWER(name) = ?', [Str::lower($name)])
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => "There is already a folder called “{$name}” here."]);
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
