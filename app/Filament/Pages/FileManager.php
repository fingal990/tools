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
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use UnitEnum;

class FileManager extends Page
{
    use WithPagination;

    protected static ?string $title = 'File manager';

    protected static ?string $slug = 'file-manager';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?int $navigationSort = 0;

    protected string $view = 'filament.pages.file-manager';

    #[Url(as: 'folder')]
    public ?int $folderId = null;

    #[Url]
    public string $search = '';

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
        if ($this->folderId !== null && ! MediaFolder::query()->whereKey($this->folderId)->exists()) {
            $this->folderId = null;
        }
    }

    public function openFolder(?int $folderId): void
    {
        $this->folderId = $folderId;
        $this->search = '';
        $this->selected = [];
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->selected = [];
        $this->resetPage();
    }

    public function folder(): ?MediaFolder
    {
        return $this->folderId ? MediaFolder::query()->find($this->folderId) : null;
    }

    /**
     * @return Collection<int, MediaFolder>
     */
    public function folders(): Collection
    {
        if ($this->search !== '') {
            return collect();
        }

        return MediaFolder::query()
            ->where('parent_id', $this->folderId)
            ->withCount(['files', 'children'])
            ->orderBy('name')
            ->get();
    }

    /**
     * Files in this folder, or matching the search in all folders.
     */
    public function files(): LengthAwarePaginator
    {
        return MediaFile::query()
            ->with('folder')
            ->when(
                $this->search !== '',
                fn ($query) => $query->where('name', 'like', '%'.addcslashes($this->search, '%_\\').'%'),
                fn ($query) => $query->where('media_folder_id', $this->folderId),
            )
            ->latest('id')
            ->paginate(48);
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
            ->label('New folder')
            ->icon(Heroicon::OutlinedFolderPlus)
            ->color('gray')
            ->schema([TextInput::make('name')->label('Folder name')->required()->maxLength(100)])
            ->action(function (array $data, Action $action): void {
                $this->library(fn (MediaLibrary $library) => $library->createFolder($data['name'], $this->folder()), $action);
                Notification::make()->title('Folder created.')->success()->send();
            });
    }

    public function uploadAction(): Action
    {
        return Action::make('upload')
            ->label('Upload files')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->modalDescription('Images (JPG, PNG, GIF, WebP, AVIF) and PDF, up to '.(MediaLibrary::MAX_KILOBYTES / 1024).' MB each. You can select or drop many files at once.')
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
            ->modalSubmitActionLabel('Upload')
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

                $notification = Notification::make()->title("Uploaded {$count} ".str('file')->plural($count).'.');
                $failed === []
                    ? $notification->success()->send()
                    : $notification->warning()->body(implode("\n", $failed))->persistent()->send();
            });
    }

    public function renameFolderAction(): Action
    {
        return Action::make('renameFolder')
            ->label('Rename')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->iconButton()
            ->color('gray')
            ->fillForm(fn (array $arguments) => ['name' => MediaFolder::query()->find($arguments['folder'] ?? 0)?->name])
            ->schema([TextInput::make('name')->label('Folder name')->required()->maxLength(100)])
            ->action(function (array $arguments, array $data, Action $action): void {
                $folder = MediaFolder::query()->findOrFail($arguments['folder']);
                $this->library(fn (MediaLibrary $library) => $library->renameFolder($folder, $data['name']), $action);
                Notification::make()->title('Folder renamed.')->success()->send();
            });
    }

    public function deleteFolderAction(): Action
    {
        return Action::make('deleteFolder')
            ->label('Delete')
            ->icon(Heroicon::OutlinedTrash)
            ->iconButton()
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription('Only empty folders can be deleted.')
            ->action(function (array $arguments): void {
                try {
                    app(MediaLibrary::class)->deleteFolder(MediaFolder::query()->findOrFail($arguments['folder']));
                    Notification::make()->title('Folder deleted.')->success()->send();
                } catch (ValidationException $e) {
                    Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
                }
            });
    }

    public function renameFileAction(): Action
    {
        return Action::make('renameFile')
            ->label('Rename')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->iconButton()
            ->color('gray')
            ->fillForm(fn (array $arguments) => ['name' => MediaFile::query()->find($arguments['file'] ?? 0)?->name])
            ->schema([
                TextInput::make('name')
                    ->label('File name')
                    ->required()
                    ->maxLength(100)
                    ->helperText('The file type stays the same. The link to the file does not change, so pages using it keep working.'),
            ])
            ->action(function (array $arguments, array $data, Action $action): void {
                $file = MediaFile::query()->findOrFail($arguments['file']);
                $this->library(fn (MediaLibrary $library) => $library->renameFile($file, $data['name']), $action);
                Notification::make()->title('File renamed.')->success()->send();
            });
    }

    public function moveFileAction(): Action
    {
        return $this->configureMove(Action::make('moveFile')->label('Move')->iconButton())
            ->action(fn (array $arguments, array $data) => $this->move([(int) $arguments['file']], $data['folder'] ?? null));
    }

    public function moveSelectedAction(): Action
    {
        return $this->configureMove(Action::make('moveSelected')->label('Move selected'))
            ->action(fn (array $data) => $this->move($this->selected, $data['folder'] ?? null));
    }

    public function deleteFileAction(): Action
    {
        return $this->configureDelete(Action::make('deleteFile')->label('Delete')->iconButton())
            ->action(fn (array $arguments) => $this->delete([(int) $arguments['file']]));
    }

    public function deleteSelectedAction(): Action
    {
        return $this->configureDelete(Action::make('deleteSelected')->label('Delete selected'))
            ->action(fn () => $this->delete($this->selected));
    }

    private function configureMove(Action $action): Action
    {
        return $action
            ->icon(Heroicon::OutlinedFolderArrowDown)
            ->color('gray')
            ->modalHeading('Move files')
            ->schema([
                Select::make('folder')
                    ->label('Move to')
                    ->placeholder('Top level (no folder)')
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
            ->modalHeading('Delete files')
            ->modalDescription('Deleted files cannot be restored. Files still used by a product, category, brand or page are kept.');
    }

    /**
     * @param  list<int>  $ids
     */
    private function move(array $ids, mixed $folderId): void
    {
        $target = filled($folderId) ? MediaFolder::query()->findOrFail($folderId) : null;
        $count = app(MediaLibrary::class)->moveFiles($ids, $target);
        $this->selected = [];

        Notification::make()->title("Moved {$count} ".str('file')->plural($count).' to '.($target?->fullName() ?? 'the top level').'.')->success()->send();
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

        if ($result['kept'] === []) {
            Notification::make()->title("Deleted {$result['deleted']} ".str('file')->plural($result['deleted']).'.')->success()->send();

            return;
        }

        Notification::make()
            ->title("Deleted {$result['deleted']}. Kept ".count($result['kept']).' still in use:')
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
