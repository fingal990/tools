@php
    $current = $this->folder();
    $folders = $this->folders();
    $files = $this->files();
@endphp

<x-filament-panels::page>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <nav aria-label="Folder" class="flex flex-wrap items-center gap-1 text-sm">
            <button type="button" wire:click="openFolder(null)" class="font-medium text-primary-600 hover:underline">All files</button>
            @foreach ($current?->trail() ?? [] as $crumb)
                <span class="text-gray-400">/</span>
                @if ($loop->last)
                    <span class="font-medium text-gray-950 dark:text-white">{{ $crumb->name }}</span>
                @else
                    <button type="button" wire:click="openFolder({{ $crumb->id }})" class="font-medium text-primary-600 hover:underline">{{ $crumb->name }}</button>
                @endif
            @endforeach
        </nav>

        <div class="w-full sm:w-72">
            <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
                <x-filament::input type="search" wire:model.live.debounce.400ms="search" placeholder="Search all files by name" />
            </x-filament::input.wrapper>
        </div>
    </div>

    @if ($selected !== [])
        <div class="flex flex-wrap items-center gap-3 rounded-lg bg-primary-50 px-4 py-2 text-sm dark:bg-white/5">
            <span>{{ count($selected) }} selected</span>
            {{ $this->moveSelectedAction }}
            {{ $this->deleteSelectedAction }}
            <button type="button" wire:click="$set('selected', [])" class="text-gray-600 hover:underline dark:text-gray-300">Clear</button>
        </div>
    @endif

    @if ($folders->isNotEmpty())
        <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
            @foreach ($folders as $folder)
                <li wire:key="folder-{{ $folder->id }}" class="flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2 dark:border-white/10 dark:bg-gray-900">
                    <button type="button" wire:click="openFolder({{ $folder->id }})" class="flex min-w-0 flex-1 items-center gap-2 text-left">
                        <x-filament::icon icon="heroicon-o-folder" class="h-6 w-6 shrink-0 text-amber-500" />
                        <span class="min-w-0">
                            <span class="block truncate text-sm font-medium">{{ $folder->name }}</span>
                            <span class="block text-xs text-gray-500">{{ $folder->files_count }} {{ str('file')->plural($folder->files_count) }}@if ($folder->children_count), {{ $folder->children_count }} {{ str('folder')->plural($folder->children_count) }}@endif</span>
                        </span>
                    </button>
                    {{ ($this->renameFolderAction)(['folder' => $folder->id]) }}
                    {{ ($this->deleteFolderAction)(['folder' => $folder->id]) }}
                </li>
            @endforeach
        </ul>
    @endif

    @if ($files->isEmpty())
        <div class="rounded-lg border border-dashed border-gray-300 px-6 py-12 text-center text-sm text-gray-500 dark:border-white/10">
            @if ($search !== '')
                No files match “{{ $search }}”.
            @else
                This folder has no files yet. Use “Upload files” to add some.
            @endif
        </div>
    @else
        <ul class="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-6">
            @foreach ($files as $file)
                <li wire:key="file-{{ $file->id }}" @class([
                    'overflow-hidden rounded-lg border bg-white dark:bg-gray-900',
                    'border-primary-500 ring-2 ring-primary-500' => in_array($file->id, $selected, true),
                    'border-gray-200 dark:border-white/10' => ! in_array($file->id, $selected, true),
                ])>
                    <label class="relative block aspect-square cursor-pointer bg-gray-100 dark:bg-gray-800">
                        <input type="checkbox" wire:model.live="selected" value="{{ $file->id }}" class="absolute left-2 top-2 z-10 rounded border-gray-300" aria-label="Select {{ $file->name }}">
                        @if ($file->isImage())
                            <img src="{{ $file->url() }}" alt="" loading="lazy" class="h-full w-full object-contain">
                        @else
                            <span class="flex h-full flex-col items-center justify-center gap-1 text-gray-500">
                                <x-filament::icon icon="heroicon-o-document" class="h-10 w-10" />
                                <span class="text-xs font-semibold">{{ $file->extension() }}</span>
                            </span>
                        @endif
                    </label>
                    <div class="space-y-1 p-2">
                        <p class="truncate text-sm font-medium" title="{{ $file->name }}">{{ $file->name }}</p>
                        <p class="text-xs text-gray-500">
                            {{ $file->humanSize() }}@if ($file->width) · {{ $file->width }}×{{ $file->height }}@endif
                            @if ($search !== '')
                                <br>{{ $file->folder?->fullName() ?? 'Top level' }}
                            @endif
                        </p>
                        <div class="flex items-center gap-1">
                            <x-filament::icon-button
                                icon="heroicon-o-link"
                                color="gray"
                                label="Copy link"
                                x-on:click="navigator.clipboard.writeText(@js($file->url()))"
                            />
                            {{ ($this->renameFileAction)(['file' => $file->id]) }}
                            {{ ($this->moveFileAction)(['file' => $file->id]) }}
                            {{ ($this->deleteFileAction)(['file' => $file->id]) }}
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>

        <x-filament::pagination :paginator="$files" />
    @endif
</x-filament-panels::page>
