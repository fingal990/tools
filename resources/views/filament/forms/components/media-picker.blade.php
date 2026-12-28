@php
    $statePath = $getStatePath();
    $modalId = $getModalId();
    $isMultiple = $isMultiple();
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{
            state: $wire.$entangle(@js($statePath)),
            multiple: @js($isMultiple),
            max: @js($getMaxItems()),
            items: @js((object) $getMediaItems()),
            get list() {
                if (this.multiple) return Array.isArray(this.state) ? this.state : []
                return this.state ? [this.state] : []
            },
            add(files) {
                files.forEach((file) => (this.items[file.path] = file))
                if (! this.multiple) {
                    this.state = files.length ? files[0].path : null
                    return
                }
                const next = [...this.list]
                files.forEach((file) => { if (! next.includes(file.path)) next.push(file.path) })
                this.state = this.max ? next.slice(0, this.max) : next
            },
            remove(path) {
                this.state = this.multiple ? this.list.filter((item) => item !== path) : null
            },
            move(index, step) {
                const next = [...this.list]
                const target = index + step
                if (target < 0 || target >= next.length) return
                ;[next[index], next[target]] = [next[target], next[index]]
                this.state = next
            },
        }"
        x-on:media-picked.window="if ($event.detail.field === @js($statePath)) add($event.detail.files)"
        class="space-y-3"
    >
        <ul x-show="list.length" class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-5">
            <template x-for="(path, index) in list" x-bind:key="path">
                <li class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xs">
                    <div class="relative flex aspect-square items-center justify-center bg-slate-50 p-1">
                        <template x-if="items[path]?.image !== false">
                            <img x-bind:src="items[path]?.url" alt="" class="h-full w-full object-contain">
                        </template>
                        <template x-if="items[path]?.image === false">
                            <span class="text-xs font-semibold text-slate-500" x-text="(items[path]?.name ?? path).split('.').pop().toUpperCase()"></span>
                        </template>
                        @if ($isMultiple)
                            <span x-show="index === 0" class="absolute left-1.5 top-1.5 rounded-md bg-sky-600 px-1.5 py-0.5 text-[10px] font-bold text-white shadow-xs">主图</span>
                        @endif
                    </div>
                    <div class="flex items-center gap-1 border-t border-slate-100 px-1.5 py-1.5">
                        <span class="min-w-0 flex-1 truncate px-1 text-xs font-medium text-slate-700" x-text="items[path]?.name ?? path" x-bind:title="items[path]?.name ?? path"></span>
                        @if ($isMultiple)
                            <button type="button" x-on:click="move(index, -1)" x-bind:disabled="index === 0" class="rounded p-1 text-slate-500 hover:bg-slate-100 disabled:opacity-30" title="左移">
                                <x-filament::icon icon="heroicon-m-chevron-left" class="h-4 w-4" />
                            </button>
                            <button type="button" x-on:click="move(index, 1)" x-bind:disabled="index === list.length - 1" class="rounded p-1 text-slate-500 hover:bg-slate-100 disabled:opacity-30" title="右移">
                                <x-filament::icon icon="heroicon-m-chevron-right" class="h-4 w-4" />
                            </button>
                        @endif
                        <button type="button" x-on:click="remove(path)" class="rounded p-1 text-rose-600 hover:bg-rose-50" title="移除">
                            <x-filament::icon icon="heroicon-m-x-mark" class="h-4 w-4" />
                        </button>
                    </div>
                </li>
            </template>
        </ul>

        @if ($canBrowse())
            <div class="flex flex-wrap items-center gap-3 rounded-xl border border-dashed border-slate-300 bg-slate-50/70 p-3.5">
                <x-filament::button
                    color="primary"
                    size="sm"
                    icon="heroicon-o-photo"
                    x-on:click="$dispatch('open-modal', { id: '{{ $modalId }}' })"
                    x-bind:disabled="multiple && max && list.length >= max"
                >
                    <span x-text="list.length && ! multiple ? '从媒体库替换' : '从媒体库点选 / 上传'"></span>
                </x-filament::button>
                <span class="text-xs text-slate-500">点击弹出文件管理器，支持按目录浏览与上传新文件</span>
                @if ($getMaxItems())
                    <span class="ml-auto rounded-md bg-white px-2 py-0.5 text-xs font-semibold text-slate-500 ring-1 ring-slate-200" x-text="list.length + ' / ' + max"></span>
                @endif
            </div>

            <x-filament::modal
                :id="$modalId"
                width="6xl"
                :heading="$isMultiple ? '从媒体库点选图片或文件（支持多选）' : '从媒体库点选图片或文件'"
                description="支持按文件夹浏览、新建文件夹、拖拽或点击上传文件，点选后自动回填。"
            >
                @livewire(\App\Livewire\MediaPicker::class, [
                    'field' => $statePath,
                    'modalId' => $modalId,
                    'multiple' => $isMultiple,
                    'imagesOnly' => $isImagesOnly(),
                ], key($modalId))
            </x-filament::modal>
        @else
            <p class="text-sm text-slate-500">当前账号无媒体文件管理权限。</p>
        @endif
    </div>
</x-dynamic-component>
