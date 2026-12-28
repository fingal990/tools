<?php

namespace App\Livewire;

use App\Enums\AdminPermission;
use App\Models\Admin;
use App\Models\MediaFile;
use App\Models\MediaFolder;
use App\Services\Media\MediaLibrary;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * File picker shown in a modal by the MediaPicker form field. Browses the
 * same library as the File manager page, and can upload into it.
 */
class MediaPicker extends Component
{
    use WithFileUploads;

    private const PAGE_SIZE = 48;

    /**
     * State path of the form field that receives the chosen files.
     */
    #[Locked]
    public string $field = '';

    #[Locked]
    public string $modalId = '';

    #[Locked]
    public bool $multiple = false;

    #[Locked]
    public bool $imagesOnly = true;

    public ?int $folderId = null;

    public string $scope = 'all';

    public string $typeFilter = 'all';

    public string $sortBy = 'latest';

    public string $viewMode = 'grid';

    public string $search = '';

    public int $limit = self::PAGE_SIZE;

    /**
     * Paths ticked in this modal.
     *
     * @var list<string>
     */
    public array $picked = [];

    /**
     * @var array<int, mixed>
     */
    public array $uploads = [];

    public string $newFolder = '';

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function openFolder(?int $folderId, string $scope = 'folder'): void
    {
        $this->folderId = $folderId;
        $this->scope = $folderId !== null ? 'folder' : $scope;
        $this->search = '';
        $this->limit = self::PAGE_SIZE;
    }

    public function loadMore(): void
    {
        $this->limit += self::PAGE_SIZE;
    }

    public function toggle(string $path): void
    {
        if (! $this->multiple) {
            $this->picked = [$path];
            $this->confirm();

            return;
        }

        if (in_array($path, $this->picked, true)) {
            $this->picked = array_values(array_diff($this->picked, [$path]));

            return;
        }

        $this->picked = [...$this->picked, $path];
    }

    public function createFolder(MediaLibrary $library): void
    {
        $this->authorizeAccess();

        try {
            $folder = $library->createFolder($this->newFolder, $this->currentFolder());
        } catch (ValidationException $e) {
            $this->addError('newFolder', collect($e->errors())->flatten()->first());

            return;
        }

        $this->newFolder = '';
        $this->openFolder($folder->id);
    }

    /**
     * Runs as soon as files are dropped or chosen; new files are ticked.
     */
    public function updatedUploads(MediaLibrary $library): void
    {
        $this->authorizeAccess();

        $this->validate(['uploads.*' => [MediaLibrary::uploadRule($this->imagesOnly)]], [], ['uploads.*' => '文件']);

        $admin = auth('admin')->user();

        foreach ($this->uploads as $upload) {
            try {
                $file = $library->store($upload, $this->currentFolder(), $admin instanceof Admin ? $admin : null);
            } catch (ValidationException $e) {
                $this->addError('uploads', collect($e->errors())->flatten()->first());

                continue;
            }

            $this->picked = $this->multiple ? [...$this->picked, $file->path] : [$file->path];
        }

        $this->uploads = [];
        $this->search = '';

        if (! $this->multiple && $this->picked !== []) {
            $this->confirm();
        }
    }

    /**
     * Sends the ticked files to the form field and closes the modal.
     */
    public function confirm(): void
    {
        $files = MediaFile::query()->whereIn('path', $this->picked)->get()->keyBy('path');

        $this->dispatch('media-picked',
            field: $this->field,
            files: collect($this->picked)
                ->filter(fn (string $path) => $files->has($path))
                ->map(fn (string $path) => self::item($files->get($path)))
                ->values()
                ->all(),
        );

        $this->dispatch('close-modal', id: $this->modalId);
        $this->picked = [];
    }

    /**
     * @return array{path: string, url: string, name: string, image: bool}
     */
    public static function item(MediaFile $file): array
    {
        return ['path' => $file->path, 'url' => $file->url(), 'name' => $file->name, 'image' => $file->isImage()];
    }

    public function render(): View
    {
        $current = $this->currentFolder();

        $query = MediaFile::query()
            ->with('folder')
            ->when($this->imagesOnly || $this->typeFilter === 'image', fn ($q) => $q->images())
            ->when(! $this->imagesOnly && $this->typeFilter === 'pdf', fn ($q) => $q->where('mime_type', 'application/pdf'));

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

        $files = $query->limit($this->limit + 1)->get();

        $tree = MediaFolder::query()
            ->withCount(['files', 'children'])
            ->orderBy('name')
            ->get()
            ->groupBy(fn (MediaFolder $folder) => $folder->parent_id ?? 'root');

        return view('livewire.media-picker', [
            'current' => $current,
            'trail' => $current?->trail() ?? collect(),
            'tree' => $tree,
            'totalFiles' => MediaFile::query()->when($this->imagesOnly, fn ($q) => $q->images())->count(),
            'rootFilesCount' => MediaFile::query()->when($this->imagesOnly, fn ($q) => $q->images())->whereNull('media_folder_id')->count(),
            'folders' => $this->search === '' && $this->scope !== 'root' ? $this->subfolders() : collect(),
            'files' => $files->take($this->limit),
            'hasMore' => $files->count() > $this->limit,
        ]);
    }

    /**
     * @return Collection<int, MediaFolder>
     */
    private function subfolders(): Collection
    {
        return MediaFolder::query()->where('parent_id', $this->folderId)->orderBy('name')->get();
    }

    private function currentFolder(): ?MediaFolder
    {
        return $this->folderId ? MediaFolder::query()->find($this->folderId) : null;
    }

    private function authorizeAccess(): void
    {
        $admin = auth('admin')->user();

        abort_unless($admin instanceof Admin && $admin->hasPermission(AdminPermission::ManageMedia), 403);
    }
}
