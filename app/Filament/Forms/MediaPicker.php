<?php

namespace App\Filament\Forms;

use App\Enums\AdminPermission;
use App\Livewire\MediaPicker as MediaPickerComponent;
use App\Models\Admin;
use App\Models\MediaFile;
use App\Services\Media\MediaLibrary;
use Closure;
use Filament\Forms\Components\Field;
use Illuminate\Support\Facades\Storage;

/**
 * Form field that chooses files from the shared file manager. Stores the
 * file path (single) or a list of paths (multiple), like FileUpload did.
 */
class MediaPicker extends Field
{
    protected string $view = 'filament.forms.components.media-picker';

    protected bool|Closure $isMultiple = false;

    protected bool|Closure $isImagesOnly = true;

    protected int|Closure|null $maxItems = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->afterStateHydrated(function (MediaPicker $component, mixed $state): void {
            if ($component->isMultiple()) {
                $component->state(array_values(array_filter((array) $state, 'is_string')));
            } elseif (! is_string($state) || $state === '') {
                $component->state(null);
            }
        });

        $this->dehydrateStateUsing(function (MediaPicker $component, mixed $state): mixed {
            if ($component->isMultiple()) {
                return array_values(array_unique(array_filter((array) $state, 'is_string')));
            }

            return is_string($state) && $state !== '' ? $state : null;
        });

        $this->rule(fn (MediaPicker $component) => function (string $attribute, mixed $value, Closure $fail) use ($component): void {
            $paths = array_filter((array) $value, fn ($path) => $path !== null && $path !== '');

            if (($max = $component->getMaxItems()) !== null && count($paths) > $max) {
                $fail("Choose at most {$max} files.");

                return;
            }

            foreach ($paths as $path) {
                $extension = strtolower(pathinfo((string) $path, PATHINFO_EXTENSION));
                $allowed = $component->isImagesOnly() ? MediaLibrary::IMAGE_EXTENSIONS : MediaLibrary::EXTENSIONS;

                if (! is_string($path) || str_contains($path, '..') || ! in_array($extension, $allowed, true)
                    || ! Storage::disk(MediaFile::DISK)->exists($path)) {
                    $fail('Choose files from the file manager.');

                    return;
                }
            }
        });
    }

    public function multiple(bool|Closure $condition = true): static
    {
        $this->isMultiple = $condition;

        return $this;
    }

    /**
     * Allow PDFs as well as images.
     */
    public function anyFile(bool|Closure $condition = true): static
    {
        $this->isImagesOnly = fn () => ! $this->evaluate($condition);

        return $this;
    }

    public function maxItems(int|Closure|null $count): static
    {
        $this->maxItems = $count;

        return $this;
    }

    public function isMultiple(): bool
    {
        return (bool) $this->evaluate($this->isMultiple);
    }

    public function isImagesOnly(): bool
    {
        return (bool) $this->evaluate($this->isImagesOnly);
    }

    public function getMaxItems(): ?int
    {
        return $this->evaluate($this->maxItems);
    }

    /**
     * Whether the signed-in admin may open the file manager.
     */
    public function canBrowse(): bool
    {
        $admin = auth('admin')->user();

        return $admin instanceof Admin && $admin->hasPermission(AdminPermission::ManageMedia);
    }

    public function getModalId(): string
    {
        return 'media-picker-'.md5($this->getStatePath());
    }

    /**
     * Preview data for the files currently chosen: path => item.
     *
     * @return array<string, array{path: string, url: string, name: string, image: bool}>
     */
    public function getMediaItems(): array
    {
        $paths = array_values(array_filter((array) $this->getState(), 'is_string'));

        if ($paths === []) {
            return [];
        }

        $known = MediaFile::query()->whereIn('path', $paths)->get()->keyBy('path');
        $items = [];

        foreach ($paths as $path) {
            $file = $known->get($path);

            $items[$path] = $file ? MediaPickerComponent::item($file) : [
                'path' => $path,
                'url' => Storage::disk(MediaFile::DISK)->url($path),
                'name' => basename($path),
                'image' => in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), MediaLibrary::IMAGE_EXTENSIONS, true),
            ];
        }

        return $items;
    }
}
