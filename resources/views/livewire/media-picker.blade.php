<div class="space-y-4">
    {{-- 顶部工具栏：类型筛选 + 搜索 + 排序 + 视图切换 + 新建/上传 --}}
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200/80 bg-slate-50/70 p-3">
        <div class="flex flex-wrap items-center gap-1.5">
            @if (! $imagesOnly)
                @foreach (['all' => '全部', 'image' => '图片', 'pdf' => 'PDF 文档'] as $typeKey => $typeLabel)
                    <button
                        type="button"
                        wire:click="$set('typeFilter', '{{ $typeKey }}')"
                        @class([
                            'rounded-lg px-3 py-1.5 text-xs font-bold transition',
                            'bg-slate-900 text-white' => $typeFilter === $typeKey,
                            'border border-slate-200 bg-white text-slate-600 hover:bg-slate-50' => $typeFilter !== $typeKey,
                        ])
                    >
                        {{ $typeLabel }}
                    </button>
                @endforeach
            @else
                <span class="rounded-lg bg-sky-50 px-2.5 py-1 text-xs font-bold text-sky-700 ring-1 ring-sky-200">仅显示图片资源</span>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <div class="w-48">
                <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
                    <x-filament::input type="search" wire:model.live.debounce.400ms="search" placeholder="搜索文件名..." wire:keydown.enter.prevent />
                </x-filament::input.wrapper>
            </div>

            <select
                wire:model.live="sortBy"
                class="rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 focus:border-sky-500 focus:outline-none"
            >
                <option value="latest">最新上传</option>
                <option value="name">名称排序</option>
                <option value="size">文件大小</option>
            </select>

            <div class="inline-flex rounded-xl border border-slate-200 bg-white p-0.5">
                <button
                    type="button"
                    wire:click="$set('viewMode', 'grid')"
                    title="网格视图"
                    @class([
                        'rounded-lg p-1.5 transition',
                        'bg-slate-900 text-white' => $viewMode === 'grid',
                        'text-slate-500 hover:text-slate-800' => $viewMode !== 'grid',
                    ])
                >
                    <x-filament::icon icon="heroicon-o-squares-2x2" class="h-4 w-4" />
                </button>
                <button
                    type="button"
                    wire:click="$set('viewMode', 'list')"
                    title="列表视图"
                    @class([
                        'rounded-lg p-1.5 transition',
                        'bg-slate-900 text-white' => $viewMode === 'list',
                        'text-slate-500 hover:text-slate-800' => $viewMode !== 'list',
                    ])
                >
                    <x-filament::icon icon="heroicon-o-list-bullet" class="h-4 w-4" />
                </button>
            </div>

            <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-sky-600 px-3 py-1.5 text-xs font-bold text-white shadow-sm transition hover:bg-sky-500">
                <x-filament::icon icon="heroicon-o-arrow-up-tray" class="h-4 w-4" />
                <span>上传文件</span>
                <input type="file" wire:model="uploads" multiple class="sr-only" accept="{{ $imagesOnly ? 'image/jpeg,image/png,image/gif,image/webp,image/avif' : 'image/jpeg,image/png,image/gif,image/webp,image/avif,application/pdf' }}">
            </label>
        </div>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2">
            <x-filament::input.wrapper :valid="! $errors->has('newFolder')">
                <x-filament::input type="text" wire:model="newFolder" placeholder="输入新文件夹名称..." maxlength="100" wire:keydown.enter.prevent="createFolder" />
            </x-filament::input.wrapper>
            <x-filament::button color="gray" size="sm" wire:click="createFolder" icon="heroicon-o-folder-plus">新建文件夹</x-filament::button>
            @error('newFolder')
                <span class="text-xs text-rose-600">{{ $message }}</span>
            @enderror
        </div>

        <span wire:loading wire:target="uploads" class="text-xs font-semibold text-sky-600">正在上传文件，请稍候...</span>
    </div>

    @error('uploads.*')
        <p class="text-xs text-rose-600">{{ $message }}</p>
    @enderror
    @error('uploads')
        <p class="text-xs text-rose-600">{{ $message }}</p>
    @enderror

    {{-- 左右分栏：左侧目录树 + 右侧网格/列表文件选择区 --}}
    <div class="flex flex-col overflow-hidden rounded-xl border border-slate-200/80 bg-white lg:flex-row">
        <aside class="w-full shrink-0 border-b border-slate-100 bg-slate-50/50 p-3 lg:w-52 lg:border-b-0 lg:border-r">
            <div class="mb-2 text-[11px] font-bold uppercase tracking-wider text-slate-400">文件夹目录</div>
            <div class="space-y-1 text-xs">
                <button
                    type="button"
                    wire:click="openFolder(null, 'all')"
                    @class([
                        'flex w-full items-center justify-between rounded-xl px-2.5 py-1.5 font-semibold transition',
                        'bg-sky-50 text-sky-700 ring-1 ring-sky-200' => $folderId === null && $scope === 'all',
                        'text-slate-700 hover:bg-slate-100' => ! ($folderId === null && $scope === 'all'),
                    ])
                >
                    <span>全部资源</span>
                    <span class="rounded-full bg-white px-1.5 py-0.5 text-[10px] text-slate-500">{{ $totalFiles }}</span>
                </button>
                <button
                    type="button"
                    wire:click="openFolder(null, 'root')"
                    @class([
                        'flex w-full items-center justify-between rounded-xl px-2.5 py-1.5 font-semibold transition',
                        'bg-sky-50 text-sky-700 ring-1 ring-sky-200' => $folderId === null && $scope === 'root',
                        'text-slate-700 hover:bg-slate-100' => ! ($folderId === null && $scope === 'root'),
                    ])
                >
                    <span>根目录</span>
                    <span class="rounded-full bg-white px-1.5 py-0.5 text-[10px] text-slate-500">{{ $rootFilesCount }}</span>
                </button>
            </div>

            @if ($tree->has('root'))
                <div class="mt-3 space-y-0.5 border-t border-slate-200/70 pt-2 text-xs">
                    @foreach ($tree->get('root') as $rootFolder)
                        @include('filament.pages.partials.folder-tree-item', [
                            'folder' => $rootFolder,
                            'tree' => $tree,
                            'currentFolderId' => $folderId,
                            'depth' => 0,
                        ])
                    @endforeach
                </div>
            @endif
        </aside>

        <div
            x-data="{ dragging: false }"
            x-on:dragover.prevent="dragging = true"
            x-on:dragleave.prevent="dragging = false"
            x-on:drop.prevent="
                dragging = false;
                if ($event.dataTransfer.files.length) {
                    $refs.modalDropInput.files = $event.dataTransfer.files;
                    $refs.modalDropInput.dispatchEvent(new Event('change', { bubbles: true }));
                }
            "
            class="flex-1 p-4"
            x-bind:class="dragging ? 'bg-sky-50/50' : ''"
        >
            <input x-ref="modalDropInput" type="file" wire:model="uploads" multiple class="sr-only" accept="{{ $imagesOnly ? 'image/jpeg,image/png,image/gif,image/webp,image/avif' : 'image/jpeg,image/png,image/gif,image/webp,image/avif,application/pdf' }}">

            <div class="mb-3 flex flex-wrap items-center justify-between gap-2 text-xs">
                <nav aria-label="Folder" class="flex flex-wrap items-center gap-1">
                    <button type="button" wire:click="openFolder(null, 'all')" class="font-semibold text-sky-600 hover:underline">
                        {{ $scope === 'root' ? '根目录' : '全部资源' }}
                    </button>
                    @foreach ($trail as $crumb)
                        <span class="text-slate-300">/</span>
                        <button type="button" wire:click="openFolder({{ $crumb->id }})" @class(['font-semibold hover:underline', 'text-sky-600' => ! $loop->last, 'text-slate-900' => $loop->last])>{{ $crumb->name }}</button>
                    @endforeach
                </nav>
                <span class="text-[11px] text-slate-400">支持将文件直接拖入此区域上传</span>
            </div>

            @if ($folders->isNotEmpty())
                <ul class="mb-3 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
                    @foreach ($folders as $folder)
                        <li wire:key="picker-folder-{{ $folder->id }}">
                            <button type="button" wire:click="openFolder({{ $folder->id }})" class="flex w-full items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-left text-xs font-medium text-slate-700 hover:border-sky-300 hover:bg-sky-50/40">
                                <x-filament::icon icon="heroicon-o-folder" class="h-4 w-4 shrink-0 text-amber-500" />
                                <span class="truncate">{{ $folder->name }}</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($files->isEmpty())
                <div class="rounded-xl border border-dashed border-slate-300 px-6 py-12 text-center text-xs text-slate-500">
                    {{ $search !== '' ? '未找到匹配的文件。' : '当前目录暂无文件，可点击右上角「上传文件」或直接拖拽上传。' }}
                </div>
            @elseif ($viewMode === 'grid')
                <ul class="grid max-h-[46vh] grid-cols-2 gap-3 overflow-y-auto pr-1 sm:grid-cols-3 lg:grid-cols-4">
                    @foreach ($files as $file)
                        @php($isPicked = in_array($file->path, $picked, true))
                        <li wire:key="picker-file-{{ $file->id }}">
                            <button
                                type="button"
                                wire:click="toggle(@js($file->path))"
                                aria-pressed="{{ $isPicked ? 'true' : 'false' }}"
                                @class([
                                    'group relative block w-full overflow-hidden rounded-xl border text-left transition',
                                    'border-sky-500 ring-2 ring-sky-500 bg-sky-50/30' => $isPicked,
                                    'border-slate-200 hover:border-sky-300' => ! $isPicked,
                                ])
                            >
                                @if ($isPicked)
                                    <span class="absolute left-2 top-2 z-10 flex h-5 w-5 items-center justify-center rounded-full bg-sky-500 text-[11px] font-bold text-white shadow">✓</span>
                                @endif
                                <span class="absolute right-2 top-2 z-10 rounded bg-slate-900/75 px-1.5 py-0.5 text-[9px] font-bold text-white">{{ $file->extension() }}</span>

                                <span class="flex aspect-square items-center justify-center bg-slate-50 p-2">
                                    @if ($file->isImage())
                                        <img src="{{ $file->url() }}" alt="" loading="lazy" class="h-full w-full object-contain transition group-hover:scale-105">
                                    @else
                                        <span class="text-xs font-bold text-amber-600">{{ $file->extension() }}</span>
                                    @endif
                                </span>
                                <span class="block truncate border-t border-slate-100 px-2.5 py-1.5 text-xs font-medium text-slate-800" title="{{ $file->name }}">{{ $file->name }}</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            @else
                <div class="max-h-[46vh] overflow-y-auto rounded-xl border border-slate-200">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-slate-100 bg-slate-50 text-slate-500">
                            <tr>
                                <th class="px-3 py-2 font-semibold">文件</th>
                                <th class="px-3 py-2 font-semibold">目录</th>
                                <th class="px-3 py-2 font-semibold">格式</th>
                                <th class="px-3 py-2 font-semibold">大小</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($files as $file)
                                @php($isPicked = in_array($file->path, $picked, true))
                                <tr
                                    wire:click="toggle(@js($file->path))"
                                    @class([
                                        'cursor-pointer transition',
                                        'bg-sky-50' => $isPicked,
                                        'hover:bg-slate-50' => ! $isPicked,
                                    ])
                                >
                                    <td class="px-3 py-2">
                                        <div class="flex items-center gap-2.5">
                                            <div class="flex h-8 w-8 shrink-0 items-center justify-center overflow-hidden rounded border border-slate-200 bg-slate-50">
                                                @if ($file->isImage())
                                                    <img src="{{ $file->url() }}" alt="" class="h-full w-full object-contain">
                                                @else
                                                    <span class="text-[10px] font-bold text-amber-600">{{ $file->extension() }}</span>
                                                @endif
                                            </div>
                                            <span class="truncate font-semibold text-slate-800">{{ $file->name }}</span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-2 text-slate-500">{{ $file->folder?->name ?? '根目录' }}</td>
                                    <td class="px-3 py-2 font-mono text-[11px]">{{ $file->extension() }}</td>
                                    <td class="px-3 py-2 text-slate-500">{{ $file->humanSize() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($hasMore)
                <div class="mt-3 text-center">
                    <x-filament::button color="gray" size="sm" wire:click="loadMore">加载更多</x-filament::button>
                </div>
            @endif
        </div>
    </div>

    <div class="flex items-center justify-between border-t border-slate-200 pt-3">
        <span class="text-xs text-slate-500">
            {{ $multiple ? '可多选，已选 '.count($picked).' 个文件' : '提示：点击任意文件即可直接选中并回填' }}
        </span>
        <div class="flex items-center gap-2">
            <x-filament::button color="gray" x-on:click="$dispatch('close-modal', { id: '{{ $modalId }}' })">取消</x-filament::button>
            @if ($multiple)
                <x-filament::button wire:click="confirm" :disabled="$picked === []">确认添加 ({{ count($picked) }})</x-filament::button>
            @endif
        </div>
    </div>
</div>
