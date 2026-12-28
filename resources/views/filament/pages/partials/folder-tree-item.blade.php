@php
    $children = $tree->get($folder->id, collect());
    $isCurrent = $currentFolderId === $folder->id;
@endphp

<div x-data="{ open: {{ $isCurrent ? 'true' : 'false' }} }" class="space-y-0.5">
    <div
        @class([
            'flex items-center justify-between rounded-xl px-2 py-1.5 transition',
            'bg-sky-50 text-sky-700 ring-1 ring-sky-200' => $isCurrent,
            'text-slate-700 hover:bg-slate-100' => ! $isCurrent,
        ])
        style="padding-left: {{ 8 + $depth * 14 }}px;"
    >
        <div class="flex min-w-0 flex-1 items-center gap-1.5">
            @if ($children->isNotEmpty())
                <button type="button" x-on:click="open = !open" class="rounded p-0.5 text-slate-400 hover:text-slate-700">
                    <span x-show="!open" class="inline-block text-[10px]">▸</span>
                    <span x-show="open" class="inline-block text-[10px]">▾</span>
                </button>
            @else
                <span class="inline-block w-3"></span>
            @endif

            <button
                type="button"
                wire:click="openFolder({{ $folder->id }})"
                class="flex min-w-0 flex-1 items-center gap-1.5 text-left font-medium"
            >
                <x-filament::icon icon="heroicon-o-folder" class="h-4 w-4 shrink-0 text-amber-500" />
                <span class="truncate">{{ $folder->name }}</span>
            </button>
        </div>

        <span class="ml-1 shrink-0 rounded-full bg-white px-1.5 py-0.5 text-[10px] text-slate-500 shadow-2xs">
            {{ $folder->files_count }}
        </span>
    </div>

    @if ($children->isNotEmpty())
        <div x-show="open" x-collapse class="space-y-0.5">
            @foreach ($children as $child)
                @include('filament.pages.partials.folder-tree-item', [
                    'folder' => $child,
                    'tree' => $tree,
                    'currentFolderId' => $currentFolderId,
                    'depth' => $depth + 1,
                ])
            @endforeach
        </div>
    @endif
</div>
