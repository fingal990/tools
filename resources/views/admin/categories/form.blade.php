@php
    $editing = $category->exists;
    $readonly = $category->exists && ! auth('admin')->user()->can('update', $category);
@endphp
<x-layouts.admin :title="$editing ? '编辑分类' : '新增分类'">
    <form method="POST" action="{{ $editing ? route('admin.categories.update', $category) : route('admin.categories.store') }}" class="w-full space-y-6">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        @if ($readonly)
            <x-admin.readonly-notice />
        @endif

        <x-admin.page-header :title="$editing ? '编辑分类：'.($category->name_zh ?: $category->name) : '新增分类'" :back="route('admin.categories.index')">
            <x-slot:actions>
                @if ($editing && $category->is_active)
                    <a href="{{ route('categories.show', $category) }}" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary"><x-admin.icon name="external" class="h-4 w-4" /> 在前台查看</a>
                @endif
                @if ($editing && auth('admin')->user()->can('create', App\Models\Category::class))
                    <a href="{{ route('admin.categories.create', ['parent' => $category->id]) }}" class="adm-btn adm-btn-secondary"><x-admin.icon name="plus" class="h-4 w-4" /> 添加子分类</a>
                @endif
                @unless ($readonly)
                    @unless ($editing)
                        <button type="submit" name="_continue" value="1" class="adm-btn adm-btn-secondary" title="保存后留在这个页面，上级分类保持不变">保存并继续添加</button>
                    @endunless
                    <button type="submit" class="adm-btn adm-btn-primary">{{ $editing ? '保存修改' : '添加分类' }}</button>
                @endunless
            </x-slot:actions>
        </x-admin.page-header>

        <fieldset @disabled($readonly) class="min-w-0 space-y-6">

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                <x-admin.card :title="\App\Support\Locales::chineseEnabled() ? '分类信息（中英双语）' : '分类信息'">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.zh><x-admin.input name="name_zh" label="中文名称" :value="$category->name_zh" maxlength="255" /></x-admin.zh>
                        <x-admin.input name="name" label="英文名称" :value="$category->name" required maxlength="255" autofocus />
                        <x-admin.zh><x-admin.textarea name="description_zh" label="中文描述" :value="$category->description_zh" rows="3" /></x-admin.zh>
                        <x-admin.textarea name="description" label="英文描述" :value="$category->description" rows="3" />
                    </div>
                </x-admin.card>

                <x-admin.card title="SEO 设置" description="留空时使用分类名称和描述。">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.zh><x-admin.input name="meta_title_zh" label="SEO 标题（中文）" :value="$category->meta_title_zh" maxlength="255" /></x-admin.zh>
                        <x-admin.input name="meta_title" label="SEO 标题（英文）" :value="$category->meta_title" maxlength="255" />
                        <x-admin.zh><x-admin.input name="meta_keywords_zh" label="关键词（中文）" :value="$category->meta_keywords_zh" maxlength="500" /></x-admin.zh>
                        <x-admin.input name="meta_keywords" label="关键词（英文）" :value="$category->meta_keywords" maxlength="500" hint="多个用英文逗号分隔。" />
                        <x-admin.zh><x-admin.textarea name="meta_description_zh" label="SEO 描述（中文）" :value="$category->meta_description_zh" rows="2" maxlength="500" /></x-admin.zh>
                        <x-admin.textarea name="meta_description" label="SEO 描述（英文）" :value="$category->meta_description" rows="2" maxlength="500" />
                    </div>
                </x-admin.card>
            </div>

            <div class="space-y-6">
                <x-admin.card title="发布设置">
                    <div class="space-y-5">
                        <x-admin.switch name="is_active" label="在前台显示" :checked="(bool) $category->is_active" />
                        <x-admin.combobox name="parent_id" label="上级分类" :options="$parentOptions" :value="$category->parent_id" placeholder="无（顶级分类）" />
                        <x-admin.select name="spec_template_id" label="参数模板" :options="$templateOptions" :value="$category->spec_template_id"
                                        :placeholder="$inheritedTemplate ? '沿用上级分类（'.$inheritedTemplate->name.'）' : '不选择'"
                                        hint="在这个分类里新建商品时自动套用，决定商品要填哪些参数。子分类没选时沿用上级分类的模板。" />
                        <x-admin.input name="sort_order" label="排序" type="number" min="0" max="65535" :value="$category->sort_order" hint="数字小的排在前面；留空时排在同级最后。也可以在分类列表里直接拖动排序。" />
                        <x-admin.input name="slug" label="URL 别名" :value="$category->slug" maxlength="255" hint="留空时根据英文名称自动生成。" class="font-mono" />
                    </div>
                </x-admin.card>
                <x-admin.card title="分类配图">
                    <x-admin.media-picker name="image" :value="$category->image" />
                </x-admin.card>
                @if ($editing)
                    <x-admin.card title="本分类商品">
                        <div class="flex items-center justify-between gap-3 text-[13px]">
                            <span class="text-slate-600">直接归属这个分类的商品 <strong class="font-mono text-slate-900">{{ $productCount }}</strong> 个</span>
                            @if ($canViewProducts)
                                <a href="{{ route('admin.products.index', ['category' => $category->id]) }}" class="font-bold text-sky-700 hover:underline">查看商品 →</a>
                            @endif
                        </div>
                    </x-admin.card>
                @endif
            </div>
        </div>
        </fieldset>
    </form>
</x-layouts.admin>
