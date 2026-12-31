@php
    $editing = $template->exists;
    $readonly = $editing && ! auth('admin')->user()->can('update', $template);
    $canDelete = $editing && auth('admin')->user()->can('delete', $template);
    $zh = \App\Support\Locales::chineseEnabled();
    $blank = ['id' => null, 'group' => '', 'label' => '', 'label_zh' => '', 'type' => 'text', 'unit' => '', 'options' => '', 'placeholder' => '', 'show_in_compare' => true, 'is_filterable' => false, 'values_count' => 0];
@endphp
<x-layouts.admin :title="$editing ? '编辑参数模板' : '新建参数模板'">
    <x-admin.edit-page :title="$editing ? '编辑参数模板：'.$template->name : '新建参数模板'"
                       description="规定一类商品在编辑页要填哪些参数。例如「LED 箱体」要填点间距、亮度等 LED 核心参数，「模组及配件」不用填。"
                       :back="route('admin.spec-templates.index')"
                       :action="$editing ? route('admin.spec-templates.update', $template) : route('admin.spec-templates.store')"
                       :method="$editing ? 'PUT' : 'POST'" :editing="$editing" :readonly="$readonly"
                       :submit="$editing ? '保存修改' : '创建模板'"
                       :delete-form="$canDelete ? 'delete-template' : null" delete-label="删除模板" novalidate>
        @error('confirm_clear')
            <div class="rounded-2xl border border-amber-300 bg-amber-50 px-5 py-4 text-[13px] text-amber-900" role="alert">
                <p class="font-bold">{{ $message }}</p>
                <label class="mt-3 inline-flex cursor-pointer items-center gap-2 font-bold">
                    <input type="checkbox" name="confirm_clear" value="1"> 确认清除，保存修改
                </label>
            </div>
        @enderror

        <x-admin.form-section icon="layers" title="名称和说明" en="Name & Description" required
                              description="分类选用这个模板后，在这个分类里新建商品会自动套用：商品编辑页只显示模板打开的区块和下面列出的参数，这些参数也显示在前台商品页的参数表里。子分类没选模板时沿用上级分类的模板。">
            <x-admin.input name="name" label="模板名称" en="Template Name" :value="$template->name" required maxlength="100" placeholder="例如：透明屏" />
            <x-admin.textarea name="description" label="说明" en="Description" :value="$template->description" rows="2" maxlength="500" hint="只在后台显示，帮助选择模板。" />
        </x-admin.form-section>

        <x-admin.form-section icon="grid" tone="indigo" title="商品编辑页显示的区块" en="Product Form Sections">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.switch name="uses_led_specs" label="LED 核心参数" en="LED Specs" :checked="(bool) $template->uses_led_specs"
                                hint="点间距、灯珠、封装、模组和箱体尺寸、重量、功耗、亮度、刷新率等固定字段。在线报价器、点间距筛选和 PDF 报价单要用。" />
                <x-admin.switch name="uses_quote_components" label="报价配套" en="Quote Components" :checked="(bool) $template->uses_quote_components"
                                hint="在线报价器按它核算接收卡、电源、线材等配件。箱体类商品才需要。" />
            </div>
            <p class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-[12px] leading-relaxed text-slate-500">附加参数和参数备注所有模板都有。关闭开关后，使用这个模板的商品里对应的数据会被清除，保存前会先提示。</p>
        </x-admin.form-section>

        <x-admin.form-section icon="list" tone="emerald" title="模板参数" en="Template Fields"
                              description="商品编辑页按分组显示这些参数；英文名称显示在前台参数表里，排在 LED 核心参数后面、附加参数前面。拖动调整顺序。">
            <datalist id="spec-field-groups">
                @foreach (array_unique([...$groups, '结构', '电气', '控制', '显示', '环境', '基本']) as $group)
                    <option value="{{ $group }}"></option>
                @endforeach
            </datalist>
            <x-admin.repeater name="fields" :rows="$fieldRows" :blank="$blank" add-label="添加参数" :max="App\Http\Requests\Admin\SpecTemplateRequest::MAX_FIELDS"
                              title="(row.group ? row.group + ' · ' : '') + (row.label_zh || row.label || '新参数')" empty="还没有参数。只用附加参数的商品可以不加。">
                <div class="grid gap-4 md:grid-cols-6">
                    <div class="md:col-span-2">
                        <label class="adm-label">分组</label>
                        <input type="text" class="adm-input" list="spec-field-groups" :name="field(index, 'group')" x-model="row.group" maxlength="60" placeholder="例如：电气">
                    </div>
                    <div class="md:col-span-2">
                        <label class="adm-label">参数名称（英文） <span class="text-rose-500">*</span></label>
                        <input type="text" class="adm-input" :name="field(index, 'label')" x-model="row.label" maxlength="100" placeholder="Control system">
                        <p class="adm-error" x-show="error(index, 'label')" x-text="error(index, 'label')"></p>
                    </div>
                    <div class="md:col-span-2">
                        <label class="adm-label">参数名称（中文）</label>
                        <input type="text" class="adm-input" :name="field(index, 'label_zh')" x-model="row.label_zh" maxlength="100" placeholder="控制系统">
                        <p class="adm-hint">{{ $zh ? '中文前台显示，也用在后台表单里。' : '只在后台表单里显示。' }}</p>
                    </div>
                    <div class="md:col-span-2">
                        <label class="adm-label">类型</label>
                        <select class="adm-input" :name="field(index, 'type')" x-model="row.type">
                            @foreach (App\Models\SpecTemplateField::TYPES as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <p class="adm-error" x-show="error(index, 'type')" x-text="error(index, 'type')"></p>
                    </div>
                    <div class="md:col-span-1" x-show="row.type === 'number'">
                        <label class="adm-label">单位</label>
                        <input type="text" class="adm-input" :name="field(index, 'unit')" x-model="row.unit" maxlength="20" placeholder="hours">
                    </div>
                    <div :class="row.type === 'number' ? 'md:col-span-3' : 'md:col-span-4'">
                        <label class="adm-label">填写提示</label>
                        <input type="text" class="adm-input" :name="field(index, 'placeholder')" x-model="row.placeholder" maxlength="150" placeholder="输入框里的灰色示例，例如 110-220V, 50/60Hz">
                    </div>
                    <div class="md:col-span-6" x-show="row.type === 'select'">
                        <label class="adm-label">选项（每行一个） <span class="text-rose-500">*</span></label>
                        <textarea class="adm-input font-mono text-[12px]" rows="4" :name="field(index, 'options')" x-model="row.options" placeholder="Novastar&#10;Colorlight&#10;Huidu"></textarea>
                        <p class="adm-hint">前台显示选项原文（英文）。删掉选项后，商品里选了这个选项的值会被清除。</p>
                        <p class="adm-error" x-show="error(index, 'options')" x-text="error(index, 'options')"></p>
                    </div>
                    <div class="flex flex-wrap items-center gap-x-6 gap-y-2 text-[13px] md:col-span-6">
                        <input type="hidden" :name="field(index, 'show_in_compare')" :value="row.show_in_compare ? 1 : 0">
                        <input type="hidden" :name="field(index, 'is_filterable')" :value="row.is_filterable && row.type === 'select' ? 1 : 0">
                        <label class="inline-flex cursor-pointer items-center gap-2 font-semibold text-slate-700">
                            <input type="checkbox" x-model="row.show_in_compare"> 在对比页显示
                        </label>
                        <label class="inline-flex cursor-pointer items-center gap-2 font-semibold text-slate-700" x-show="row.type === 'select'">
                            <input type="checkbox" x-model="row.is_filterable"> 在分类页筛选
                        </label>
                        <span class="ml-auto text-[11px] text-slate-400" x-show="row.values_count > 0" x-text="row.values_count + ' 个商品已填写'"></span>
                    </div>
                </div>
            </x-admin.repeater>
        </x-admin.form-section>

        <x-slot:publish>
            <x-admin.sort-input name="sort_order" label="排序" en="Sort Order" :value="$template->sort_order" :min="0" :max="65535"
                                :hint="'数字小的排在前面。'.($editing ? '留空时保持原来的位置。' : '留空排在最后。')" />
        </x-slot:publish>

        @if ($editing)
            <x-slot:aside>
                <x-admin.side-card title="使用情况" :badge="$productCount.' 个商品'">
                    <p>使用这个模板的商品 <strong class="font-mono text-slate-900">{{ $productCount }}</strong> 个。</p>
                    <div>
                        <p class="text-[11px] font-bold text-slate-400">选用这个模板的分类</p>
                        <div class="mt-1.5 flex flex-wrap gap-1.5">
                            @forelse ($categories as $category)
                                <a href="{{ route('admin.categories.edit', $category) }}" class="rounded-md bg-slate-100 px-2 py-0.5 text-[12px] text-slate-700 hover:bg-sky-50 hover:text-sky-700">{{ $category->name_zh ?: $category->name }}</a>
                            @empty
                                <span class="text-[12px] text-slate-400">没有分类直接选用（子分类可能沿用上级分类的模板）。</span>
                            @endforelse
                        </div>
                    </div>
                </x-admin.side-card>
            </x-slot:aside>
        @endif
    </x-admin.edit-page>

    @if ($canDelete)
        <x-admin.delete-form id="delete-template" :action="route('admin.spec-templates.destroy', $template)" title="删除参数模板"
                             :message="'删除「'.$template->name.'」后，'.($productCount ? $productCount.' 个商品已填写的模板参数值会一起删除，这些商品改为不使用模板；' : '').'选用它的分类改为没有模板。'" />
    @endif
</x-layouts.admin>
