{{--
    富文本编辑器（TipTap）。<x-admin.rich-editor name="content" label="页面内容" :value="$page->content" />
    内容写进隐藏的 textarea，跟表单一起提交。前台显示时由 Str::sanitizeHtml 过滤。
--}}
@props(['name', 'label' => null, 'value' => null, 'hint' => null, 'required' => false, 'placeholder' => '开始输入内容…'])
@php
    $errorKey = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $pickerId = 'editor-'.\Illuminate\Support\Str::slug($errorKey).'-'.\Illuminate\Support\Str::random(4);
    $canBrowse = auth('admin')->user()?->hasPermission(\App\Enums\AdminPermission::MediaView);
    $canUpload = auth('admin')->user()?->hasPermission(\App\Enums\AdminPermission::MediaUpload);
    $invalid = $errors->has($errorKey);
    $buttons = [
        ['bold', 'toggleBold', 'B', '加粗', 'font-black'],
        ['italic', 'toggleItalic', 'I', '斜体', 'italic font-serif'],
        ['underline', 'toggleUnderline', 'U', '下划线', 'underline'],
        ['strike', 'toggleStrike', 'S', '删除线', 'line-through'],
    ];
    $blocks = [
        ['h2', 'toggleHeading', 'H2', '大标题', "{ level: 2 }"],
        ['h3', 'toggleHeading', 'H3', '小标题', "{ level: 3 }"],
        ['bulletList', 'toggleBulletList', '• 列表', '无序列表', ''],
        ['orderedList', 'toggleOrderedList', '1. 列表', '有序列表', ''],
        ['blockquote', 'toggleBlockquote', '“ 引用', '引用', ''],
    ];
@endphp
<x-admin.field :name="$name" :label="$label" :hint="$hint" :required="$required" {{ $attributes->only('class') }}>
    <div x-data="adminRichEditor({ uploadUrl: @js(route('admin.media.editor-upload')), pickerId: @js($pickerId), placeholder: @js($placeholder), canUpload: @js((bool) $canUpload) })"
         @media-picked.window="receive($event)" @media-picker-close="open = false"
         @class(['overflow-hidden rounded-xl border bg-white focus-within:border-sky-400 focus-within:ring-3 focus-within:ring-sky-100', 'border-rose-300' => $invalid, 'border-slate-200' => ! $invalid])>
        <div class="flex flex-wrap items-center gap-0.5 border-b border-slate-100 bg-slate-50 px-2 py-1.5" role="toolbar" aria-label="编辑工具栏" x-show="!readonly">
            <template x-if="!source">
                <div class="flex flex-wrap items-center gap-0.5">
                    @foreach ($buttons as [$key, $command, $text, $title, $style])
                        <button type="button" class="h-8 min-w-8 rounded-lg px-2 text-[13px] text-slate-600 transition hover:bg-white hover:text-slate-900 {{ $style }}"
                                :class="state.{{ $key }} && 'bg-white text-sky-700 shadow-sm ring-1 ring-slate-200'" @click="run('{{ $command }}')" title="{{ $title }}" aria-label="{{ $title }}">{{ $text }}</button>
                    @endforeach
                    <span class="mx-1 h-5 w-px bg-slate-200"></span>
                    @foreach ($blocks as [$key, $command, $text, $title, $args])
                        <button type="button" class="h-8 rounded-lg px-2 text-[12px] font-bold text-slate-600 transition hover:bg-white hover:text-slate-900"
                                :class="state.{{ $key }} && 'bg-white text-sky-700 shadow-sm ring-1 ring-slate-200'" @click="run('{{ $command }}'{{ $args ? ', '.$args : '' }})" title="{{ $title }}" aria-label="{{ $title }}">{{ $text }}</button>
                    @endforeach
                    <span class="mx-1 h-5 w-px bg-slate-200"></span>
                    <button type="button" class="adm-icon-btn h-8 w-8" :class="state.link && 'bg-white text-sky-700 ring-1 ring-slate-200'" @click="setLink()" title="链接" aria-label="链接"><x-admin.icon name="link" class="h-4 w-4" /></button>
                    @if ($canUpload)
                    <label class="adm-icon-btn h-8 w-8 cursor-pointer" title="上传图片" aria-label="上传图片">
                        <x-admin.icon name="upload" class="h-4 w-4" />
                        <input type="file" class="hidden" accept="image/jpeg,image/png,image/gif,image/webp,image/avif" multiple @change="handleFiles($event.target.files); $event.target.value = ''">
                    </label>
                    @endif
                    @if ($canBrowse)
                        <button type="button" class="adm-icon-btn h-8 w-8" @click="openLibrary()" title="从文件管理器插入图片" aria-label="从文件管理器插入图片"><x-admin.icon name="photo" class="h-4 w-4" /></button>
                    @endif
                    <button type="button" class="h-8 rounded-lg px-2 text-[11px] font-bold text-slate-600 hover:bg-white" x-show="state.image" @click="editAlt()" title="图片说明">ALT</button>
                    <button type="button" class="adm-icon-btn h-8 w-8" @click="run('setHorizontalRule')" title="分隔线" aria-label="分隔线"><x-admin.icon name="minus" class="h-4 w-4" /></button>
                    <span class="mx-1 h-5 w-px bg-slate-200"></span>
                    <button type="button" class="adm-icon-btn h-8 w-8" :disabled="!state.canUndo" :class="!state.canUndo && 'opacity-30'" @click="run('undo')" title="撤销" aria-label="撤销"><x-admin.icon name="undo" class="h-4 w-4" /></button>
                </div>
            </template>
            <span class="ml-auto flex items-center gap-2">
                <span x-show="uploading > 0" x-cloak class="text-[11px] font-semibold text-sky-600">正在上传图片…</span>
                <button type="button" class="h-8 rounded-lg px-2 text-[11px] font-bold transition" :class="source ? 'bg-slate-900 text-white' : 'text-slate-500 hover:bg-white'" @click="toggleSource()" title="查看 / 编辑 HTML 源码">
                    <span class="inline-flex items-center gap-1"><x-admin.icon name="code" class="h-3.5 w-3.5" /> HTML</span>
                </button>
            </span>
        </div>

        <div x-show="!source" x-ref="editor" class="max-h-[640px] overflow-y-auto"></div>
        <textarea x-ref="input" name="{{ $name }}" x-show="source" x-cloak @input="html = $event.target.value" rows="14" spellcheck="false"
                  class="block w-full border-0 bg-slate-950 p-4 font-mono text-[12px] leading-relaxed text-slate-100 focus:outline-none" aria-label="{{ $label ?? $name }} HTML">{{ old($errorKey, $value) }}</textarea>

        @if ($canBrowse)
            <x-admin.media-modal :id="$pickerId" title="插入图片" multiple />
        @endif
    </div>
</x-admin.field>
