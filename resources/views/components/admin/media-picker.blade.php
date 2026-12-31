{{--
    表单里的图片选择字段，从文件管理器里选文件。提交的是文件路径（multiple 时是 name[] 数组，按显示顺序）。
    <x-admin.media-picker name="images" label="商品图片" :value="$product->images" multiple :max="10" />
    后端用 App\Rules\MediaPath 校验路径。en：标签后面浅色的英文名（见 x-admin.field）。required：标签后面加红色 *（只是标记，必填由后端校验）。
--}}
@props(['name', 'label' => null, 'en' => null, 'value' => null, 'multiple' => false, 'max' => null, 'imagesOnly' => true, 'hint' => null, 'required' => false, 'altName' => null, 'alts' => []])
{{-- altName（仅 multiple）：每张图下面加一个 Alt 输入框，按图片顺序提交 altName[]，例如 image_alts[]。 --}}
@php
    $errorKey = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $rawPaths = $multiple ? (array) old($errorKey, $value ?? []) : [old($errorKey, $value)];
    $altValues = $multiple && $altName ? array_values((array) old($altName, $alts ?? [])) : [];
    $paths = collect($rawPaths)
        ->filter(fn ($path) => is_string($path) && $path !== '')
        ->values();
    $known = \App\Models\MediaFile::query()->whereIn('path', $paths)->get()->keyBy('path');
    $items = $paths->map(fn (string $path, int $index) => [
        'path' => $path,
        'url' => \Illuminate\Support\Facades\Storage::disk(\App\Models\MediaFile::DISK)->url($path),
        'name' => $known->get($path)?->name ?? basename($path),
        'is_image' => in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), \App\Services\Media\MediaLibrary::IMAGE_EXTENSIONS, true),
        'alt' => (string) ($altValues[$index] ?? ''),
    ])->all();
    $pickerId = 'picker-'.\Illuminate\Support\Str::slug($errorKey).'-'.\Illuminate\Support\Str::random(4);
    $canBrowse = auth('admin')->user()?->hasPermission(\App\Enums\AdminPermission::MediaView);
    $invalid = $errors->has($errorKey) || $errors->has($errorKey.'.*');
@endphp
<x-admin.field :name="$name" :label="$label" :en="$en" :hint="$hint" :required="$required" :class="$attributes->get('class')">
    <div x-data="adminMediaPicker({ id: @js($pickerId), items: @js($items), multiple: @js((bool) $multiple), max: @js($max) })"
         @media-picked.window="receive($event)" {{ $attributes->except('class') }}>
        @if ($multiple)
            <template x-for="item in items" :key="item.path">
                <input type="hidden" name="{{ $name }}[]" :value="item.path">
            </template>
            {{-- 全部移除后也要提交一个空值，后端才知道要清空 --}}
            <input type="hidden" name="{{ $name }}[]" value="" :disabled="items.length > 0">
        @else
            <input type="hidden" name="{{ $name }}" :value="items[0]?.path ?? ''">
        @endif

        <div @class(['flex flex-wrap gap-3 rounded-xl border border-dashed p-3', 'border-rose-300 bg-rose-50/40' => $invalid, 'border-slate-200 bg-slate-50/50' => ! $invalid])>
            <template x-for="(item, index) in items" :key="item.path">
                <div class="group relative h-24 w-24 overflow-hidden rounded-xl bg-white ring-1 ring-slate-200"
                     draggable="true" @dragstart="dragging = index" @dragover.prevent @drop.prevent="drop(index)" @dragend="dragging = null"
                     :class="dragging === index && 'opacity-40'" :title="item.name">
                    <template x-if="item.is_image"><img :src="item.url" :alt="item.name" class="adm-checker h-full w-full object-contain"></template>
                    <template x-if="!item.is_image"><span class="flex h-full w-full flex-col items-center justify-center bg-rose-50 text-rose-500"><x-admin.icon name="doc" class="h-7 w-7" /><span class="mt-1 max-w-full truncate px-1 text-[10px]" x-text="item.name"></span></span></template>
                    @if ($multiple)
                        <span x-show="index === 0" class="absolute bottom-1 left-1 rounded-md bg-slate-900/80 px-1.5 py-0.5 text-[10px] font-bold text-white">主图</span>
                    @endif
                    <button type="button" @click="remove(index)" class="absolute top-1 right-1 flex h-6 w-6 items-center justify-center rounded-full bg-white/95 text-slate-500 opacity-0 shadow ring-1 ring-slate-200 transition group-hover:opacity-100 hover:text-rose-600" aria-label="移除">
                        <x-admin.icon name="x" class="h-3.5 w-3.5" stroke="2.4" />
                    </button>
                </div>
            </template>

            @if ($canBrowse)
                <button type="button" @click="openPicker()" x-show="{{ $multiple ? ($max ? "items.length < {$max}" : 'true') : 'true' }}"
                        class="flex h-24 w-24 flex-col items-center justify-center gap-1 rounded-xl border border-dashed border-slate-300 bg-white text-[11px] font-bold text-slate-500 transition hover:border-sky-300 hover:text-sky-700">
                    <x-admin.icon name="photo" class="h-5 w-5" />
                    <span x-text="items.length && !multiple ? '更换' : '从文件管理器选择'">从文件管理器选择</span>
                </button>
            @else
                <p x-show="items.length === 0" class="py-6 text-xs text-slate-400">你的账号没有文件管理器权限。</p>
            @endif
        </div>
        @if ($multiple)
            <p class="adm-hint">拖动图片调整顺序，第一张为主图。{{ $max ? '最多 '.$max.' 张。' : '' }}</p>
        @endif

        @if ($multiple && $altName)
            <div class="mt-3 space-y-2" x-show="items.length > 0">
                <div class="adm-label">图片说明（Alt 文字） <span class="font-normal text-slate-400">— 搜索引擎和读屏软件读取的图片说明（英文）；留空时用名称</span></div>
                <template x-for="(item, index) in items" :key="'alt-' + item.path">
                    <div class="flex items-center gap-2">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-slate-100 ring-1 ring-slate-200">
                            <img x-show="item.is_image" :src="item.url" alt="" class="h-full w-full object-cover">
                        </span>
                        <input type="text" name="{{ $altName }}[]" x-model="item.alt" maxlength="255" class="adm-input" :aria-label="`第 ${index + 1} 张图片的说明（Alt 文字）`"
                               placeholder="例如 P3.91 outdoor rental LED screen on a concert stage">
                    </div>
                </template>
            </div>
        @endif

        @if ($canBrowse)
            <x-admin.media-modal :id="$pickerId" :title="'从文件管理器选择'.($label ? '：'.$label : '')" :multiple="$multiple" :images-only="$imagesOnly" :max="$max" />
        @endif
    </div>
</x-admin.field>
