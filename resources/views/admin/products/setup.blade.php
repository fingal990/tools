@use('App\Support\Admin\ProductSetup')
@php
    $exists = $product->exists;
    $zh = \App\Support\Locales::chineseEnabled();
    [$stepLabel, $stepHint] = ProductSetup::STEPS[$step];
    $position = array_search($step, $steps, true) + 1;
    $previous = ProductSetup::previous($step, $template);
    $isLast = $step === ProductSetup::LAST;
    $action = $exists ? route('admin.products.setup.update', [$product, $step]) : route('admin.products.setup.store');
    $selectedCategories = array_map('strval', (array) old('categories', $product->categories->pluck('id')->all()));
    $chosenTemplate = old('spec_template_id', $product->spec_template_id ?? $defaultTemplateId);
@endphp
<x-layouts.admin title="新建商品">
    <div class="w-full space-y-6">
        <x-admin.page-header :title="$exists ? '新建商品：'.($product->name_zh ?: $product->name) : '新建商品'" :back="route('admin.products.index')"
                             description="分步填写，每一步点「下一步」都会保存，中途关掉页面也不会丢。随时可以去完整编辑页修改全部内容。">
            <x-slot:actions>
                @if ($exists)
                    <button type="submit" form="setup-form" name="_go" value="edit" class="adm-btn adm-btn-secondary"><x-admin.icon name="pencil" class="h-4 w-4" /> 保存，去完整编辑页</button>
                @endif
            </x-slot:actions>
        </x-admin.page-header>

        {{-- 步骤条：到过的步骤可以点（先保存当前这一步） --}}
        <ol class="adm-card flex flex-wrap items-center gap-2 px-4 py-3" aria-label="新建商品的步骤">
            @foreach ($steps as $index => $number)
                @php
                    [$label] = ProductSetup::STEPS[$number];
                    $current = $number === $step;
                    $reachable = $exists && ProductSetup::reachable($product, $number) && ! $current;
                    $done = $exists && ($product->setup_step === null || $number < $product->setup_step) && ! $current;
                @endphp
                <li class="flex items-center gap-2">
                    @if ($index > 0)
                        <span class="h-px w-5 bg-slate-200" aria-hidden="true"></span>
                    @endif
                    @if ($reachable)
                        <button type="submit" form="setup-form" name="_go" value="{{ $number }}" class="flex items-center gap-2 rounded-xl px-3 py-1.5 text-[13px] font-bold text-slate-600 transition hover:bg-slate-50 hover:text-slate-900">
                    @else
                        <span @class(['flex items-center gap-2 rounded-xl px-3 py-1.5 text-[13px] font-bold', 'bg-slate-900 text-white' => $current, 'text-slate-400' => ! $current]) @if ($current) aria-current="step" @endif>
                    @endif
                        <span @class([
                            'flex h-5 w-5 items-center justify-center rounded-full text-[10px] font-black',
                            'bg-sky-500 text-white' => $current,
                            'bg-emerald-500 text-white' => $done,
                            'bg-slate-200 text-slate-500' => ! $current && ! $done,
                        ])>{{ $done ? '✓' : $index + 1 }}</span>
                        {{ $label }}
                    @if ($reachable)
                        </button>
                    @else
                        </span>
                    @endif
                </li>
            @endforeach
        </ol>

        @if ($errors->any())
            <div class="rounded-2xl border border-rose-200 bg-rose-50 px-5 py-3 text-[13px] text-rose-700" role="alert">
                <strong>有 {{ $errors->count() }} 处需要修改：</strong>{{ $errors->first() }}
            </div>
        @endif

        <form id="setup-form" method="POST" action="{{ $action }}" novalidate class="space-y-6"
              @if ($step === ProductSetup::FIRST)
                  x-data="adminProductSetupStart({ categories: @js($categoryChoices), selected: @js($selectedCategories), templateId: @js((string) $chosenTemplate), templates: @js($templates), current: @js($exists ? (string) $product->spec_template_id : '') })"
                  @submit="submit($event)"
              @endif>
            @csrf
            @if ($exists)
                @method('PUT')
            @endif

            <div>
                <p class="text-[11px] font-bold tracking-wider text-sky-600 uppercase">第 {{ $position }} 步，共 {{ count($steps) }} 步</p>
                <h3 class="mt-1 text-lg font-extrabold text-slate-900">{{ $stepLabel }}</h3>
                <p class="mt-0.5 text-xs text-slate-500">{{ $stepHint }}</p>
            </div>

            @switch ($step)
                @case (1)
                    <div class="grid gap-6 xl:grid-cols-2">
                        <x-admin.card title="选择分类" description="商品显示在哪些分类里，可以多选。分类选了参数模板时，自动带出下面的商品类型。">
                            <template x-for="id in selected" :key="id"><input type="hidden" name="categories[]" :value="id"></template>
                            @if ($categoryChoices === [])
                                <p class="text-[13px] text-slate-500">还没有分类。可以先不选，之后在 <a href="{{ route('admin.categories.index') }}" class="font-bold text-sky-700 hover:underline">分类管理</a> 里添加。</p>
                            @else
                                <div class="relative mb-3">
                                    <x-admin.icon name="search" class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                    <input type="search" x-model="query" class="adm-input py-2 pl-9" placeholder="搜索分类…" aria-label="搜索分类">
                                </div>
                                <ul class="max-h-80 divide-y divide-slate-100 overflow-y-auto rounded-xl border border-slate-200" role="list">
                                    <template x-for="category in categories" :key="category.id">
                                        <li x-show="visible(category)">
                                            <label class="flex cursor-pointer items-center gap-2.5 py-2 pr-3 text-[13px] hover:bg-slate-50" :style="{ paddingLeft: (0.75 + category.depth * 1.25) + 'rem' }">
                                                <input type="checkbox" :checked="isSelected(category.id)" @change="toggle(category)">
                                                <span class="min-w-0 flex-1 truncate" :class="category.active ? 'font-semibold text-slate-700' : 'text-slate-400'" x-text="category.label"></span>
                                                <span x-show="! category.active" class="shrink-0 rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-500">已隐藏</span>
                                                <span x-show="category.template_id" class="shrink-0 rounded-md bg-indigo-50 px-1.5 py-0.5 text-[10px] font-bold text-indigo-600" x-text="templateName(category.template_id)"></span>
                                            </label>
                                        </li>
                                    </template>
                                </ul>
                                <p class="mt-2 text-[11px] text-slate-400">已选 <span x-text="selected.length"></span> 个分类</p>
                            @endif
                            @error('categories')<p class="adm-error">{{ $message }}</p>@enderror
                        </x-admin.card>

                        <x-admin.card title="商品类型（参数模板）" description="决定后面要填哪些参数、要不要填 LED 核心参数和报价配套。之后也可以在编辑页更换。">
                            <div class="space-y-2">
                                <template x-for="option in templates" :key="option.id">
                                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border px-4 py-3 transition"
                                           :class="templateId === String(option.id) ? 'border-sky-400 bg-sky-50/60 ring-2 ring-sky-100' : 'border-slate-200 hover:border-slate-300'">
                                        <input type="radio" name="spec_template_id" :value="option.id" :checked="templateId === String(option.id)" @change="chooseTemplate(option.id)" class="mt-1">
                                        <span class="min-w-0 flex-1">
                                            <span class="block text-[13px] font-bold text-slate-800" x-text="option.name"></span>
                                            <span class="mt-0.5 block text-[11px] text-slate-500" x-show="option.description" x-text="option.description"></span>
                                            <span class="mt-1 block text-[11px] text-slate-400"
                                                  x-text="option.fields + ' 个参数 · LED 核心参数' + (option.uses_led_specs ? '显示' : '不显示') + ' · 报价配套' + (option.uses_quote_components ? '显示' : '不显示')"></span>
                                            <template x-if="templateId === String(option.id) && option.clears.length && templateId !== current">
                                                <span class="mt-2 block rounded-lg bg-amber-50 px-3 py-2 text-[12px] text-amber-800">会清除这个商品的：<span x-text="option.clears.join('、')"></span>。</span>
                                            </template>
                                        </span>
                                    </label>
                                </template>
                            </div>
                            <p x-show="autoNote" x-cloak class="mt-3 rounded-xl bg-sky-50 px-3 py-2 text-[12px] text-sky-800" x-text="autoNote"></p>
                            @error('spec_template_id')<p class="adm-error">{{ $message }}</p>@enderror
                        </x-admin.card>
                    </div>

                    <x-admin.card title="名称和编号">
                        <div class="grid gap-5 sm:grid-cols-2">
                            <x-admin.input name="name" label="英文名称" :value="$product->name" required maxlength="255" placeholder="500mm x 500mm indoor P3.91 rental LED display cabinet" hint="前台显示的名称。" />
                            <x-admin.zh><x-admin.input name="name_zh" label="中文名称" :value="$product->name_zh" maxlength="255" placeholder="例如：P3.91 室内租赁箱体" /></x-admin.zh>
                            <x-admin.input name="sku" label="SKU 编号" :value="$product->sku" required maxlength="64" class="font-mono" pattern="[A-Za-z0-9._/\-]+" placeholder="ISR-P3.91-500x500"
                                           hint="商品的唯一编号，必填。只能用英文字母、数字和 - _ . /，不能有空格。" />
                            <x-admin.input name="slug" label="URL 别名" :value="$product->slug" maxlength="255" class="font-mono" hint="留空时根据英文名称自动生成。" />
                            <x-admin.combobox name="brand_id" label="品牌" :options="$brands" :value="$product->brand_id" placeholder="无品牌" />
                        </div>
                    </x-admin.card>
                    @break

                @case (2)
                    @include('admin.products.sections.media')
                    @include('admin.products.sections.description')
                    @break

                @case (3)
                    @include('admin.products.sections.specs')
                    @break

                @case (4)
                    @include('admin.products.sections.pricing')
                    @include('admin.products.sections.inventory')
                    <details class="group" @if ($product->variants->isNotEmpty() || $errors->has('variants.*')) open @endif>
                        <summary class="adm-card flex cursor-pointer list-none items-center justify-between px-6 py-4 group-open:hidden">
                            <span>
                                <span class="block text-sm font-extrabold text-slate-900">规格（可选）</span>
                                <span class="mt-0.5 block text-xs text-slate-500">商品有不同尺寸、功率或颜色时添加，每个规格有自己的库存和价格。</span>
                            </span>
                            <span class="adm-btn adm-btn-secondary adm-btn-sm"><x-admin.icon name="plus" class="h-3.5 w-3.5" /> 添加规格</span>
                        </summary>
                        @include('admin.products.sections.variants')
                    </details>
                    @break

                @case (5)
                    @include('admin.products.sections.quote')
                    @break

                @case (6)
                    <div class="grid gap-6 xl:grid-cols-3">
                        <div class="min-w-0 xl:col-span-2">
                            @include('admin.products.sections.seo')
                        </div>
                        <x-admin.card title="上架前检查">
                            <ul class="space-y-2 text-[13px]">
                                @foreach ($checklist as $check)
                                    <li class="flex items-center justify-between gap-3">
                                        <span class="flex items-center gap-2">
                                            <span @class(['flex h-4 w-4 items-center justify-center rounded-full text-[9px] font-black', 'bg-emerald-500 text-white' => $check['done'], 'bg-slate-200 text-slate-400' => ! $check['done']])>{{ $check['done'] ? '✓' : '' }}</span>
                                            <span @class(['text-slate-500' => $check['done'], 'font-semibold text-slate-800' => ! $check['done']])>{{ $check['label'] }}</span>
                                        </span>
                                        @unless ($check['done'])
                                            <button type="submit" form="setup-form" name="_go" value="{{ $check['step'] }}" class="text-[12px] font-bold text-sky-700 hover:underline">去填写</button>
                                        @endunless
                                    </li>
                                @endforeach
                            </ul>
                            <div class="mt-5 border-t border-slate-100 pt-5">
                                <x-admin.switch name="is_featured" label="首页精选推荐" :checked="(bool) $product->is_featured" />
                            </div>
                            @error('is_active')<p class="adm-error mt-3">{{ $message }}</p>@enderror
                            <p class="mt-4 text-[11px] leading-relaxed text-slate-400">选「上架」后商品立即在前台显示；选「暂不上架」可以以后在编辑页打开「在店铺前台显示」。</p>
                        </x-admin.card>
                    </div>
                    @break
            @endswitch
        </form>

        {{-- 底部操作栏 --}}
        <div class="sticky -bottom-4 z-20 -mx-4 -mb-4 border-t border-slate-200 bg-white/90 px-4 py-3 backdrop-blur sm:-bottom-8 sm:-mx-8 sm:-mb-8 sm:px-8">
            <div class="flex flex-wrap items-center justify-end gap-3">
                <p class="mr-auto text-xs text-slate-400">{{ $exists ? '点任何按钮都会先保存这一步。' : '点「下一步」创建商品（未上架），之后每一步都会保存。' }}</p>
                @if ($exists && $previous)
                    <button type="submit" form="setup-form" name="_go" value="prev" class="adm-btn adm-btn-ghost"><x-admin.icon name="arrow-left" class="h-4 w-4" /> 上一步</button>
                @endif
                @if ($isLast)
                    <button type="submit" form="setup-form" name="publish" value="0" class="adm-btn adm-btn-secondary">暂不上架，保存</button>
                    <button type="submit" form="setup-form" name="publish" value="1" class="adm-btn adm-btn-primary"><x-admin.icon name="check" class="h-4 w-4" /> 上架</button>
                @else
                    <button type="submit" form="setup-form" class="adm-btn adm-btn-primary">下一步 <x-admin.icon name="arrow-right" class="h-4 w-4" /></button>
                @endif
            </div>
        </div>
    </div>
</x-layouts.admin>
