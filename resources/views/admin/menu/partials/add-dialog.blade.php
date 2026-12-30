{{-- 「添加菜单」分步弹窗：第 1 步选链接到什么，第 2 步从列表里选（可以一次选多个）并选择放在哪里。 --}}
<div x-show="add.open" x-cloak class="adm-overlay fixed inset-0 z-[90] flex items-start justify-center overflow-y-auto bg-slate-950/50 px-4 pt-[7vh] pb-10 backdrop-blur-sm"
     role="dialog" aria-modal="true" aria-labelledby="menu-add-title">
    <div x-ref="addDialog" x-show="add.open" x-transition @click.outside="closeAdd()" class="w-full max-w-2xl rounded-2xl border border-slate-200 bg-white shadow-2xl">
        <div class="flex items-start justify-between gap-4 border-b border-slate-100 px-6 py-4">
            <div>
                <p class="text-[11px] font-bold text-sky-600" x-text="'第 ' + add.step + ' 步 / 共 2 步'"></p>
                <h3 id="menu-add-title" class="text-[15px] font-extrabold text-slate-900"
                    x-text="add.step === 1 ? '添加菜单：要链接到什么？' : (add.type === 'link' ? '填写网址和名称' : add.type === 'group' ? '添加顶部导航页面' : '选择' + typeLabel(add.type))"></h3>
            </div>
            <button type="button" class="adm-icon-btn -mt-1 -mr-2" @click="closeAdd()" aria-label="关闭"><x-admin.icon name="x" class="h-4 w-4" /></button>
        </div>

        {{-- 第 1 步：类型 --}}
        <div x-show="add.step === 1" class="grid gap-3 px-6 py-5 sm:grid-cols-2">
            @foreach ($types as $type => $info)
                <button type="button" data-type="{{ $type }}" @click="chooseType('{{ $type }}')"
                        class="group flex items-start gap-3 rounded-2xl border border-slate-200 p-4 text-left transition hover:border-sky-400 hover:bg-sky-50/50 hover:shadow-sm focus-visible:border-sky-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-200">
                    <span @class(['flex h-10 w-10 shrink-0 items-center justify-center rounded-xl ring-1', $typeTone[$type] ?? ''])>
                        <x-admin.icon :name="$info['icon']" class="h-5 w-5" />
                    </span>
                    <span class="min-w-0">
                        <span class="block text-[14px] font-bold text-slate-800 group-hover:text-sky-700">{{ $info['label'] }}</span>
                        <span class="mt-0.5 block text-[12px] leading-relaxed text-slate-500">{{ $info['hint'] }}</span>
                    </span>
                </button>
            @endforeach
        </div>

        {{-- 第 2 步 --}}
        <div x-show="add.step === 2" class="space-y-5 px-6 py-5">
            {{-- 内置页面：单选 --}}
            <template x-if="add.type === 'route'">
                <div class="grid gap-2 sm:grid-cols-2">
                    <template x-for="(route, key) in options.routes" :key="key">
                        <button type="button" class="flex items-center justify-between gap-3 rounded-xl border px-3 py-2.5 text-left transition"
                                :class="add.routeKey === key ? 'border-sky-500 bg-sky-50 ring-1 ring-sky-500' : 'border-slate-200 hover:bg-slate-50'"
                                @click="add.routeKey = key; add.error = ''">
                            <span class="min-w-0">
                                <span class="block text-[13px] font-bold text-slate-800" x-text="route.label"></span>
                                <span class="block font-mono text-[11px] text-slate-400" x-text="route.url"></span>
                            </span>
                            <span x-show="routeAdded(key)" class="shrink-0 rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-500">已添加</span>
                        </button>
                    </template>
                </div>
            </template>

            {{-- 分类、页面、商品、案例：搜索 + 多选 --}}
            <template x-if="['category', 'page', 'product', 'project'].includes(add.type)">
                <div>
                    <div class="relative">
                        <x-admin.icon name="search" class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                        <input type="search" class="adm-input pl-9" :placeholder="'搜索' + typeLabel(add.type) + '名称'" x-model="add.query" aria-label="搜索">
                    </div>
                    <div class="mt-2 max-h-72 overflow-y-auto rounded-xl border border-slate-200">
                        <template x-for="option in addTargets" :key="option.value">
                            <label class="flex cursor-pointer items-center gap-3 border-b border-slate-100 py-2.5 pr-3 text-[13px] last:border-b-0 hover:bg-slate-50"
                                   :class="add.selected.includes(String(option.value)) && 'bg-sky-50'"
                                   :style="`padding-left: ${0.75 + (option.level || 0) * 1.25}rem`">
                                <input type="checkbox" :checked="add.selected.includes(String(option.value))" @change="toggleSelect(option.value)">
                                <span class="min-w-0 flex-1 truncate">
                                    <span x-show="option.level" class="text-slate-300">└ </span><span class="font-semibold text-slate-800" x-text="option.label"></span>
                                </span>
                                <span x-show="option.reason" class="shrink-0 rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-bold text-amber-700" x-text="option.reason"></span>
                                <span x-show="isAdded(add.type, option.value)" class="shrink-0 rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-500">已添加</span>
                            </label>
                        </template>
                        <p x-show="addTargets.length === 0" class="px-3 py-8 text-center text-[12px] text-slate-400"
                           x-text="targetList(add.type).length ? '没有找到，换个关键词试试。' : '还没有' + typeLabel(add.type) + '，请先去创建。'"></p>
                    </div>
                    <p class="mt-1.5 flex justify-between text-[11px] text-slate-400">
                        <span x-text="'已选 ' + add.selected.length + ' 项'"></span>
                        <span x-show="moreTargets(add.type, add.query) > 0" x-text="'还有 ' + moreTargets(add.type, add.query) + ' 项没显示，输入名称搜索'"></span>
                    </p>
                    <p x-show="add.type === 'category'" class="adm-hint">分类默认打开「自动显示子分类」。Products 已经能自动显示全部分类，一般不用再单独添加分类。</p>
                </div>
            </template>

            {{-- 自定义网址 --}}
            <template x-if="add.type === 'link'">
                <div class="space-y-4">
                    <div>
                        <label class="adm-label" for="menu-add-url">网址 <span class="text-rose-500">*</span></label>
                        <input id="menu-add-url" type="text" class="adm-input font-mono" maxlength="500" placeholder="/pages/about 或 https://example.com/catalog.pdf" x-model="add.url" @input="add.error = ''">
                        <p class="adm-hint">站内页面填以 / 开头的路径；其他网站填 https:// 开头的完整网址。</p>
                    </div>
                    <div>
                        <label class="adm-label" for="menu-add-label">菜单名称（英文） <span class="text-rose-500">*</span></label>
                        <input id="menu-add-label" type="text" class="adm-input" maxlength="100" placeholder="Catalog PDF" x-model="add.label" @input="add.error = ''">
                    </div>
                    <label class="flex items-center gap-2 text-[13px] text-slate-700">
                        <input type="checkbox" x-model="add.newTab"> 在新窗口打开
                    </label>
                </div>
            </template>

            {{-- 顶部导航页面 --}}
            <template x-if="add.type === 'group'">
                <div class="rounded-xl border border-teal-100 bg-teal-50/60 p-4 text-[13px] text-slate-600">
                    <p>添加后，页面管理里勾选了「显示在顶部导航」的页面会自动出现在这个位置，每个页面一个菜单。</p>
                    <p class="mt-2 text-[12px]" x-show="(options.headerPages || []).length" x-text="'现在会显示：' + (options.headerPages || []).join('、')"></p>
                    <p class="mt-2 text-[12px] text-amber-700" x-show="! (options.headerPages || []).length">现在还没有勾选的页面，前台暂时不显示。</p>
                    <p class="mt-2 text-[12px] text-amber-700" x-show="groupAdded('header_pages')">菜单里已经有这个自动组了，再加一个会重复显示。</p>
                </div>
            </template>

            {{-- 放在哪里 --}}
            <div>
                <label class="adm-label" for="menu-add-parent">放在哪里</label>
                <select id="menu-add-parent" class="adm-input" x-model="add.parentKey">
                    <option value="">一级菜单（显示在顶部导航栏，放到最后）</option>
                    <template x-for="choice in parentChoices" :key="choice.key">
                        <option :value="choice.key" :selected="choice.key === add.parentKey" x-text="'　'.repeat(choice.depth) + '放到「' + choice.name + '」下面'"></option>
                    </template>
                </select>
            </div>

            <p x-show="add.error" role="alert" class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-[13px] text-rose-700" x-text="add.error"></p>
        </div>

        <div x-show="add.step === 2" class="flex items-center justify-between gap-2 border-t border-slate-100 px-6 py-4">
            <button type="button" class="adm-btn adm-btn-ghost" @click="add.step = 1; add.error = ''">
                <x-admin.icon name="arrow-left" class="h-4 w-4" /> 上一步
            </button>
            <div class="flex gap-2">
                <button type="button" class="adm-btn adm-btn-secondary" @click="closeAdd()">取消</button>
                <button type="button" class="adm-btn adm-btn-primary" @click="confirmAdd()" x-text="addCount > 1 ? '添加 ' + addCount + ' 项' : '添加'"></button>
            </div>
        </div>
    </div>
</div>
