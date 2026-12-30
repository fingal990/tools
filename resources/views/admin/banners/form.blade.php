@php
    $editing = $banner->exists;
    $readonly = $editing && ! auth('admin')->user()->can('update', $banner);
    $canDelete = $editing && auth('admin')->user()->can('delete', $banner);
    $datetime = fn ($value) => $value?->format('Y-m-d\TH:i');
@endphp
<x-layouts.admin :title="$editing ? '编辑轮播图' : '新增轮播图'">
    <form method="POST" action="{{ $editing ? route('admin.banners.update', $banner) : route('admin.banners.store') }}" class="w-full space-y-6">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        @if ($readonly)
            <x-admin.readonly-notice />
        @endif

        <x-admin.page-header :title="$editing ? '编辑轮播图：'.$banner->title : '新增轮播图'" :back="route('admin.banners.index')"
                             description="首页顶部轮流播放的大图。只要有一张正在显示，首页就用轮播图代替「店铺设置」里的默认横幅。" />

        <fieldset @disabled($readonly) class="min-w-0">
            <x-admin.settings-panel title="轮播图内容">
                <x-admin.settings-group number="1" title="图片" description="电脑端建议 1920×640 像素；手机端图片可选（建议 800×800），不传时手机也用电脑端图片。">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.media-picker name="image" label="电脑端图片 *" :value="$banner->image" />
                        <x-admin.media-picker name="mobile_image" label="手机端图片" :value="$banner->mobile_image" />
                        <x-admin.input name="image_alt" label="图片说明（Alt，英文）" :value="$banner->image_alt" maxlength="255" wrapper-class="sm:col-span-2"
                                       hint="搜索引擎和读屏软件读取的图片说明；留空时用标题。" placeholder="Indoor rental LED screen on a concert stage" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="文字与链接" description="显示在图片上。标题必填，副标题和按钮可以不填。">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.input name="title" label="标题（英文）" :value="$banner->title" required maxlength="255" />
                        <x-admin.zh><x-admin.input name="title_zh" label="标题（中文）" :value="$banner->title_zh" maxlength="255" /></x-admin.zh>
                        <x-admin.textarea name="subtitle" label="副标题（英文）" :value="$banner->subtitle" rows="2" maxlength="500" />
                        <x-admin.zh><x-admin.textarea name="subtitle_zh" label="副标题（中文）" :value="$banner->subtitle_zh" rows="2" maxlength="500" /></x-admin.zh>
                        <x-admin.input name="button_text" label="按钮文字（英文）" :value="$banner->button_text" maxlength="60" placeholder="Get a quote" hint="同时填了下面的链接才显示按钮。" />
                        <x-admin.zh><x-admin.input name="button_text_zh" label="按钮文字（中文）" :value="$banner->button_text_zh" maxlength="60" /></x-admin.zh>
                        <x-admin.input name="link" label="链接" :value="$banner->link" maxlength="500" class="font-mono" placeholder="/quote" wrapper-class="sm:col-span-2"
                                       hint="站内路径（以 / 开头，例如 /category/indoor-rental-led-display）或完整网址。没有按钮文字时整张图可点击。" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="3" title="显示时间和顺序" description="启用、并且在开始和结束时间之间的轮播图才会在首页显示。">
                    <div class="grid gap-5 sm:grid-cols-3">
                        <x-admin.input name="sort_order" label="排序" type="number" min="0" :value="$banner->sort_order" hint="数字小的排在前面。" />
                        <x-admin.input name="starts_at" label="开始时间" type="datetime-local" :value="$datetime($banner->starts_at)" hint="留空表示立即显示。" />
                        <x-admin.input name="ends_at" label="结束时间" type="datetime-local" :value="$datetime($banner->ends_at)" hint="留空表示一直显示。" />
                        <x-admin.switch name="is_active" label="启用" :checked="(bool) $banner->is_active" />
                    </div>
                </x-admin.settings-group>
            </x-admin.settings-panel>
        </fieldset>

        <x-admin.form-actions :submit="$editing ? '保存修改' : '添加轮播图'" :cancel="route('admin.banners.index')" :readonly="$readonly"
                              :delete-form="$canDelete ? 'delete-banner' : null" />
    </form>

    @if ($canDelete)
        <x-admin.delete-form id="delete-banner" :action="route('admin.banners.destroy', $banner)" title="删除轮播图"
                             message="删除后无法恢复，图片文件仍保留在文件管理器里。" />
    @endif
</x-layouts.admin>
