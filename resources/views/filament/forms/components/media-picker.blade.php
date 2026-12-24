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
        <ul x-show="list.length" class="grid grid-cols-3 gap-3 sm:grid-cols-4 lg:grid-cols-5">
            <template x-for="(path, index) in list" x-bind:key="path">
                <li class="overflow-hidden rounded-lg border border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900">
                    <div class="relative flex aspect-square items-center justify-center bg-gray-100 dark:bg-gray-800">
                        <template x-if="items[path]?.image !== false">
                            <img x-bind:src="items[path]?.url" alt="" class="h-full w-full object-contain">
                        </template>
                        <template x-if="items[path]?.image === false">
                            <span class="text-xs font-semibold text-gray-500" x-text="(items[path]?.name ?? path).split('.').pop().toUpperCase()"></span>
                        </template>
                        @if ($isMultiple)
                            <span x-show="index === 0" class="absolute left-1 top-1 rounded bg-primary-600 px-1.5 py-0.5 text-[10px] font-semibold text-white">Main</span>
                        @endif
                    </div>
                    <div class="flex items-center gap-1 px-1 py-1">
                        <span class="min-w-0 flex-1 truncate px-1 text-xs" x-text="items[path]?.name ?? path" x-bind:title="items[path]?.name ?? path"></span>
                        @if ($isMultiple)
                            <button type="button" x-on:click="move(index, -1)" x-bind:disabled="index === 0" class="rounded p-1 text-gray-500 hover:bg-gray-100 disabled:opacity-30 dark:hover:bg-white/5" title="Move left">
                                <x-filament::icon icon="heroicon-m-chevron-left" class="h-4 w-4" />
                            </button>
                            <button type="button" x-on:click="move(index, 1)" x-bind:disabled="index === list.length - 1" class="rounded p-1 text-gray-500 hover:bg-gray-100 disabled:opacity-30 dark:hover:bg-white/5" title="Move right">
                                <x-filament::icon icon="heroicon-m-chevron-right" class="h-4 w-4" />
                            </button>
                        @endif
                        <button type="button" x-on:click="remove(path)" class="rounded p-1 text-danger-600 hover:bg-danger-50 dark:hover:bg-white/5" title="Remove">
                            <x-filament::icon icon="heroicon-m-x-mark" class="h-4 w-4" />
                        </button>
                    </div>
                </li>
            </template>
        </ul>

        @if ($canBrowse())
        <div class="flex items-center gap-3">
            <x-filament::button
                color="gray"
                icon="heroicon-o-photo"
                x-on:click="$dispatch('open-modal', { id: @js($modalId) })"
                x-bind:disabled="multiple && max && list.length >= max"
            >
                <span x-text="list.length && ! multiple ? 'Replace file' : 'Choose from file manager'"></span>
            </x-filament::button>
            @if ($getMaxItems())
                <span class="text-xs text-gray-500" x-text="list.length + ' / ' + max"></span>
            @endif
        </div>

        <x-filament::modal :id="$modalId" width="6xl" :heading="$isMultiple ? 'Choose files' : 'Choose a file'">
            @livewire(\App\Livewire\MediaPicker::class, [
                'field' => $statePath,
                'modalId' => $modalId,
                'multiple' => $isMultiple,
                'imagesOnly' => $isImagesOnly(),
            ], key($modalId))
        </x-filament::modal>
        @else
            <p class="text-sm text-gray-500">You do not have access to the file manager.</p>
        @endif
    </div>
</x-dynamic-component>
