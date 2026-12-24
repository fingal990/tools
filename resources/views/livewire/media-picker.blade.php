<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <nav aria-label="Folder" class="flex flex-wrap items-center gap-1 text-sm">
            <button type="button" wire:click="openFolder(null)" class="font-medium text-primary-600 hover:underline">All files</button>
            @foreach ($trail as $crumb)
                <span class="text-gray-400">/</span>
                <button type="button" wire:click="openFolder({{ $crumb->id }})" @class(['font-medium hover:underline', 'text-primary-600' => ! $loop->last])>{{ $crumb->name }}</button>
            @endforeach
        </nav>

        <div class="w-full sm:w-64">
            <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
                <x-filament::input type="search" wire:model.live.debounce.400ms="search" placeholder="Search by name" wire:keydown.enter.prevent />
            </x-filament::input.wrapper>
        </div>
    </div>

    <div class="flex flex-wrap items-start gap-3">
        <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg bg-primary-600 px-3 py-2 text-sm font-semibold text-white hover:bg-primary-500">
            <x-filament::icon icon="heroicon-o-arrow-up-tray" class="h-5 w-5" />
            Upload to this folder
            <input type="file" wire:model="uploads" multiple class="sr-only" accept="{{ $imagesOnly ? 'image/jpeg,image/png,image/gif,image/webp,image/avif' : 'image/jpeg,image/png,image/gif,image/webp,image/avif,application/pdf' }}">
        </label>

        <div class="flex items-start gap-2">
            <div>
                <x-filament::input.wrapper :valid="! $errors->has('newFolder')">
                    <x-filament::input type="text" wire:model="newFolder" placeholder="New folder name" maxlength="100" wire:keydown.enter.prevent="createFolder" />
                </x-filament::input.wrapper>
                @error('newFolder')
                    <p class="mt-1 text-sm text-danger-600">{{ $message }}</p>
                @enderror
            </div>
            <x-filament::button color="gray" wire:click="createFolder" icon="heroicon-o-folder-plus">Create</x-filament::button>
        </div>

        <span wire:loading wire:target="uploads" class="py-2 text-sm text-gray-500">Uploading…</span>
    </div>

    @error('uploads.*')
        <p class="text-sm text-danger-600">{{ $message }}</p>
    @enderror
    @error('uploads')
        <p class="text-sm text-danger-600">{{ $message }}</p>
    @enderror

    @if ($folders->isNotEmpty())
        <ul class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-6">
            @foreach ($folders as $folder)
                <li wire:key="picker-folder-{{ $folder->id }}">
                    <button type="button" wire:click="openFolder({{ $folder->id }})" class="flex w-full items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-left text-sm hover:bg-gray-50 dark:border-white/10 dark:hover:bg-white/5">
                        <x-filament::icon icon="heroicon-o-folder" class="h-5 w-5 shrink-0 text-amber-500" />
                        <span class="truncate">{{ $folder->name }}</span>
                    </button>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($files->isEmpty())
        <p class="rounded-lg border border-dashed border-gray-300 px-6 py-10 text-center text-sm text-gray-500 dark:border-white/10">
            {{ $search !== '' ? 'No files match your search.' : 'No files here yet. Upload some above.' }}
        </p>
    @else
        <ul class="grid max-h-[50vh] grid-cols-3 gap-3 overflow-y-auto sm:grid-cols-4 lg:grid-cols-6">
            @foreach ($files as $file)
                @php($isPicked = in_array($file->path, $picked, true))
                <li wire:key="picker-file-{{ $file->id }}">
                    <button
                        type="button"
                        wire:click="toggle(@js($file->path))"
                        aria-pressed="{{ $isPicked ? 'true' : 'false' }}"
                        @class([
                            'block w-full overflow-hidden rounded-lg border text-left',
                            'border-primary-500 ring-2 ring-primary-500' => $isPicked,
                            'border-gray-200 hover:border-gray-400 dark:border-white/10' => ! $isPicked,
                        ])
                    >
                        <span class="flex aspect-square items-center justify-center bg-gray-100 dark:bg-gray-800">
                            @if ($file->isImage())
                                <img src="{{ $file->url() }}" alt="" loading="lazy" class="h-full w-full object-contain">
                            @else
                                <span class="text-xs font-semibold text-gray-500">{{ $file->extension() }}</span>
                            @endif
                        </span>
                        <span class="block truncate px-2 py-1 text-xs" title="{{ $file->name }}">{{ $file->name }}</span>
                    </button>
                </li>
            @endforeach
        </ul>

        @if ($hasMore)
            <div class="text-center">
                <x-filament::button color="gray" size="sm" wire:click="loadMore">Show more</x-filament::button>
            </div>
        @endif
    @endif

    <div class="flex items-center justify-end gap-3 border-t border-gray-200 pt-4 dark:border-white/10">
        <span class="text-sm text-gray-500">{{ count($picked) }} selected</span>
        <x-filament::button color="gray" x-on:click="$dispatch('close-modal', { id: @js($modalId) })">Cancel</x-filament::button>
        <x-filament::button wire:click="confirm" :disabled="$picked === []">{{ $multiple ? 'Add selected' : 'Use this file' }}</x-filament::button>
    </div>
</div>
