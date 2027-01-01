<?php

namespace App\Http\Controllers\Admin;

use App\Models\MediaFile;
use App\Models\MediaFolder;
use App\Services\Media\MediaLibrary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Number;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * 文件管理器页面和它的 JSON 接口。图片选择器（商品、分类、品牌、富文本）也用这些接口。
 * 权限：media.view 浏览，media.upload 上传，media.update 重命名、移动和文件夹，media.delete 删除。
 * 实际的存储和校验在 MediaLibrary 里。
 */
class MediaController extends AdminController
{
    public const PER_PAGE = 48;

    public const MAX_UPLOADS = 50;

    public function index(): View
    {
        $this->authorizeMedia();

        return view('admin.media.index');
    }

    /**
     * 文件夹列表（平铺，前端按 parent_id 组装成树）和统计数字。
     */
    public function folders(): JsonResponse
    {
        $this->authorizeMedia();

        $folders = MediaFolder::query()->withCount('files')->orderBy('name')->get(['id', 'parent_id', 'name']);

        return response()->json([
            'folders' => $folders->map(fn (MediaFolder $f) => [
                'id' => $f->id,
                'parent_id' => $f->parent_id,
                'name' => $f->name,
                'files_count' => $f->files_count,
            ])->values(),
            'stats' => [
                'files' => MediaFile::query()->count(),
                'size' => Number::fileSize((int) MediaFile::query()->sum('size'), precision: 1),
                'images' => MediaFile::query()->images()->count(),
                'pdfs' => MediaFile::query()->where('mime_type', 'application/pdf')->count(),
                'folders' => $folders->count(),
                'root' => MediaFile::query()->whereNull('media_folder_id')->count(),
            ],
        ]);
    }

    public function files(Request $request): JsonResponse
    {
        $this->authorizeMedia();

        $data = $request->validate([
            'scope' => ['nullable', Rule::in(['all', 'root', 'folder'])],
            'folder' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(['all', 'image', 'pdf'])],
            'sort' => ['nullable', Rule::in(['latest', 'name', 'size'])],
        ]);

        $query = MediaFile::query();
        $scope = $data['scope'] ?? 'all';
        $term = trim((string) ($data['q'] ?? ''));

        // 搜索时在全部文件里找，不受当前文件夹限制
        if ($term !== '') {
            $query->where('name', 'like', '%'.addcslashes($term, '%_\\').'%');
        } elseif ($scope === 'root') {
            $query->whereNull('media_folder_id');
        } elseif ($scope === 'folder') {
            $query->where('media_folder_id', $data['folder'] ?? 0);
        }

        match ($data['type'] ?? 'all') {
            'image' => $query->images(),
            'pdf' => $query->where('mime_type', 'application/pdf'),
            default => null,
        };

        match ($data['sort'] ?? 'latest') {
            'name' => $query->orderBy('name'),
            'size' => $query->orderByDesc('size'),
            default => $query->latest('id'),
        };

        $page = $query->orderByDesc('id')->paginate(self::PER_PAGE);

        return response()->json([
            'data' => collect($page->items())->map(fn (MediaFile $file) => self::fileJson($file))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(MediaFile $file, MediaLibrary $library): JsonResponse
    {
        $this->authorizeMedia();

        return response()->json([
            'file' => self::fileJson($file),
            'folder' => $file->folder?->fullName(),
            'usages' => $library->usages($file->path),
        ]);
    }

    /**
     * 一次上传多个文件；不合格的文件单独报错，其余照常保存。
     */
    public function upload(Request $request, MediaLibrary $library): JsonResponse
    {
        $this->authorizeMedia('upload');

        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:'.self::MAX_UPLOADS],
            'folder_id' => ['nullable', 'integer', Rule::exists(MediaFolder::class, 'id')],
            'images_only' => ['boolean'],
        ], [
            'files.required' => '请选择要上传的文件。',
            'files.max' => '一次最多上传 '.self::MAX_UPLOADS.' 个文件。',
        ]);

        $folder = $request->filled('folder_id') ? MediaFolder::query()->find($request->integer('folder_id')) : null;
        $imagesOnly = $request->boolean('images_only');
        $uploaded = [];
        $failed = [];

        foreach ((array) $request->file('files') as $upload) {
            $name = $upload instanceof UploadedFile ? $upload->getClientOriginalName() : '文件';
            $validator = Validator::make(['file' => $upload], ['file' => ['required', MediaLibrary::uploadRule($imagesOnly)]], [], ['file' => '文件']);

            if ($validator->fails()) {
                $failed[] = ['name' => $name, 'message' => $validator->errors()->first('file')];

                continue;
            }

            try {
                $uploaded[] = self::fileJson($library->store($upload, $folder, $this->admin()));
            } catch (ValidationException $e) {
                $failed[] = ['name' => $name, 'message' => collect($e->errors())->flatten()->first()];
            }
        }

        return response()->json(['uploaded' => $uploaded, 'failed' => $failed], $uploaded === [] ? 422 : 201);
    }

    /**
     * 富文本编辑器里粘贴、拖入或上传的图片，统一放进根目录的 "Editor uploads" 文件夹。
     */
    public function editorUpload(Request $request, MediaLibrary $library): JsonResponse
    {
        $this->authorizeMedia('upload');
        $request->validate(['file' => ['required', MediaLibrary::uploadRule(true)]], [], ['file' => '图片']);

        $folder = MediaFolder::query()->firstOrCreate(['parent_id' => null, 'name' => 'Editor uploads']);

        return response()->json(['file' => self::fileJson($library->store($request->file('file'), $folder, $this->admin()))], 201);
    }

    /**
     * 只改显示名称，文件路径和外链不变，已经引用它的页面不受影响。
     */
    public function rename(Request $request, MediaFile $file, MediaLibrary $library): JsonResponse
    {
        $this->authorizeMedia('update');
        $request->validate(['name' => ['required', 'string', 'max:100']], [], ['name' => '文件名']);

        $library->renameFile($file, (string) $request->input('name'));

        return response()->json(['file' => self::fileJson($file->fresh())]);
    }

    public function move(Request $request, MediaLibrary $library): JsonResponse
    {
        $this->authorizeMedia('update');
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'folder_id' => ['nullable', 'integer', Rule::exists(MediaFolder::class, 'id')],
        ]);

        $folder = isset($data['folder_id']) ? MediaFolder::query()->find($data['folder_id']) : null;
        $count = $library->moveFiles(array_map('intval', $data['ids']), $folder);

        return response()->json([
            'moved' => $count,
            'message' => "已将 {$count} 个文件移动到「".($folder?->fullName() ?? '根目录').'」。',
        ]);
    }

    /**
     * 删除文件；仍在使用的文件会保留，并列出用在哪里（MediaLibrary::usages()）。
     */
    public function destroy(Request $request, MediaLibrary $library): JsonResponse
    {
        $this->authorizeMedia('delete');
        $data = $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer']]);

        $result = $library->deleteFiles(array_map('intval', $data['ids']));
        $kept = collect($result['kept'])->map(fn (array $usages, string $name) => ['name' => $name, 'usages' => array_slice($usages, 0, 5)])->values();

        return response()->json([
            'deleted' => $result['deleted'],
            'kept' => $kept,
            'message' => $kept->isEmpty()
                ? "已删除 {$result['deleted']} 个文件。"
                : "已删除 {$result['deleted']} 个文件；".$kept->count().' 个文件正在被使用，已保留。',
        ]);
    }

    public function storeFolder(Request $request, MediaLibrary $library): JsonResponse
    {
        $this->authorizeMedia('update');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'parent_id' => ['nullable', 'integer', Rule::exists(MediaFolder::class, 'id')],
        ], [], ['name' => '文件夹名称']);

        $parent = isset($data['parent_id']) ? MediaFolder::query()->find($data['parent_id']) : null;
        $folder = $library->createFolder($data['name'], $parent);

        return response()->json(['folder' => ['id' => $folder->id, 'parent_id' => $folder->parent_id, 'name' => $folder->name, 'files_count' => 0]], 201);
    }

    public function renameFolder(Request $request, MediaFolder $folder, MediaLibrary $library): JsonResponse
    {
        $this->authorizeMedia('update');
        $request->validate(['name' => ['required', 'string', 'max:100']], [], ['name' => '文件夹名称']);

        $library->renameFolder($folder, (string) $request->input('name'));

        return response()->json(['folder' => ['id' => $folder->id, 'name' => $folder->fresh()->name]]);
    }

    public function destroyFolder(MediaFolder $folder, MediaLibrary $library): JsonResponse
    {
        $this->authorizeMedia('delete');

        $library->deleteFolder($folder);

        return response()->json(['message' => '文件夹已删除。']);
    }

    /**
     * @return array<string, mixed>
     */
    public static function fileJson(MediaFile $file): array
    {
        return [
            'id' => $file->id,
            'name' => $file->name,
            'path' => $file->path,
            'url' => $file->url(),
            'mime_type' => $file->mime_type,
            'is_image' => $file->isImage(),
            'extension' => $file->extension(),
            'size' => $file->size,
            'human_size' => $file->humanSize(),
            'width' => $file->width,
            'height' => $file->height,
            'folder_id' => $file->media_folder_id,
            'created_at' => $file->created_at?->format('Y-m-d H:i'),
        ];
    }

    /**
     * view：浏览；upload：上传；update：重命名、移动、管理文件夹；delete：删除。
     */
    private function authorizeMedia(string $ability = 'viewAny'): void
    {
        $this->authorize($ability, MediaFile::class);
    }
}
