@php
    $editing = $banner->exists;
    $readonly = $editing && ! auth('admin')->user()->can('update', $banner);
    $canDelete = $editing && auth('admin')->user()->can('delete', $banner);
    $datetime = fn ($value) => $value?->format('Y-m-d\TH:i');
@endphp
<x-layouts.admin :title="$editing ? '编辑轮播图' : '新增轮播图'">
    @if ($canDelete)
        <form id="delete-banner" method="POST" action="{{ route('admin.banners.destroy', $banner) }}" x-data
              x-confirm="{ title: '删除轮播图', message: '删除后无法恢复，图片文件仍保留在文件管理器里。', danger: true }">
            @csrf
            @method('DELETE')
        </form>
    @endif

    <form method="POST" action="{{ $editing ? route('admin.banners.update', $banner) : route('admin.banners.store') }}" class="mx-auto w-full max-w-4xl space-y-6">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        @if ($readonly)
            <x-admin.readonly-notice />
        @endif

        <x-admin.page-header :title="$editing ? '编辑轮播图：'.$banner->title : '新增轮播图'" :back="route('admin.banners.index')">
            <x-slot:actions>
                @if ($canDelete)
                    <button type="submit" form="delete-banner" class="adm-btn adm-btn-secondary text-rose-600"><x-admin.icon name="trash" class="h-4 w-4" /> 删除</button>
                @endif
                @unless ($readonly)
                    <button type="submit" class="adm-btn adm-btn-primary">{{ $editing ? '保存修改' : '添加轮播图' }}</button>
                @endunless
            </x-slot:actions>
        </x-admin.page-header>

        <fieldset @disabled($readonly) class="min-w-0 space-y-6">
            <x-admin.card title="图片" description="电脑端建议 1920×640 像素；手机端图片可选（建议 800×800），不传时手机也用电脑端图片。">
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-admin.media-picker name="image" label="电脑端图片 *" :value="$banner->image" />
                    <x-admin.media-picker name="mobile_image" label="手机端图片" :value="$banner->mobile_image" />
                    <x-admin.input name="image_alt" label="图片 Alt（英文）" :value="$banner->image_alt" maxlength="255" wrapper-class="sm:col-span-2"
                                   hint="搜索引擎和读屏软件读取的图片说明；留空时用标题。" placeholder="Indoor rental LED screen on a concert stage" />
                </div>
            </x-admin.card>

            <x-admin.card title="文字与链接" description="显示在图片上。标题留空不行，副标题和按钮可以不填。">
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-admin.input name="title" label="标题（英文）" :value="$banner->title" required maxlength="255" />
                    <x-admin.zh><x-admin.input name="title_zh" label="标题（中文）" :value="$banner->title_zh" maxlength="255" /></x-admin.zh>
                    <x-admin.textarea name="subtitle" label="副标题（英文）" :value="$banner->subtitle" rows="2" maxlength="500" />
                    <x-admin.zh><x-admin.textarea name="subtitle_zh" label="副标题（中文）" :value="$banner->subtitle_zh" rows="2" maxlength="500" /></x-admin.zh>
                    <x-admin.input name="button_text" label="按钮文字（英文）" :value="$banner->button_text" maxlength="60" placeholder="Get a quote" />
                    <x-admin.zh><x-admin.input name="button_text_zh" label="按钮文字（中文）" :value="$banner->button_text_zh" maxlength="60" /></x-admin.zh>
                    <x-admin.input name="link" label="链接" :value="$banner->link" maxlength="500" class="font-mono" placeholder="/quote" wrapper-class="sm:col-span-2"
                                   hint="站内路径（以 / 开头，例如 /category/indoor-rental-led-display）或完整网址。没有按钮文字时整张图可点击。" />
                </div>
            </x-admin.card>

            <x-admin.card title="显示设置">
                <div class="grid gap-5 sm:grid-cols-3">
                    <x-admin.input name="sort_order" label="排序" type="number" min="0" :value="$banner->sort_order" hint="数字小的排在前面。" />
                    <x-admin.input name="starts_at" label="开始时间" type="datetime-local" :value="$datetime($banner->starts_at)" hint="留空表示立即显示。" />
                    <x-admin.input name="ends_at" label="结束时间" type="datetime-local" :value="$datetime($banner->ends_at)" hint="留空表示一直显示。" />
                    <x-admin.switch name="is_active" label="启用" :checked="(bool) $banner->is_active" />
                </div>
            </x-admin.card>
        </fieldset>
    </form>
</x-layouts.admin>
