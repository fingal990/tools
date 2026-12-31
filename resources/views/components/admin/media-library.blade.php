{{--
    媒体库界面。mode="manager" 用在文件管理器页面；mode="picker" 用在图片选择器弹窗里（由 media-picker 组件嵌入）。
    脚本：resources/js/admin/components/media-library.js
--}}
@props(['mode' => 'manager', 'field' => null, 'multiple' => true, 'imagesOnly' => false, 'max' => null])
@php
    $urls = [
        'folders' => route('admin.media.folders'),
        'folderStore' => route('admin.media.folders.store'),
        'folder' => route('admin.media.folders.rename', ['folder' => '__ID__']),
        'files' => route('admin.media.files'),
        'upload' => route('admin.media.files.upload'),
        'move' => route('admin.media.files.move'),
        'destroy' => route('admin.media.files.destroy'),
        'file' => route('admin.media.files.show', ['file' => '__ID__']),
    ];
    $isPicker = $mode === 'picker';
    $mediaAdmin = auth('admin')->user();
    $canUpload = (bool) $mediaAdmin?->can('upload', \App\Models\MediaFile::class);
    $canUpdate = (bool) $mediaAdmin?->can('update', \App\Models\MediaFile::class);
    $canDelete = (bool) $mediaAdmin?->can('delete', \App\Models\MediaFile::class);
    $accept = $imagesOnly ? 'image/jpeg,image/png,image/gif,image/webp,image/avif' : 'image/jpeg,image/png,image/gif,image/webp,image/avif,application/pdf';
@endphp
<div x-data="adminMediaLibrary({ urls: @js($urls), mode: @js($mode), field: @js($field), multiple: @js((bool) $multiple), imagesOnly: @js((bool) $imagesOnly), max: @js($max), canUpload: @js($canUpload) })"
     {{ $attributes->class(['flex min-h-0 flex-col', 'gap-4' => ! $isPicker]) }}
     @dragover.prevent="dragOver = true" @dragleave.self="dragOver = false" @drop.prevent="drop($event)"
     @media-picker-open.window="if ($event.detail === field) { picked = []; boot() }">

    @unless ($isPicker)
        {{-- 统计 --}}
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
            @foreach ([['files', '文件总数', 'photo', 'bg-sky-50 text-sky-600 ring-sky-100'], ['size', '占用空间', 'chart', 'bg-indigo-50 text-indigo-600 ring-indigo-100'], ['images', '图片', 'photo', 'bg-emerald-50 text-emerald-600 ring-emerald-100'], ['pdfs', 'PDF 文档', 'doc', 'bg-amber-50 text-amber-600 ring-amber-100'], ['folders', '文件夹', 'folder', 'bg-slate-100 text-slate-600 ring-slate-200']] as [$key, $label, $icon, $tint])
                <div class="adm-card flex items-center justify-between px-4 py-3">
                    <div>
                        <div class="text-[11px] font-bold tracking-wider text-slate-400">{{ $label }}</div>
                        <div class="mt-0.5 text-lg font-extrabold text-slate-900" x-text="stats.{{ $key }} ?? '—'">—</div>
                    </div>
                    <div class="flex h-9 w-9 items-center justify-center rounded-xl ring-1 {{ $tint }}"><x-admin.icon :name="$icon" class="h-4 w-4" /></div>
                </div>
            @endforeach
        </div>
    @endunless

    <div @class(['grid min-h-0 flex-1', 'gap-4 lg:grid-cols-[240px_1fr]' => ! $isPicker, 'md:grid-cols-[210px_1fr]' => $isPicker])>
        {{-- 文件夹树 --}}
        <aside @class(['min-h-0 flex-col overflow-hidden', 'adm-card flex' => ! $isPicker, 'hidden border-r border-slate-200 bg-slate-50/70 md:flex' => $isPicker])>
            <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
                <span class="text-xs font-extrabold text-slate-900">文件夹</span>
                @if ($canUpdate)
                <button type="button" class="adm-icon-btn h-7 w-7" @click="createFolder()" title="新建文件夹" aria-label="新建文件夹"><x-admin.icon name="folder-plus" class="h-4 w-4" /></button>
                @endif
            </div>
            <nav class="flex-1 space-y-0.5 overflow-y-auto p-2 text-[13px]">
                <button type="button" @click="open('all')" class="flex w-full items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 font-semibold transition" :class="scope === 'all' ? 'bg-sky-50 text-sky-700' : 'text-slate-600 hover:bg-slate-50'">
                    <span class="flex items-center gap-2"><x-admin.icon name="grid" class="h-4 w-4" /> 全部文件</span>
                    <span class="font-mono text-[10px] text-slate-400" x-text="stats.files ?? ''"></span>
                </button>
                <button type="button" @click="open('root')" class="flex w-full items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 font-semibold transition" :class="scope === 'root' ? 'bg-sky-50 text-sky-700' : 'text-slate-600 hover:bg-slate-50'">
                    <span class="flex items-center gap-2"><x-admin.icon name="folder-open" class="h-4 w-4" /> 未归类</span>
                    <span class="font-mono text-[10px] text-slate-400" x-text="stats.root ?? ''"></span>
                </button>
                <div class="my-1.5 border-t border-slate-100"></div>
                <template x-for="folder in tree" :key="folder.id">
                    <div class="group flex items-center gap-1 rounded-lg pr-1 transition" :class="scope === 'folder' && folderId === folder.id ? 'bg-sky-50 text-sky-700' : 'text-slate-600 hover:bg-slate-50'"
                         :style="`padding-left: ${folder.depth * 14 + 4}px`">
                        <button type="button" class="flex h-5 w-5 shrink-0 items-center justify-center text-slate-400" @click="toggleExpand(folder)" :class="!folder.hasChildren && 'invisible'" aria-label="展开或收起">
                            <x-admin.icon name="right" class="h-3 w-3 transition" stroke="2.4" x-bind:class="expanded[folder.id] !== false && 'rotate-90'" />
                        </button>
                        <button type="button" @click="open('folder', folder.id)" class="flex min-w-0 flex-1 items-center gap-2 py-1.5 text-left font-semibold">
                            <x-admin.icon name="folder" class="h-4 w-4 shrink-0" />
                            <span class="truncate" x-text="folder.name"></span>
                            <span class="ml-auto font-mono text-[10px] text-slate-400" x-text="folder.files_count"></span>
                        </button>
                        @unless ($isPicker)
                            <span class="hidden shrink-0 items-center group-hover:flex">
                                @if ($canUpdate)
                                <button type="button" class="adm-icon-btn h-6 w-6" @click="renameFolder(folder)" title="重命名" aria-label="重命名文件夹"><x-admin.icon name="pencil" class="h-3.5 w-3.5" /></button>
                                @endif
                                @if ($canDelete)
                                <button type="button" class="adm-icon-btn is-danger h-6 w-6" @click="deleteFolder(folder)" title="删除" aria-label="删除文件夹"><x-admin.icon name="trash" class="h-3.5 w-3.5" /></button>
                                @endif
                            </span>
                        @endunless
                    </div>
                </template>
                <p x-show="folders.length === 0" class="px-3 py-4 text-center text-[11px] text-slate-400">还没有文件夹</p>
            </nav>
        </aside>

        {{-- 文件区 --}}
        <section @class(['relative flex min-h-0 flex-col overflow-hidden', 'adm-card' => ! $isPicker])>
            <div @class(['flex flex-wrap items-center gap-2 border-b border-slate-100', 'p-3' => ! $isPicker, 'px-4 py-3' => $isPicker])>
                <div class="relative min-w-[180px] flex-1">
                    <span class="absolute top-1/2 left-3 -translate-y-1/2 text-slate-400"><x-admin.icon name="search" class="h-4 w-4" /></span>
                    <input type="search" x-model="q" placeholder="搜索全部文件名…" class="adm-input bg-slate-50 py-2 pl-9" aria-label="搜索文件">
                </div>
                @unless ($imagesOnly)
                    <select x-model="type" @change="reload()" class="adm-input w-auto py-2" aria-label="文件类型">
                        <option value="all">全部类型</option>
                        <option value="image">图片</option>
                        <option value="pdf">PDF</option>
                    </select>
                @endunless
                <select x-model="sort" @change="reload()" class="adm-input w-auto py-2" aria-label="排序">
                    <option value="latest">最新上传</option>
                    <option value="name">按名称</option>
                    <option value="size">按大小</option>
                </select>
                @unless ($isPicker)
                    <div class="flex rounded-xl border border-slate-200 p-0.5">
                        <button type="button" class="adm-icon-btn h-8 w-8" :class="view === 'grid' && 'bg-slate-100 text-slate-900'" @click="view = 'grid'" title="网格" aria-label="网格视图"><x-admin.icon name="grid" class="h-4 w-4" /></button>
                        <button type="button" class="adm-icon-btn h-8 w-8" :class="view === 'list' && 'bg-slate-100 text-slate-900'" @click="view = 'list'" title="列表" aria-label="列表视图"><x-admin.icon name="list" class="h-4 w-4" /></button>
                    </div>
                @endunless
                @if ($canUpdate)
                <button type="button" class="adm-btn adm-btn-secondary py-2" @click="createFolder()"><x-admin.icon name="folder-plus" class="h-4 w-4" /> 新建文件夹</button>
                @endif
                @if ($canUpload)
                <label class="adm-btn adm-btn-primary cursor-pointer py-2">
                    <x-admin.icon name="upload" class="h-4 w-4" /> 上传文件
                    <input type="file" class="hidden" multiple accept="{{ $accept }}" @change="upload($event.target.files); $event.target.value = ''">
                </label>
                @endif
            </div>

            {{-- 当前位置 --}}
            <div class="flex flex-wrap items-center gap-1.5 px-4 pt-3 text-xs text-slate-500">
                <template x-if="q.trim()"><span>搜索「<span class="font-bold text-slate-800" x-text="q.trim()"></span>」</span></template>
                <template x-if="!q.trim() && scope === 'all'"><span class="font-bold text-slate-800">全部文件</span></template>
                <template x-if="!q.trim() && scope === 'root'"><span class="font-bold text-slate-800">未归类</span></template>
                <template x-if="!q.trim() && scope === 'folder'">
                    <span class="flex flex-wrap items-center gap-1">
                        <template x-for="(crumb, i) in breadcrumb" :key="crumb.id">
                            <span class="flex items-center gap-1">
                                <span x-show="i > 0" class="text-slate-300">/</span>
                                <button type="button" class="font-bold hover:text-sky-700" :class="i === breadcrumb.length - 1 ? 'text-slate-800' : ''" @click="open('folder', crumb.id)" x-text="crumb.name"></button>
                            </span>
                        </template>
                    </span>
                </template>
                <span class="text-slate-400">· 共 <span x-text="total"></span> 个</span>
                <span x-show="uploading > 0" x-cloak class="ml-auto inline-flex items-center gap-1.5 font-semibold text-sky-600">
                    <x-admin.icon name="refresh" class="h-3.5 w-3.5 animate-spin" /> 正在上传 <span x-text="uploading"></span> 个文件…
                </span>
            </div>

            @unless ($isPicker)
                {{-- 批量操作 --}}
                <div x-show="selected.length > 0" x-cloak x-transition class="mx-4 mt-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-sky-200/80 bg-sky-50/90 px-4 py-2.5 text-xs">
                    <div class="flex items-center gap-2 font-bold text-sky-900">
                        <span class="flex h-5 min-w-5 items-center justify-center rounded-md bg-sky-600 px-1 font-mono text-[11px] text-white" x-text="selected.length"></span>
                        已选择 <span x-text="selected.length"></span> 个文件
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="adm-btn adm-btn-secondary adm-btn-sm" @click="toggleAll()" x-text="allSelected ? '取消全选' : '全选本页'"></button>
                        @if ($canUpdate)
                        <button type="button" class="adm-btn adm-btn-secondary adm-btn-sm" @click="askMove(selected)"><x-admin.icon name="folder-move" class="h-3.5 w-3.5" /> 移动到…</button>
                        @endif
                        @if ($canDelete)
                        <button type="button" class="adm-btn adm-btn-danger adm-btn-sm" @click="askDelete(selected)"><x-admin.icon name="trash" class="h-3.5 w-3.5" /> 删除所选</button>
                        @endif
                        <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" @click="selected = []">取消选择</button>
                    </div>
                </div>
            @endunless

            <div class="relative min-h-[280px] flex-1 overflow-y-auto p-4">
                {{-- 网格 --}}
                <div x-show="view === 'grid'" @class(['grid gap-3', 'grid-cols-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-6' => ! $isPicker, 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-5' => $isPicker])>
                    <template x-for="file in files" :key="file.id">
                        <div class="group relative overflow-hidden rounded-xl border bg-white transition"
                             :class="(isSelected(file) || isPicked(file)) ? 'border-sky-400 ring-2 ring-sky-100' : 'border-slate-200 hover:border-slate-300 hover:shadow-sm'">
                            <button type="button" class="adm-checker block aspect-square w-full" @click="clickFile(file)" @if ($isPicker) @dblclick="quickPick(file)" @endif :title="file.name">
                                <template x-if="file.is_image"><img :src="file.url" :alt="file.name" loading="lazy" class="h-full w-full object-contain"></template>
                                <template x-if="!file.is_image">
                                    <span class="flex h-full w-full flex-col items-center justify-center gap-1 bg-rose-50 text-rose-500">
                                        <x-admin.icon name="doc" class="h-8 w-8" />
                                        <span class="text-[10px] font-extrabold" x-text="file.extension"></span>
                                    </span>
                                </template>
                            </button>
                            <div class="border-t border-slate-100 px-2 py-1.5">
                                <div class="truncate text-[11px] font-semibold text-slate-700" x-text="file.name"></div>
                                <div class="text-[10px] text-slate-400"><span x-text="file.human_size"></span><span x-show="file.width"> · <span x-text="file.width"></span>×<span x-text="file.height"></span></span></div>
                            </div>
                            @if ($isPicker)
                                <span x-show="isPicked(file)" class="pointer-events-none absolute top-2 right-2 flex h-6 min-w-6 items-center justify-center rounded-full bg-sky-600 px-1.5 text-[11px] font-extrabold text-white shadow ring-2 ring-white">
                                    @if ($multiple)
                                        <span x-text="pickedNumber(file)"></span>
                                    @else
                                        <x-admin.icon name="check" class="h-3.5 w-3.5" stroke="3" />
                                    @endif
                                </span>
                            @else
                                <label @if (! $canUpdate && ! $canDelete) x-show="false" @endif class="absolute top-2 left-2 flex h-6 w-6 cursor-pointer items-center justify-center rounded-md bg-white/90 shadow ring-1 ring-slate-200 transition"
                                       :class="isSelected(file) ? 'opacity-100' : 'opacity-0 group-hover:opacity-100'" @click.stop>
                                    <input type="checkbox" class="h-3.5 w-3.5" :checked="isSelected(file)" @change="toggleSelect(file)" :aria-label="'选择 ' + file.name">
                                </label>
                            @endif
                        </div>
                    </template>
                </div>

                @unless ($isPicker)
                    {{-- 列表 --}}
                    <table class="adm-table" x-show="view === 'list'" x-cloak>
                        <thead>
                            <tr>
                                <th class="w-10"><input type="checkbox" :checked="allSelected" @change="toggleAll()" aria-label="全选"></th>
                                <th>文件</th><th>类型</th><th>大小</th><th>尺寸</th><th>上传时间</th><th class="w-28"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="file in files" :key="file.id">
                                <tr>
                                    <td><input type="checkbox" :checked="isSelected(file)" @change="toggleSelect(file)" :aria-label="'选择 ' + file.name"></td>
                                    <td>
                                        <button type="button" class="flex items-center gap-3 text-left" @click="openDetail(file)">
                                            <span class="adm-checker flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-lg ring-1 ring-slate-200">
                                                <template x-if="file.is_image"><img :src="file.url" alt="" loading="lazy" class="h-full w-full object-cover"></template>
                                                <template x-if="!file.is_image"><x-admin.icon name="doc" class="h-5 w-5 text-rose-500" /></template>
                                            </span>
                                            <span class="font-semibold text-slate-800 hover:text-sky-700" x-text="file.name"></span>
                                        </button>
                                    </td>
                                    <td class="font-mono text-xs" x-text="file.extension"></td>
                                    <td x-text="file.human_size"></td>
                                    <td class="text-slate-500" x-text="file.width ? file.width + '×' + file.height : '—'"></td>
                                    <td class="text-slate-500" x-text="file.created_at"></td>
                                    <td>
                                        <div class="flex justify-end gap-1">
                                            <button type="button" class="adm-icon-btn" @click="copyUrl(file)" title="复制链接" aria-label="复制链接"><x-admin.icon name="link" class="h-4 w-4" /></button>
                                            @if ($canUpdate)
                                            <button type="button" class="adm-icon-btn" @click="askMove([file.id])" title="移动" aria-label="移动"><x-admin.icon name="folder-move" class="h-4 w-4" /></button>
                                            @endif
                                            @if ($canDelete)
                                            <button type="button" class="adm-icon-btn is-danger" @click="askDelete([file.id])" title="删除" aria-label="删除"><x-admin.icon name="trash" class="h-4 w-4" /></button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                @endunless

                {{-- 没有搜到 --}}
                <div x-show="!loading && files.length === 0 && q.trim()" x-cloak class="flex flex-col items-center justify-center py-16 text-center">
                    <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400"><x-admin.icon name="search" class="h-6 w-6" /></div>
                    <p class="mt-3 text-sm font-bold text-slate-700">没有找到文件名包含「<span x-text="q.trim()"></span>」的文件</p>
                    <p class="mt-1 text-xs text-slate-500">搜索的是所有文件夹里的文件名。</p>
                    <button type="button" class="adm-btn adm-btn-secondary adm-btn-sm mt-4" @click="q = ''">清除搜索</button>
                </div>
                {{-- 空文件夹 / 还没有文件：整块是上传区 --}}
                <div x-show="!loading && files.length === 0 && !q.trim()" x-cloak
                     class="flex min-h-[260px] flex-col items-center justify-center rounded-2xl border-2 border-dashed border-slate-200 bg-slate-50/60 px-6 py-12 text-center">
                    <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-white text-sky-600 shadow-sm ring-1 ring-slate-200"><x-admin.icon name="{{ $canUpload ? 'upload' : 'photo' }}" class="h-6 w-6" /></div>
                    <p class="mt-3 text-sm font-bold text-slate-700" x-text="scope === 'folder' ? '这个文件夹还是空的' : (scope === 'root' ? '没有未归类的文件' : '这里还没有文件')">这里还没有文件</p>
                    @if ($canUpload)
                        <p class="mt-1 text-xs text-slate-500">把文件拖到这里，或者点下面的按钮选择文件<span x-show="scope === 'folder' && currentFolder">，会上传到「<span x-text="currentFolder?.name"></span>」</span>。</p>
                        <label class="adm-btn adm-btn-primary mt-4 cursor-pointer">
                            <x-admin.icon name="upload" class="h-4 w-4" /> 上传{{ $imagesOnly ? '图片' : '文件' }}
                            <input type="file" class="hidden" multiple accept="{{ $accept }}" @change="upload($event.target.files); $event.target.value = ''">
                        </label>
                    @endif
                    <p class="mt-4 text-[11px] text-slate-400">支持 JPG、PNG、GIF、WebP、AVIF{{ $imagesOnly ? '' : ' 和 PDF' }}，单个文件最大 {{ App\Services\Media\MediaLibrary::MAX_KILOBYTES / 1024 }} MB。</p>
                </div>

                <div class="mt-4 text-center" x-show="hasMore">
                    <button type="button" class="adm-btn adm-btn-secondary" @click="loadMore()" :disabled="loading" x-text="loading ? '加载中…' : '加载更多'"></button>
                </div>
                {{-- 加载中：占位方块 --}}
                <div x-show="loading && files.length === 0" @class(['grid gap-3', 'grid-cols-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-6' => ! $isPicker, 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-5' => $isPicker]) aria-label="加载中">
                    @for ($i = 0; $i < ($isPicker ? 10 : 12); $i++)
                        <div class="overflow-hidden rounded-xl border border-slate-100 bg-white">
                            <div class="aspect-square animate-pulse bg-slate-100"></div>
                            <div class="space-y-1.5 px-2 py-2"><div class="h-2.5 w-3/4 animate-pulse rounded bg-slate-100"></div><div class="h-2 w-1/2 animate-pulse rounded bg-slate-100"></div></div>
                        </div>
                    @endfor
                </div>

                {{-- 拖拽上传遮罩 --}}
                <div x-show="dragOver" x-cloak class="pointer-events-none absolute inset-2 flex items-center justify-center rounded-2xl border-2 border-dashed border-sky-400 bg-sky-50/90 text-sm font-bold text-sky-700">
                    松开鼠标，上传到<span x-text="scope === 'folder' && currentFolder ? '「' + currentFolder.name + '」' : '未归类'"></span>
                </div>
            </div>

        </section>
    </div>

    @if ($isPicker)
        {{-- 底栏：已选的文件（可以单个移除）和按钮 --}}
        <div class="flex flex-wrap items-center gap-3 border-t border-slate-200 bg-slate-50/80 px-5 py-3">
            <div class="flex min-w-0 flex-1 items-center gap-3">
                <div class="flex shrink-0 items-center gap-1.5" x-show="picked.length > 0" x-cloak>
                    <template x-for="(file, index) in picked.slice(0, 6)" :key="file.id">
                        <button type="button" class="group/thumb adm-checker relative h-10 w-10 overflow-hidden rounded-lg ring-1 ring-slate-200" @click="unpick(file)" :title="'移除 ' + file.name" :aria-label="'移除 ' + file.name">
                            <template x-if="file.is_image"><img :src="file.url" alt="" class="h-full w-full object-cover"></template>
                            <template x-if="!file.is_image"><span class="flex h-full w-full items-center justify-center bg-rose-50 text-rose-500"><x-admin.icon name="doc" class="h-5 w-5" /></span></template>
                            <span class="absolute inset-0 flex items-center justify-center bg-slate-900/55 text-white opacity-0 transition group-hover/thumb:opacity-100"><x-admin.icon name="x" class="h-4 w-4" stroke="2.4" /></span>
                        </button>
                    </template>
                    <span x-show="picked.length > 6" class="flex h-10 min-w-10 items-center justify-center rounded-lg bg-slate-200/70 px-1.5 text-xs font-bold text-slate-600" x-text="'+' + (picked.length - 6)"></span>
                </div>
                <p class="min-w-0 text-xs text-slate-500">
                    <span x-show="picked.length === 0">还没有选择{{ $imagesOnly ? '图片' : '文件' }}{{ $max ? '，最多可以选 '.$max.' 个' : '' }}</span>
                    <span x-show="picked.length > 0" x-cloak>已选 <strong class="text-slate-900" x-text="picked.length"></strong> 个{{ $max ? '，最多 '.$max.' 个' : '' }}</span>
                </p>
                @if ($multiple)
                    <button type="button" x-show="picked.length > 1" x-cloak class="adm-btn adm-btn-ghost adm-btn-sm shrink-0" @click="picked = []">清空</button>
                @endif
            </div>
            <div class="flex shrink-0 gap-2">
                <button type="button" class="adm-btn adm-btn-secondary" @click="cancelPick()">取消</button>
                <button type="button" class="adm-btn adm-btn-primary" :disabled="picked.length === 0" @click="confirmPick()">
                    <x-admin.icon name="check" class="h-4 w-4" stroke="2.4" />
                    @if ($multiple)
                        <span x-text="picked.length ? '使用所选（' + picked.length + '）' : '使用所选'">使用所选</span>
                    @else
                        使用所选
                    @endif
                </button>
            </div>
        </div>
    @endif

    @unless ($isPicker)
        {{-- 详情抽屉 --}}
        <div x-show="detail" x-cloak class="adm-overlay fixed inset-0 z-[85] flex justify-end bg-slate-950/40" @click.self="detail = null" @keydown.escape.window="detail = null">
            <aside x-show="detail" x-transition:enter="transition duration-200" x-transition:enter-start="translate-x-full" class="flex h-full w-full max-w-md flex-col bg-white shadow-2xl">
                <template x-if="detail">
                    <div class="flex h-full flex-col">
                        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                            <h3 class="truncate text-sm font-extrabold text-slate-900" x-text="detail.name"></h3>
                            <button type="button" class="adm-icon-btn" @click="detail = null" aria-label="关闭"><x-admin.icon name="x" class="h-4 w-4" /></button>
                        </div>
                        <div class="flex-1 space-y-5 overflow-y-auto p-5">
                            <div class="adm-checker flex aspect-[4/3] items-center justify-center overflow-hidden rounded-xl ring-1 ring-slate-200">
                                <template x-if="detail.is_image"><img :src="detail.url" :alt="detail.name" class="max-h-full max-w-full object-contain"></template>
                                <template x-if="!detail.is_image"><a :href="detail.url" target="_blank" rel="noopener" class="flex flex-col items-center gap-2 text-rose-500"><x-admin.icon name="doc" class="h-12 w-12" /><span class="text-xs font-bold">打开 PDF ↗</span></a></template>
                            </div>
                            <dl class="grid grid-cols-2 gap-3 text-xs">
                                <div><dt class="font-bold text-slate-400">大小</dt><dd class="mt-0.5 font-semibold" x-text="detail.human_size"></dd></div>
                                <div><dt class="font-bold text-slate-400">尺寸</dt><dd class="mt-0.5 font-semibold" x-text="detail.width ? detail.width + ' × ' + detail.height : '—'"></dd></div>
                                <div><dt class="font-bold text-slate-400">类型</dt><dd class="mt-0.5 font-semibold" x-text="detail.mime_type"></dd></div>
                                <div><dt class="font-bold text-slate-400">上传时间</dt><dd class="mt-0.5 font-semibold" x-text="detail.created_at"></dd></div>
                            </dl>
                            <div>
                                <label class="adm-label">显示名称</label>
                                <div class="flex gap-2">
                                    <input type="text" class="adm-input" x-model="detailName" maxlength="100" @keydown.enter.prevent="renameDetail()" @disabled(! $canUpdate)>
                                    @if ($canUpdate)
                                    <button type="button" class="adm-btn adm-btn-dark" @click="renameDetail()">保存</button>
                                    @endif
                                </div>
                                <p class="adm-hint">只改显示名称，文件链接不变，已经使用它的地方不受影响。</p>
                            </div>
                            <div>
                                <label class="adm-label">文件链接</label>
                                <div class="flex gap-2">
                                    <input type="text" class="adm-input font-mono text-[11px]" :value="detail.url" readonly @focus="$event.target.select()">
                                    <button type="button" class="adm-btn adm-btn-secondary" @click="copyUrl(detail)">复制</button>
                                </div>
                            </div>
                            <div>
                                <div class="adm-label">使用位置</div>
                                <p x-show="detailUsages === null" class="text-xs text-slate-400">正在检查…</p>
                                <p x-show="detailUsages && detailUsages.length === 0" class="text-xs text-slate-400">没有被使用，可以安全删除。</p>
                                <ul class="space-y-1 text-xs text-slate-600" x-show="detailUsages && detailUsages.length">
                                    <template x-for="usage in detailUsages || []" :key="usage"><li class="rounded-lg bg-slate-50 px-3 py-1.5" x-text="usage"></li></template>
                                </ul>
                            </div>
                        </div>
                        <div class="flex justify-between gap-2 border-t border-slate-100 px-5 py-4">
                            @if ($canDelete)
                            <button type="button" class="adm-btn adm-btn-secondary text-rose-600" @click="askDelete([detail.id])"><x-admin.icon name="trash" class="h-4 w-4" /> 删除</button>
                            @endif
                            @if ($canUpdate)
                            <button type="button" class="adm-btn adm-btn-secondary" @click="askMove([detail.id])"><x-admin.icon name="folder-move" class="h-4 w-4" /> 移动到…</button>
                            @endif
                        </div>
                    </div>
                </template>
            </aside>
        </div>
    @endunless

    {{-- 文件夹名称输入 --}}
    <div x-show="prompt.open" x-cloak class="fixed inset-0 z-[96] flex items-start justify-center bg-slate-950/50 px-4 pt-[15vh] backdrop-blur-sm" @keydown.escape.stop="prompt.open = false">
        <form class="w-full max-w-sm rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl" @submit.prevent="submitPrompt()" @click.outside="prompt.open = false">
            <h3 class="text-[15px] font-extrabold text-slate-900" x-text="prompt.title"></h3>
            <label class="adm-label mt-4" x-text="prompt.label"></label>
            <input type="text" class="adm-input" x-ref="promptInput" x-model="prompt.value" maxlength="100" required>
            <div class="mt-5 flex justify-end gap-2">
                <button type="button" class="adm-btn adm-btn-secondary" @click="prompt.open = false">取消</button>
                <button type="submit" class="adm-btn adm-btn-primary">确定</button>
            </div>
        </form>
    </div>

    {{-- 移动文件 --}}
    <div x-show="moveDialog.open" x-cloak class="fixed inset-0 z-[96] flex items-start justify-center bg-slate-950/50 px-4 pt-[15vh] backdrop-blur-sm" @keydown.escape.stop="moveDialog.open = false">
        <div class="w-full max-w-sm rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl" @click.outside="moveDialog.open = false">
            <h3 class="text-[15px] font-extrabold text-slate-900">移动 <span x-text="moveDialog.ids.length"></span> 个文件</h3>
            <label class="adm-label mt-4">目标文件夹</label>
            <select class="adm-input" x-model="moveDialog.target">
                <option value="">根目录（未归类）</option>
                <template x-for="option in folderOptions" :key="option.id">
                    <option :value="String(option.id)" x-text="option.label" :selected="String(option.id) === moveDialog.target"></option>
                </template>
            </select>
            <div class="mt-5 flex justify-end gap-2">
                <button type="button" class="adm-btn adm-btn-secondary" @click="moveDialog.open = false">取消</button>
                <button type="button" class="adm-btn adm-btn-primary" @click="doMove()">移动</button>
            </div>
        </div>
    </div>
</div>
