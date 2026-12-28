<?php

namespace App\Filament\Pages;

use App\Enums\AdminPermission;
use App\Models\Admin;
use App\Models\MediaFile;
use App\Models\MediaFolder;
use App\Services\Media\MediaLibrary;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use UnitEnum;

class FileManager extends Page
{
    use WithFileUploads;
    use WithPagination;

    protected static ?string $title = '媒体资产中心';

    protected static ?string $navigationLabel = '文件管理器';

    protected static ?string $slug = 'file-manager';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static string|UnitEnum|null $navigationGroup = '内容管理';

    protected static ?int $navigationSort = 0;

    protected string $view = 'filament.pages.file-manager';

    #[Url(as: 'folder')]
    public ?int $folderId = null;

    #[Url]
    public string $search = '';

    #[Url(as: 'scope')]
    public string $scope = 'all';

    #[Url(as: 'type')]
    public string $typeFilter = 'all';

    #[Url(as: 'sort')]
    public string $sortBy = 'latest';

    public string $viewMode = 'grid';

    public ?int $detailFileId = null;

    public string $detailRename = '';

    public string $previewBg = 'checker';

    /**
     * @var array<int, mixed>
     */
    public array $uploads = [];

    /**
     * IDs of the files ticked for bulk actions.
     *
     * @var list<int>
     */
    public array $selected = [];

    public static function canAccess(): bool
    {
        $admin = auth('admin')->user();

        return $admin instanceof Admin && $admin->hasPermission(AdminPermission::ManageMedia);
    }

    public function mount(): void
    {
        if ($this->folderId !== null) {
            if (MediaFolder::query()->whereKey($this->folderId)->exists()) {
                $this->scope = 'folder';
            } else {
                $this->folderId = null;
                $this->scope = 'all';
            }
        }
    }

    public function openFolder(?int $folderId, string $scope = 'folder'): void
    {
        $this->folderId = $folderId;
        $this->scope = $folderId !== null ? 'folder' : $scope;
        $this->search = '';
        $this->selected = [];
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->selected = [];
        $this->resetPage();
    }

    public function updatedTypeFilter(): void
    {
        $this->selected = [];
        $this->resetPage();
    }

    public function updatedSortBy(): void
    {
        $this->resetPage();
    }

    public function updatedUploads(MediaLibrary $library): void
    {
        abort_unless(static::canAccess(), 403);

        $this->validate([
            'uploads.*' => [MediaLibrary::uploadRule(false)],
        ], [], ['uploads.*' => '文件']);

        $folder = $this->folder();
        $admin = auth('admin')->user();
        $count = 0;
        $failed = [];

        foreach ($this->uploads as $upload) {
            try {
                $library->store($upload, $folder, $admin instanceof Admin ? $admin : null);
                $count++;
            } catch (ValidationException $e) {
                $failed[] = $upload->getClientOriginalName().': '.collect($e->errors())->flatten()->first();
            }
        }

        $this->uploads = [];

        if ($count > 0) {
            Notification::make()->title("成功上传 {$count} 个文件")->success()->send();
        }

        if ($failed !== []) {
            Notification::make()
                ->title('部分文件上传失败')
                ->body(implode("\n", $failed))
                ->warning()
                ->persistent()
                ->send();
        }
    }

    public function openDetail(int $fileId): void
    {
        $file = MediaFile::query()->find($fileId);

        if (! $file) {
            return;
        }

        $this->detailFileId = $file->id;
        $this->detailRename = $file->name;
    }

    public function closeDetail(): void
    {
        $this->detailFileId = null;
        $this->detailRename = '';
    }

    public function renameDetailFile(MediaLibrary $library): void
    {
        if (! $this->detailFileId) {
            return;
        }

        $file = MediaFile::query()->findOrFail($this->detailFileId);

        try {
            $library->renameFile($file, $this->detailRename);
            Notification::make()->title('文件名称已更新')->success()->send();
        } catch (ValidationException $e) {
            Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
        }
    }

    public function toggleSelectAll(array $visibleIds): void
    {
        $visibleIds = array_map('intval', $visibleIds);

        if ($visibleIds !== [] && count(array_intersect($visibleIds, $this->selected)) === count($visibleIds)) {
            $this->selected = array_values(array_diff($this->selected, $visibleIds));
        } else {
            $this->selected = array_values(array_unique([...$this->selected, ...$visibleIds]));
        }
    }

    public function detailFile(): ?MediaFile
    {
        return $this->detailFileId
            ? MediaFile::query()->with('folder')->find($this->detailFileId)
            : null;
    }

    public function folder(): ?MediaFolder
    {
        return $this->folderId ? MediaFolder::query()->find($this->folderId) : null;
    }

    /**
     * @return array{total_files: int, total_size: string, total_folders: int, image_count: int, pdf_count: int, root_files_count: int}
     */
    public function stats(): array
    {
        $totalFiles = MediaFile::query()->count();
        $totalBytes = (int) MediaFile::query()->sum('size');
        $imageCount = MediaFile::query()->images()->count();
        $pdfCount = MediaFile::query()->where('mime_type', 'application/pdf')->count();
        $totalFolders = MediaFolder::query()->count();
        $rootFilesCount = MediaFile::query()->whereNull('media_folder_id')->count();

        return [
            'total_files' => $totalFiles,
            'total_size' => Number::fileSize($totalBytes, precision: 2),
            'total_folders' => $totalFolders,
            'image_count' => $imageCount,
            'pdf_count' => $pdfCount,
            'root_files_count' => $rootFilesCount,
        ];
    }

    /**
     * All folders grouped by parent_id for the left directory tree.
     *
     * @return Collection<int|string, Collection<int, MediaFolder>>
     */
    public function folderTree(): Collection
    {
        return MediaFolder::query()
            ->withCount(['files', 'children'])
            ->orderBy('name')
            ->get()
            ->groupBy(fn (MediaFolder $folder) => $folder->parent_id ?? 'root');
    }

    /**
     * @return Collection<int, MediaFolder>
     */
    public function folders(): Collection
    {
        if ($this->search !== '' || $this->scope === 'root') {
            return collect();
        }

        return MediaFolder::query()
            ->where('parent_id', $this->folderId)
            ->withCount(['files', 'children'])
            ->orderBy('name')
            ->get();
    }

    /**
     * Files in the active scope, or matching the search/type filters.
     */
    public function files(): LengthAwarePaginator
    {
        $query = MediaFile::query()
            ->with('folder')
            ->when($this->typeFilter === 'image', fn ($q) => $q->images())
            ->when($this->typeFilter === 'pdf', fn ($q) => $q->where('mime_type', 'application/pdf'));

        if ($this->search !== '') {
            $query->where('name', 'like', '%'.addcslashes($this->search, '%_\\').'%');
        } elseif ($this->folderId !== null) {
            $query->where('media_folder_id', $this->folderId);
        } elseif ($this->scope === 'root') {
            $query->whereNull('media_folder_id');
        }

        match ($this->sortBy) {
            'name' => $query->orderBy('name'),
            'size' => $query->orderByDesc('size'),
            default => $query->latest('id'),
        };

        return $query->paginate(48);
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->createFolderAction(),
            $this->uploadAction(),
        ];
    }

    public function createFolderAction(): Action
    {
        return Action::make('createFolder')
            ->label('新建文件夹')
            ->icon(Heroicon::OutlinedFolderPlus)
            ->color('gray')
            ->modalHeading('新建文件夹')
            ->schema([TextInput::make('name')->label('文件夹名称')->required()->maxLength(100)])
            ->action(function (array $data, Action $action): void {
                $this->library(fn (MediaLibrary $library) => $library->createFolder($data['name'], $this->folder()), $action);
                Notification::make()->title('文件夹创建成功。')->success()->send();
            });
    }

    public function uploadAction(): Action
    {
        return Action::make('upload')
            ->label('上传文件')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->modalHeading('上传文件到当前目录')
            ->modalDescription('支持图片（JPG、PNG、GIF、WebP、AVIF）和 PDF 文档，单文件最大 '.(MediaLibrary::MAX_KILOBYTES / 1024).' MB，支持多选或拖拽。')
            ->schema([
                FileUpload::make('files')
                    ->hiddenLabel()
                    ->multiple()
                    ->maxFiles(50)
                    ->storeFiles(false)
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif', 'application/pdf'])
                    ->maxSize(MediaLibrary::MAX_KILOBYTES)
                    ->required(),
            ])
            ->modalSubmitActionLabel('开始上传')
            ->action(function (array $data, MediaLibrary $library): void {
                $folder = $this->folder();
                $admin = auth('admin')->user();
                $count = 0;
                $failed = [];

                foreach ($data['files'] as $upload) {
                    try {
                        $library->store($upload, $folder, $admin instanceof Admin ? $admin : null);
                        $count++;
                    } catch (ValidationException $e) {
                        $failed[] = $upload->getClientOriginalName().': '.collect($e->errors())->flatten()->first();
                    }
                }

                $notification = Notification::make()->title("已上传 {$count} 个文件。");
                $failed === []
                    ? $notification->success()->send()
                    : $notification->warning()->body(implode("\n", $failed))->persistent()->send();
            });
    }

    public function renameFolderAction(): Action
    {
        return Action::make('renameFolder')
            ->label('重命名')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->iconButton()
            ->color('gray')
            ->modalHeading('重命名文件夹')
            ->fillForm(fn (array $arguments) => ['name' => MediaFolder::query()->find($arguments['folder'] ?? 0)?->name])
            ->schema([TextInput::make('name')->label('文件夹名称')->required()->maxLength(100)])
            ->action(function (array $arguments, array $data, Action $action): void {
                $folder = MediaFolder::query()->findOrFail($arguments['folder']);
                $this->library(fn (MediaLibrary $library) => $library->renameFolder($folder, $data['name']), $action);
                Notification::make()->title('文件夹已重命名。')->success()->send();
            });
    }

    public function deleteFolderAction(): Action
    {
        return Action::make('deleteFolder')
            ->label('删除')
            ->icon(Heroicon::OutlinedTrash)
            ->iconButton()
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('删除文件夹')
            ->modalDescription('仅允许删除空文件夹。')
            ->action(function (array $arguments): void {
                try {
                    app(MediaLibrary::class)->deleteFolder(MediaFolder::query()->findOrFail($arguments['folder']));
                    Notification::make()->title('文件夹已删除。')->success()->send();
                } catch (ValidationException $e) {
                    Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
                }
            });
    }

    public function renameFileAction(): Action
    {
        return Action::make('renameFile')
            ->label('重命名')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->iconButton()
            ->color('gray')
            ->modalHeading('重命名文件')
            ->fillForm(fn (array $arguments) => ['name' => MediaFile::query()->find($arguments['file'] ?? 0)?->name])
            ->schema([
                TextInput::make('name')
                    ->label('显示名称')
                    ->required()
                    ->maxLength(100)
                    ->helperText('仅修改显示名称，文件实际路径与外链地址保持不变，已引用页面不受影响。'),
            ])
            ->action(function (array $arguments, array $data, Action $action): void {
                $file = MediaFile::query()->findOrFail($arguments['file']);
                $this->library(fn (MediaLibrary $library) => $library->renameFile($file, $data['name']), $action);
                Notification::make()->title('文件已重命名。')->success()->send();
            });
    }

    public function moveFileAction(): Action
    {
        return $this->configureMove(Action::make('moveFile')->label('移动')->iconButton())
            ->action(fn (array $arguments, array $data) => $this->move([(int) $arguments['file']], $data['folder'] ?? null));
    }

    public function moveSelectedAction(): Action
    {
        return $this->configureMove(Action::make('moveSelected')->label('移动到...'))
            ->action(fn (array $data) => $this->move($this->selected, $data['folder'] ?? null));
    }

    public function deleteFileAction(): Action
    {
        return $this->configureDelete(Action::make('deleteFile')->label('删除')->iconButton())
            ->action(fn (array $arguments) => $this->delete([(int) $arguments['file']]));
    }

    public function deleteSelectedAction(): Action
    {
        return $this->configureDelete(Action::make('deleteSelected')->label('删除所选'))
            ->action(fn () => $this->delete($this->selected));
    }

    private function configureMove(Action $action): Action
    {
        return $action
            ->icon(Heroicon::OutlinedFolderArrowDown)
            ->color('gray')
            ->modalHeading('移动文件')
            ->schema([
                Select::make('folder')
                    ->label('目标文件夹')
                    ->placeholder('根目录（未归类）')
                    ->options(fn () => MediaFolder::options())
                    ->searchable(),
            ]);
    }

    private function configureDelete(Action $action): Action
    {
        return $action
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('删除文件')
            ->modalDescription('删除后无法恢复；仍被商品、分类、品牌或页面引用的文件将被自动保留。');
    }

    /**
     * @param  list<int>  $ids
     */
    private function move(array $ids, mixed $folderId): void
    {
        $target = filled($folderId) ? MediaFolder::query()->findOrFail($folderId) : null;
        $count = app(MediaLibrary::class)->moveFiles($ids, $target);
        $this->selected = [];

        Notification::make()->title("已将 {$count} 个文件移动至「".($target?->fullName() ?? '根目录').'」。')->success()->send();
    }

    /**
     * Files still used by a product, category, brand or page are kept.
     *
     * @param  list<int>  $ids
     */
    private function delete(array $ids): void
    {
        $result = app(MediaLibrary::class)->deleteFiles($ids);
        $this->selected = [];

        if ($this->detailFileId && in_array($this->detailFileId, $ids, true) && ! MediaFile::query()->whereKey($this->detailFileId)->exists()) {
            $this->closeDetail();
        }

        if ($result['kept'] === []) {
            Notification::make()->title("已删除 {$result['deleted']} 个文件。")->success()->send();

            return;
        }

        Notification::make()
            ->title("已删除 {$result['deleted']} 个文件；以下 ".count($result['kept']).' 个文件正在被引用，已自动保留：')
            ->body(collect($result['kept'])->map(fn (array $usages, string $name) => "{$name}: ".implode(', ', array_slice($usages, 0, 3)))->implode("\n"))
            ->warning()
            ->persistent()
            ->send();
    }

    /**
     * Shows a library validation error on the action form.
     *
     * @param  callable(MediaLibrary): mixed  $operation
     */
    private function library(callable $operation, Action $action): void
    {
        try {
            $operation(app(MediaLibrary::class));
        } catch (ValidationException $e) {
            Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
            $action->halt();
        }
    }
}
