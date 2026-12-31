@php
    $editing = $banner->exists;
    $readonly = $editing && ! auth('admin')->user()->can('update', $banner);
    $canDelete = $editing && auth('admin')->user()->can('delete', $banner);
    $datetime = fn ($value) => $value?->format('Y-m-d\TH:i');
    // 和轮播图列表的状态列一致
    [$statusLabel, $statusColor] = $editing ? $banner->scheduleStatus() : [null, null];
    $statusColor = ['success' => 'emerald', 'info' => 'sky', 'gray' => 'slate'][$statusColor] ?? null;
@endphp
<x-layouts.admin :title="$editing ? '编辑轮播图' : '新增轮播图'">
    <x-admin.edit-page :title="$editing ? '编辑轮播图：'.$banner->title : '新增轮播图'"
                       description="首页顶部轮流播放的大图。只要有一张正在显示，首页就用轮播图代替「店铺设置」里的默认横幅。"
                       :back="route('admin.banners.index')"
                       :action="$editing ? route('admin.banners.update', $banner) : route('admin.banners.store')"
                       :method="$editing ? 'PUT' : 'POST'" :editing="$editing" :readonly="$readonly"
                       :submit="$editing ? '保存修改' : '添加轮播图'"
                       :status="$statusLabel" :status-color="$statusColor"
                       :delete-form="$canDelete ? 'delete-banner' : null" delete-label="删除轮播图">
        <x-admin.form-section icon="photo" title="图片" en="Images" required
                              description="电脑端建议 1920×640 像素；手机端图片可选（建议 800×800），不传时手机也用电脑端图片。">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.media-picker name="image" label="电脑端图片" en="Desktop Image" :value="$banner->image" required />
                <x-admin.media-picker name="mobile_image" label="手机端图片" en="Mobile Image" :value="$banner->mobile_image" />
                <x-admin.input name="image_alt" label="图片说明" en="Alt Text" :value="$banner->image_alt" maxlength="255" wrapper-class="sm:col-span-2"
                               hint="搜索引擎和读屏软件读取的图片说明，用英文写；留空时用标题。" placeholder="Indoor rental LED screen on a concert stage" />
            </div>
        </x-admin.form-section>

        <x-admin.form-section icon="pencil" tone="indigo" title="文字与链接" en="Text & Link" langs
                              description="显示在图片上。标题必填，副标题和按钮可以不填。">
            <x-admin.lang-pane lang="en" class="space-y-5">
                <x-admin.input name="title" label="标题" en="Title" :value="$banner->title" required maxlength="255" />
                <x-admin.textarea name="subtitle" label="副标题" en="Subtitle" :value="$banner->subtitle" rows="2" maxlength="500" />
                <x-admin.input name="button_text" label="按钮文字" en="Button Text" :value="$banner->button_text" maxlength="60" placeholder="Get a quote" hint="同时填了下面的链接才显示按钮。" />
            </x-admin.lang-pane>
            <x-admin.lang-pane lang="zh" class="space-y-5">
                <x-admin.input name="title_zh" label="标题" en="Title" :value="$banner->title_zh" maxlength="255" hint="中文访客看到的标题；留空时显示英文标题。" />
                <x-admin.textarea name="subtitle_zh" label="副标题" en="Subtitle" :value="$banner->subtitle_zh" rows="2" maxlength="500" hint="留空时显示英文副标题。" />
                <x-admin.input name="button_text_zh" label="按钮文字" en="Button Text" :value="$banner->button_text_zh" maxlength="60" hint="留空时显示英文按钮文字。" />
            </x-admin.lang-pane>
            <x-admin.input name="link" label="链接" en="Link" :value="$banner->link" maxlength="500" class="font-mono" placeholder="/quote"
                           hint="站内路径（以 / 开头，例如 /category/indoor-rental-led-display）或完整网址。没有按钮文字时整张图可点击。" />
        </x-admin.form-section>

        <x-slot:publish>
            <x-admin.switch name="is_active" label="启用" en="Active" hint="启用、并且在开始和结束时间之间的轮播图才会在首页显示。" :checked="(bool) $banner->is_active" />
            <x-admin.sort-input name="sort_order" label="排序" en="Sort Order" :value="$banner->sort_order" :min="0" :max="9999" hint="数字小的排在前面。" />
            <x-admin.input name="starts_at" label="开始时间" en="Starts At" type="datetime-local" :value="$datetime($banner->starts_at)" hint="留空表示立即显示。" />
            <x-admin.input name="ends_at" label="结束时间" en="Ends At" type="datetime-local" :value="$datetime($banner->ends_at)" hint="留空表示一直显示。" />
        </x-slot:publish>

        @if ($editing)
            <x-slot:aside>
                <x-admin.side-card title="前台直达链接" variant="muted" :links="[['首页', route('home')]]" />
            </x-slot:aside>
        @endif
    </x-admin.edit-page>

    @if ($canDelete)
        <x-admin.delete-form id="delete-banner" :action="route('admin.banners.destroy', $banner)" title="删除轮播图"
                             message="删除后无法恢复，图片文件仍保留在文件管理器里。" />
    @endif
</x-layouts.admin>
