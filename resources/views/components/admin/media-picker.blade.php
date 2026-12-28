{{--
    表单里的图片选择字段，从文件管理器里选文件。提交的是文件路径（multiple 时是 name[] 数组，按显示顺序）。
    <x-admin.media-picker name="images" label="商品图片" :value="$product->images" multiple :max="10" />
    后端用 App\Rules\MediaPath 校验路径。
--}}
@props(['name', 'label' => null, 'value' => null, 'multiple' => false, 'max' => null, 'imagesOnly' => true, 'hint' => null])
@php
    $errorKey = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $paths = collect($multiple ? (array) old($errorKey, $value ?? []) : [old($errorKey, $value)])
        ->filter(fn ($path) => is_string($path) && $path !== '')
        ->values();
    $known = \App\Models\MediaFile::query()->whereIn('path', $paths)->get()->keyBy('path');
    $items = $paths->map(fn (string $path) => [
        'path' => $path,
        'url' => \Illuminate\Support\Facades\Storage::disk(\App\Models\MediaFile::DISK)->url($path),
        'name' => $known->get($path)?->name ?? basename($path),
        'is_image' => in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), \App\Services\Media\MediaLibrary::IMAGE_EXTENSIONS, true),
    ])->all();
    $pickerId = 'picker-'.\Illuminate\Support\Str::slug($errorKey).'-'.\Illuminate\Support\Str::random(4);
    $canBrowse = auth('admin')->user()?->hasPermission(\App\Enums\AdminPermission::ManageMedia);
    $invalid = $errors->has($errorKey) || $errors->has($errorKey.'.*');
@endphp
<x-admin.field :name="$name" :label="$label" :hint="$hint" :class="$attributes->get('class')">
    <div x-data="adminMediaPicker({ id: @js($pickerId), items: @js($items), multiple: @js((bool) $multiple), max: @js($max) })"
         @media-picked.window="receive($event)" @media-picker-close="open = false" {{ $attributes->except('class') }}>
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

        @if ($canBrowse)
            <template x-teleport="body">
                <div x-show="open" x-cloak class="adm-overlay fixed inset-0 z-[90] flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-sm" @keydown.escape.window="open = false" role="dialog" aria-modal="true">
                    <div class="flex h-[85vh] w-full max-w-6xl flex-col rounded-2xl border border-slate-200 bg-slate-100 shadow-2xl" @click.outside="open = false">
                        <div class="flex items-center justify-between border-b border-slate-200 bg-white px-5 py-3.5">
                            <h3 class="text-[15px] font-extrabold text-slate-900">从文件管理器选择{{ $label ? '：'.$label : '' }}</h3>
                            <button type="button" class="adm-icon-btn" @click="open = false" aria-label="关闭"><x-admin.icon name="x" class="h-4 w-4" /></button>
                        </div>
                        <x-admin.media-library mode="picker" :field="$pickerId" :multiple="$multiple" :images-only="$imagesOnly" :max="$max" class="min-h-0 flex-1 p-4" />
                    </div>
                </div>
            </template>
        @endif
    </div>
</x-admin.field>
