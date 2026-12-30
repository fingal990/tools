@php
    $editing = $template->exists;
    $readonly = $editing && ! auth('admin')->user()->can('update', $template);
    $zh = \App\Support\Locales::chineseEnabled();
    $blank = ['id' => null, 'group' => '', 'label' => '', 'label_zh' => '', 'type' => 'text', 'unit' => '', 'options' => '', 'placeholder' => '', 'show_in_compare' => true, 'is_filterable' => false, 'values_count' => 0];
@endphp
<x-layouts.admin :title="$editing ? '编辑参数模板' : '新建参数模板'">
    <form method="POST" action="{{ $editing ? route('admin.spec-templates.update', $template) : route('admin.spec-templates.store') }}" class="w-full space-y-6" novalidate>
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        @if ($readonly)
            <x-admin.readonly-notice />
        @endif

        <x-admin.page-header :title="$editing ? '编辑参数模板：'.$template->name : '新建参数模板'" :back="route('admin.spec-templates.index')">
            <x-slot:actions>
                @if ($editing && auth('admin')->user()->can('delete', $template))
                    <button type="submit" form="delete-template" class="adm-btn adm-btn-secondary text-rose-600"><x-admin.icon name="trash" class="h-4 w-4" /> 删除</button>
                @endif
                @unless ($readonly)
                    <button type="submit" class="adm-btn adm-btn-primary">{{ $editing ? '保存修改' : '创建模板' }}</button>
                @endunless
            </x-slot:actions>
        </x-admin.page-header>

        @error('confirm_clear')
            <div class="rounded-2xl border border-amber-300 bg-amber-50 px-5 py-4 text-[13px] text-amber-900" role="alert">
                <p class="font-bold">{{ $message }}</p>
                <label class="mt-3 inline-flex cursor-pointer items-center gap-2 font-bold">
                    <input type="checkbox" name="confirm_clear" value="1"> 确认清除，保存修改
                </label>
            </div>
        @enderror

        <fieldset @disabled($readonly) class="min-w-0">
            <div class="grid gap-6 lg:grid-cols-3">
                <div class="min-w-0 space-y-6 lg:col-span-2">
                    <x-admin.card title="模板信息">
                        <div class="grid gap-5 sm:grid-cols-2">
                            <x-admin.input name="name" label="模板名称" :value="$template->name" required maxlength="100" placeholder="例如：透明屏" />
                            <x-admin.input name="sort_order" label="排序" type="number" min="0" max="65535" :value="$template->sort_order" hint="数字小的排在前面；留空排在最后。" />
                            <x-admin.textarea name="description" label="说明" :value="$template->description" rows="2" maxlength="500" wrapper-class="sm:col-span-2" hint="只在后台显示，帮助选择模板。" />
                        </div>
                    </x-admin.card>

                    <x-admin.card title="参数" description="商品编辑页按分组显示这些参数；英文名称显示在前台参数表里，排在 LED 核心参数后面、附加参数前面。拖动调整顺序。">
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
                    </x-admin.card>
                </div>

                <div class="min-w-0 space-y-6">
                    <x-admin.card title="商品编辑页显示">
                        <div class="space-y-5">
                            <x-admin.switch name="uses_led_specs" label="LED 核心参数" :checked="(bool) $template->uses_led_specs"
                                            hint="点间距、灯珠、封装、模组和箱体尺寸、重量、功耗、亮度、刷新率等固定字段。在线报价器、点间距筛选和 PDF 报价单要用。" />
                            <x-admin.switch name="uses_quote_components" label="报价配套" :checked="(bool) $template->uses_quote_components"
                                            hint="在线报价器按它核算接收卡、电源、线材等配件。箱体类商品才需要。" />
                            <p class="rounded-xl bg-slate-50 px-3 py-2.5 text-[11px] leading-relaxed text-slate-500">附加参数和参数备注所有模板都有。关闭开关后，使用这个模板的商品里对应的数据会被清除，保存前会先提示。</p>
                        </div>
                    </x-admin.card>

                    @if ($editing)
                        <x-admin.card title="使用情况">
                            <dl class="space-y-3 text-[13px]">
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-slate-500">使用这个模板的商品</dt>
                                    <dd class="font-mono font-bold text-slate-900">{{ $productCount }}</dd>
                                </div>
                                <div>
                                    <dt class="text-slate-500">选用这个模板的分类</dt>
                                    <dd class="mt-1.5 flex flex-wrap gap-1.5">
                                        @forelse ($categories as $category)
                                            <a href="{{ route('admin.categories.edit', $category) }}" class="rounded-md bg-slate-100 px-2 py-0.5 text-[12px] text-slate-700 hover:bg-sky-50 hover:text-sky-700">{{ $category->name_zh ?: $category->name }}</a>
                                        @empty
                                            <span class="text-[12px] text-slate-400">没有分类直接选用（子分类可能沿用上级分类的模板）。</span>
                                        @endforelse
                                    </dd>
                                </div>
                            </dl>
                        </x-admin.card>
                    @endif
                </div>
            </div>
        </fieldset>
    </form>

    @if ($editing && auth('admin')->user()->can('delete', $template))
        <form id="delete-template" method="POST" action="{{ route('admin.spec-templates.destroy', $template) }}" x-data
              x-confirm="{ title: '删除参数模板', message: @js('删除「'.$template->name.'」后，'.($productCount ? $productCount.' 个商品已填写的模板参数值会一起删除，这些商品改为不使用模板；' : '').'选用它的分类改为没有模板。'), danger: true }">
            @csrf
            @method('DELETE')
        </form>
    @endif
</x-layouts.admin>
