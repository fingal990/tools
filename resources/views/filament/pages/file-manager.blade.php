@php
    $current = $this->folder();
    $folders = $this->folders();
    $files = $this->files();
    $stats = $this->stats();
    $tree = $this->folderTree();
    $detail = $this->detailFile();
    $visibleIds = $files->pluck('id')->all();
    $allVisibleSelected = $visibleIds !== [] && count(array_intersect($visibleIds, $selected)) === count($visibleIds);
@endphp

<x-filament-panels::page>
    <div class="space-y-5">
        {{-- 1. 顶部 5 栏统计卡片 --}}
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
            <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm">
                <div class="text-xs font-medium text-slate-500">资源文件总数</div>
                <div class="mt-1 flex items-baseline gap-2">
                    <span class="text-2xl font-extrabold text-slate-900">{{ $stats['total_files'] }}</span>
                    <span class="text-xs font-semibold text-slate-400">{{ $stats['total_size'] }}</span>
                </div>
                <div class="mt-1 text-[11px] text-slate-400">全库已索引资产</div>
            </div>
            <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm">
                <div class="text-xs font-medium text-slate-500">文件夹目录</div>
                <div class="mt-1 text-2xl font-extrabold text-sky-600">{{ $stats['total_folders'] }}</div>
                <div class="mt-1 text-[11px] text-slate-400">层级分类目录</div>
            </div>
            <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm">
                <div class="text-xs font-medium text-slate-500">图片与实拍图</div>
                <div class="mt-1 text-2xl font-extrabold text-emerald-600">{{ $stats['image_count'] }}</div>
                <div class="mt-1 text-[11px] text-slate-400">PNG / JPG / WEBP / AVIF</div>
            </div>
            <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm">
                <div class="text-xs font-medium text-slate-500">PDF 规格书</div>
                <div class="mt-1 text-2xl font-extrabold text-amber-600">{{ $stats['pdf_count'] }}</div>
                <div class="mt-1 text-[11px] text-slate-400">PDF 技术文档</div>
            </div>
            <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm">
                <div class="text-xs font-medium text-slate-500">未归类文件</div>
                <div class="mt-1 text-2xl font-extrabold text-indigo-600">{{ $stats['root_files_count'] }}</div>
                <div class="mt-1 text-[11px] text-slate-400">位于根目录</div>
            </div>
        </div>

        {{-- 2. 筛选、搜索、视图切换与批量操作工具栏 --}}
        <div class="rounded-2xl border border-slate-200/80 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 p-4">
                <div class="flex flex-wrap items-center gap-1.5">
                    @foreach (['all' => '全部', 'image' => '图片 / 实拍图', 'pdf' => 'PDF 文档'] as $typeKey => $typeLabel)
                        <button
                            type="button"
                            wire:click="$set('typeFilter', '{{ $typeKey }}')"
                            @class([
                                'rounded-xl px-3.5 py-1.5 text-xs font-bold transition',
                                'bg-slate-900 text-white shadow-sm' => $typeFilter === $typeKey,
                                'border border-slate-200 bg-white text-slate-600 hover:bg-slate-50' => $typeFilter !== $typeKey,
                            ])
                        >
                            {{ $typeLabel }}
                        </button>
                    @endforeach
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <div class="w-56">
                        <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
                            <x-filament::input type="search" wire:model.live.debounce.400ms="search" placeholder="搜索文件名..." />
                        </x-filament::input.wrapper>
                    </div>

                    <select
                        wire:model.live="sortBy"
                        class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-700 focus:border-sky-500 focus:outline-none"
                    >
                        <option value="latest">最新上传</option>
                        <option value="name">名称排序</option>
                        <option value="size">文件大小</option>
                    </select>

                    <div class="inline-flex rounded-xl border border-slate-200 bg-slate-50 p-0.5">
                        <button
                            type="button"
                            wire:click="$set('viewMode', 'grid')"
                            title="网格视图"
                            @class([
                                'rounded-lg p-1.5 transition',
                                'bg-slate-900 text-white shadow-sm' => $viewMode === 'grid',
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
                                'bg-slate-900 text-white shadow-sm' => $viewMode === 'list',
                                'text-slate-500 hover:text-slate-800' => $viewMode !== 'list',
                            ])
                        >
                            <x-filament::icon icon="heroicon-o-list-bullet" class="h-4 w-4" />
                        </button>
                    </div>

                    <span class="text-xs font-semibold text-slate-400">{{ $files->total() }} 项</span>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 bg-slate-50/70 px-4 py-2.5 text-xs">
                <div class="flex flex-wrap items-center gap-3">
                    <label class="inline-flex cursor-pointer items-center gap-2 font-medium text-slate-700">
                        <input
                            type="checkbox"
                            wire:click="toggleSelectAll(@js($visibleIds))"
                            @checked($allVisibleSelected)
                            class="rounded border-slate-300 text-sky-600 focus:ring-sky-500"
                        >
                        <span>全选当前显示 ({{ count($visibleIds) }})</span>
                    </label>
                    <span class="text-slate-400">|</span>
                    <span class="font-semibold text-sky-700">已选 {{ count($selected) }} 个</span>
                    @if ($selected !== [])
                        <button type="button" wire:click="$set('selected', [])" class="text-slate-500 hover:text-slate-800 hover:underline">清除</button>
                    @endif
                </div>

                <div class="flex items-center gap-2">
                    @if ($selected !== [])
                        {{ $this->moveSelectedAction }}
                        {{ $this->deleteSelectedAction }}
                    @else
                        <span class="text-[11px] text-slate-400">勾选文件后可批量移动或删除</span>
                    @endif
                </div>
            </div>
        </div>

        {{-- 3. 左右分栏工作台：左侧目录树 + 右侧资产画布 --}}
        <div class="flex flex-col overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm lg:flex-row">
            {{-- 左侧目录树 --}}
            <aside class="w-full shrink-0 border-b border-slate-100 bg-slate-50/50 p-4 lg:w-64 lg:border-b-0 lg:border-r">
                <div class="mb-3 flex items-center justify-between">
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-500">文件夹目录</span>
                    <button
                        type="button"
                        wire:click="mountAction('createFolder')"
                        class="text-xs font-semibold text-sky-600 hover:text-sky-700 hover:underline"
                    >
                        + 新建
                    </button>
                </div>

                <div class="space-y-1 text-xs">
                    <button
                        type="button"
                        wire:click="openFolder(null, 'all')"
                        @class([
                            'flex w-full items-center justify-between rounded-xl px-3 py-2 font-semibold transition',
                            'bg-sky-50 text-sky-700 ring-1 ring-sky-200' => $folderId === null && $scope === 'all',
                            'text-slate-700 hover:bg-slate-100' => ! ($folderId === null && $scope === 'all'),
                        ])
                    >
                        <span class="flex items-center gap-2">
                            <x-filament::icon icon="heroicon-o-squares-2x2" class="h-4 w-4 text-sky-500" />
                            <span>全部资源</span>
                        </span>
                        <span class="rounded-full bg-white px-2 py-0.5 text-[11px] text-slate-500 shadow-xs">{{ $stats['total_files'] }}</span>
                    </button>

                    <button
                        type="button"
                        wire:click="openFolder(null, 'root')"
                        @class([
                            'flex w-full items-center justify-between rounded-xl px-3 py-2 font-semibold transition',
                            'bg-sky-50 text-sky-700 ring-1 ring-sky-200' => $folderId === null && $scope === 'root',
                            'text-slate-700 hover:bg-slate-100' => ! ($folderId === null && $scope === 'root'),
                        ])
                    >
                        <span class="flex items-center gap-2">
                            <x-filament::icon icon="heroicon-o-inbox" class="h-4 w-4 text-slate-400" />
                            <span>根目录（未归类）</span>
                        </span>
                        <span class="rounded-full bg-white px-2 py-0.5 text-[11px] text-slate-500 shadow-xs">{{ $stats['root_files_count'] }}</span>
                    </button>
                </div>

                @if ($tree->has('root'))
                    <div class="mt-4 space-y-1 border-t border-slate-200/70 pt-3 text-xs">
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

            {{-- 右侧资产画布 --}}
            <div
                x-data="{ dragging: false }"
                x-on:dragover.prevent="dragging = true"
                x-on:dragleave.prevent="dragging = false"
                x-on:drop.prevent="
                    dragging = false;
                    if ($event.dataTransfer.files.length) {
                        $refs.dropInput.files = $event.dataTransfer.files;
                        $refs.dropInput.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                "
                class="relative flex-1 p-5"
            >
                <input x-ref="dropInput" type="file" wire:model="uploads" multiple class="sr-only" accept="image/jpeg,image/png,image/gif,image/webp,image/avif,application/pdf">

                {{-- 面包屑 + 拖拽上传提示栏 --}}
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-dashed border-slate-200 bg-slate-50/70 px-4 py-2.5" x-bind:class="dragging ? 'border-sky-500 bg-sky-50/70' : ''">
                    <nav aria-label="Folder" class="flex flex-wrap items-center gap-1.5 text-xs">
                        <button type="button" wire:click="openFolder(null, 'all')" class="font-semibold text-sky-600 hover:underline">
                            {{ $scope === 'root' ? '根目录（未归类）' : '全部资源' }}
                        </button>
                        @foreach ($current?->trail() ?? [] as $crumb)
                            <span class="text-slate-300">/</span>
                            @if ($loop->last)
                                <span class="font-bold text-slate-900">{{ $crumb->name }}</span>
                            @else
                                <button type="button" wire:click="openFolder({{ $crumb->id }})" class="font-semibold text-sky-600 hover:underline">{{ $crumb->name }}</button>
                            @endif
                        @endforeach
                    </nav>

                    <label class="inline-flex cursor-pointer items-center gap-2 text-xs text-slate-500 hover:text-sky-600">
                        <x-filament::icon icon="heroicon-o-arrow-up-tray" class="h-4 w-4 text-sky-500" />
                        <span>上传到：<strong>{{ $current?->name ?? '根目录' }}</strong>（支持拖拽文件到此处）</span>
                        <input type="file" wire:model="uploads" multiple class="sr-only" accept="image/jpeg,image/png,image/gif,image/webp,image/avif,application/pdf">
                    </label>
                </div>

                <div wire:loading wire:target="uploads" class="mb-4 rounded-xl bg-sky-50 px-4 py-2.5 text-xs font-semibold text-sky-700">
                    正在上传并处理文件，请稍候...
                </div>

                {{-- 子文件夹列表 --}}
                @if ($folders->isNotEmpty())
                    <ul class="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
                        @foreach ($folders as $folder)
                            <li wire:key="folder-{{ $folder->id }}" class="flex items-center gap-2 rounded-xl border border-slate-200/80 bg-white px-3 py-2.5 shadow-2xs transition hover:border-sky-300">
                                <button type="button" wire:click="openFolder({{ $folder->id }})" class="flex min-w-0 flex-1 items-center gap-2.5 text-left">
                                    <x-filament::icon icon="heroicon-o-folder" class="h-6 w-6 shrink-0 text-amber-500" />
                                    <span class="min-w-0">
                                        <span class="block truncate text-xs font-bold text-slate-800">{{ $folder->name }}</span>
                                        <span class="block text-[11px] text-slate-400">{{ $folder->files_count }} 个文件 @if ($folder->children_count)· {{ $folder->children_count }} 个子目录 @endif</span>
                                    </span>
                                </button>
                                {{ ($this->renameFolderAction)(['folder' => $folder->id]) }}
                                {{ ($this->deleteFolderAction)(['folder' => $folder->id]) }}
                            </li>
                        @endforeach
                    </ul>
                @endif

                {{-- 文件列表（网格 / 列表双视图） --}}
                @if ($files->isEmpty())
                    <div class="rounded-2xl border border-dashed border-slate-300 px-6 py-16 text-center text-sm text-slate-500">
                        @if ($search !== '')
                            未找到匹配 “{{ $search }}” 的文件。
                        @else
                            当前目录暂无文件，可点击右上角「上传文件」或直接拖拽文件到此处。
                        @endif
                    </div>
                @elseif ($viewMode === 'grid')
                    <ul class="grid grid-cols-2 gap-3.5 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-5">
                        @foreach ($files as $file)
                            @php($isSelected = in_array($file->id, $selected, true))
                            <li wire:key="file-grid-{{ $file->id }}" @class([
                                'group relative overflow-hidden rounded-xl border bg-white transition hover:shadow-md',
                                'border-sky-500 ring-2 ring-sky-500' => $isSelected || $detailFileId === $file->id,
                                'border-slate-200/80 hover:border-sky-300' => ! $isSelected && $detailFileId !== $file->id,
                            ])>
                                <div class="relative aspect-square bg-slate-50">
                                    <input
                                        type="checkbox"
                                        wire:model.live="selected"
                                        value="{{ $file->id }}"
                                        class="absolute left-2.5 top-2.5 z-10 h-4 w-4 rounded border-slate-300 text-sky-600 focus:ring-sky-500"
                                        aria-label="选择 {{ $file->name }}"
                                    >
                                    <span class="absolute right-2.5 top-2.5 z-10 rounded-md bg-slate-900/80 px-1.5 py-0.5 text-[10px] font-bold text-white backdrop-blur-xs">
                                        {{ $file->extension() }}
                                    </span>

                                    <button type="button" wire:click="openDetail({{ $file->id }})" class="flex h-full w-full items-center justify-center p-2">
                                        @if ($file->isImage())
                                            <img src="{{ $file->url() }}" alt="" loading="lazy" class="h-full w-full object-contain transition group-hover:scale-105">
                                        @else
                                            <span class="flex flex-col items-center gap-1.5 text-slate-400">
                                                <x-filament::icon icon="heroicon-o-document-text" class="h-10 w-10 text-amber-500" />
                                                <span class="text-xs font-bold">{{ $file->extension() }}</span>
                                            </span>
                                        @endif
                                    </button>
                                </div>

                                <div class="border-t border-slate-100 p-2.5">
                                    <button type="button" wire:click="openDetail({{ $file->id }})" class="block w-full truncate text-left text-xs font-semibold text-slate-800 hover:text-sky-600" title="{{ $file->name }}">
                                        {{ $file->name }}
                                    </button>
                                    <div class="mt-1 flex items-center justify-between text-[11px] text-slate-400">
                                        <span class="truncate">{{ $file->folder?->name ?? '根目录' }}</span>
                                        <span class="shrink-0">{{ $file->humanSize() }}</span>
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <div class="overflow-x-auto rounded-xl border border-slate-200/80">
                        <table class="w-full text-left text-xs">
                            <thead class="border-b border-slate-100 bg-slate-50/80 text-slate-500">
                                <tr>
                                    <th class="w-10 px-3 py-2.5"></th>
                                    <th class="px-3 py-2.5 font-semibold">文件</th>
                                    <th class="px-3 py-2.5 font-semibold">所在目录</th>
                                    <th class="px-3 py-2.5 font-semibold">格式</th>
                                    <th class="px-3 py-2.5 font-semibold">大小</th>
                                    <th class="px-3 py-2.5 font-semibold">尺寸</th>
                                    <th class="px-3 py-2.5 text-right font-semibold">操作</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($files as $file)
                                    <tr wire:key="file-list-{{ $file->id }}" class="transition hover:bg-sky-50/40">
                                        <td class="px-3 py-2.5">
                                            <input type="checkbox" wire:model.live="selected" value="{{ $file->id }}" class="h-4 w-4 rounded border-slate-300 text-sky-600">
                                        </td>
                                        <td class="px-3 py-2.5">
                                            <div class="flex items-center gap-3">
                                                <div class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-slate-50">
                                                    @if ($file->isImage())
                                                        <img src="{{ $file->url() }}" alt="" class="h-full w-full object-contain">
                                                    @else
                                                        <x-filament::icon icon="heroicon-o-document-text" class="h-5 w-5 text-amber-500" />
                                                    @endif
                                                </div>
                                                <div class="min-w-0">
                                                    <div class="truncate font-semibold text-slate-900">{{ $file->name }}</div>
                                                    <div class="max-w-xs truncate font-mono text-[11px] text-slate-400">{{ $file->path }}</div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-3 py-2.5 text-slate-600">{{ $file->folder?->fullName() ?? '根目录' }}</td>
                                        <td class="px-3 py-2.5"><span class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-slate-700">{{ $file->extension() }}</span></td>
                                        <td class="px-3 py-2.5 text-slate-600">{{ $file->humanSize() }}</td>
                                        <td class="px-3 py-2.5 text-slate-500">{{ $file->width ? "{$file->width}×{$file->height}" : '—' }}</td>
                                        <td class="px-3 py-2.5 text-right">
                                            <button type="button" wire:click="openDetail({{ $file->id }})" class="rounded-lg bg-slate-900 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-slate-800">
                                                详情
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <div class="mt-5">
                    <x-filament::pagination :paginator="$files" />
                </div>
            </div>
        </div>
    </div>

    {{-- 4. 右侧详情与预览滑出抽屉 --}}
    @if ($detail)
        <div class="fixed inset-0 z-50 flex justify-end bg-slate-950/40 backdrop-blur-xs" wire:click.self="closeDetail">
            <div class="flex h-full w-full max-w-md flex-col bg-white shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                    <div class="flex min-w-0 items-center gap-2.5">
                        <span class="rounded-md bg-slate-900 px-2 py-0.5 text-[10px] font-bold text-white">{{ $detail->extension() }}</span>
                        <h3 class="truncate text-sm font-bold text-slate-900">{{ $detail->name }}</h3>
                    </div>
                    <button type="button" wire:click="closeDetail" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                        <x-filament::icon icon="heroicon-o-x-mark" class="h-5 w-5" />
                    </button>
                </div>

                <div class="flex-1 space-y-5 overflow-y-auto p-5">
                    {{-- 预览舞台（支持棋盘格 / 浅色 / 深色背景切换） --}}
                    <div>
                        <div class="mb-2 flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-700">资产预览</span>
                            <div class="inline-flex rounded-lg border border-slate-200 bg-slate-50 p-0.5 text-[11px] font-medium">
                                @foreach (['checker' => '棋盘格', 'light' => '浅色', 'dark' => '深色'] as $bgKey => $bgLabel)
                                    <button
                                        type="button"
                                        wire:click="$set('previewBg', '{{ $bgKey }}')"
                                        @class([
                                            'rounded-md px-2 py-0.5 transition',
                                            'bg-slate-900 text-white' => $previewBg === $bgKey,
                                            'text-slate-600 hover:text-slate-900' => $previewBg !== $bgKey,
                                        ])
                                    >
                                        {{ $bgLabel }}
                                    </button>
                                @endforeach
                            </div>
                        </div>

                        <div @class([
                            'flex aspect-video items-center justify-center overflow-hidden rounded-xl border border-slate-200 p-4',
                            'bg-[linear-gradient(45deg,#f1f5f9_25%,transparent_25%,transparent_75%,#f1f5f9_75%,#f1f5f9),linear-gradient(45deg,#f1f5f9_25%,transparent_25%,transparent_75%,#f1f5f9_75%,#f1f5f9)] bg-[length:16px_16px] bg-[position:0_0,8px_8px] bg-white' => $previewBg === 'checker',
                            'bg-slate-50' => $previewBg === 'light',
                            'bg-slate-900' => $previewBg === 'dark',
                        ])>
                            @if ($detail->isImage())
                                <img src="{{ $detail->url() }}" alt="{{ $detail->name }}" class="max-h-full max-w-full object-contain">
                            @else
                                <div class="text-center">
                                    <x-filament::icon icon="heroicon-o-document-text" class="mx-auto h-12 w-12 text-amber-500" />
                                    <div class="mt-1 text-xs font-bold text-slate-500">{{ $detail->extension() }} 文档</div>
                                </div>
                            @endif
                        </div>
                    </div>

                    {{-- 显示名称重命名 --}}
                    <form wire:submit="renameDetailFile" class="space-y-1.5">
                        <label class="block text-xs font-bold text-slate-700">显示名称</label>
                        <div class="flex gap-2">
                            <input type="text" wire:model="detailRename" class="flex-1 rounded-xl border border-slate-200 px-3 py-1.5 text-xs focus:border-sky-500 focus:outline-none">
                            <button type="submit" class="rounded-xl bg-slate-900 px-3.5 py-1.5 text-xs font-bold text-white hover:bg-slate-800">重命名</button>
                        </div>
                        <p class="text-[11px] text-slate-400">仅修改显示名称，文件外链地址不变，已引用的页面不受影响。</p>
                    </form>

                    {{-- 2x2 元数据网格 --}}
                    <div class="grid grid-cols-2 gap-3 rounded-xl bg-slate-50 p-3.5 text-xs">
                        <div>
                            <div class="text-[11px] text-slate-400">所在目录</div>
                            <div class="mt-0.5 font-semibold text-slate-800">{{ $detail->folder?->fullName() ?? '根目录' }}</div>
                        </div>
                        <div>
                            <div class="text-[11px] text-slate-400">文件大小</div>
                            <div class="mt-0.5 font-semibold text-slate-800">{{ $detail->humanSize() }}</div>
                        </div>
                        <div>
                            <div class="text-[11px] text-slate-400">像素尺寸</div>
                            <div class="mt-0.5 font-semibold text-slate-800">{{ $detail->width ? "{$detail->width} × {$detail->height}" : '—' }}</div>
                        </div>
                        <div>
                            <div class="text-[11px] text-slate-400">MIME 类型</div>
                            <div class="mt-0.5 font-mono text-[11px] font-semibold text-slate-800">{{ $detail->mime_type }}</div>
                        </div>
                    </div>

                    {{-- 文件外链地址 --}}
                    <div>
                        <label class="block text-xs font-bold text-slate-700">访问链接</label>
                        <div class="mt-1.5 flex gap-2">
                            <input type="text" readonly value="{{ $detail->url() }}" class="flex-1 rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 font-mono text-[11px] text-slate-600">
                            <button
                                type="button"
                                x-on:click="navigator.clipboard.writeText(@js($detail->url()))"
                                class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                            >
                                复制
                            </button>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-between border-t border-slate-100 bg-slate-50/70 px-5 py-3.5">
                    <a
                        href="{{ $detail->url() }}"
                        download="{{ $detail->name }}"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        <x-filament::icon icon="heroicon-o-arrow-down-tray" class="h-4 w-4" />
                        <span>下载</span>
                    </a>

                    <div class="flex items-center gap-2">
                        {{ ($this->moveFileAction)(['file' => $detail->id]) }}
                        {{ ($this->deleteFileAction)(['file' => $detail->id]) }}
                    </div>
                </div>
            </div>
        </div>
    @endif
</x-filament-panels::page>
