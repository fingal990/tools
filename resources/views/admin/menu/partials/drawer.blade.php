{{-- 导航菜单编辑器的侧边编辑面板。改动直接写到菜单项上，点「保存菜单」后才生效。 --}}
<div x-show="editing" x-cloak class="fixed inset-0 z-[85]" role="dialog" aria-modal="true" aria-labelledby="menu-drawer-title">
    <div class="absolute inset-0 bg-slate-950/30 backdrop-blur-[1px]" @click="closeEdit()" x-show="editing" x-transition.opacity></div>

    <aside x-ref="drawer" class="absolute inset-y-0 right-0 flex w-full max-w-md flex-col bg-white shadow-2xl"
           x-show="editing"
           x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
           x-transition:leave="transition duration-150 ease-in" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full">
        <template x-if="editing">
            <div class="flex h-full flex-col">
                <div class="flex items-start justify-between gap-4 border-b border-slate-100 px-6 py-4">
                    <div class="min-w-0">
                        <p class="text-[11px] font-bold text-slate-400" x-text="['一级菜单', '二级菜单', '三级菜单'][editing.depth]"></p>
                        <h3 id="menu-drawer-title" class="truncate text-[15px] font-extrabold text-slate-900" x-text="name(editing)"></h3>
                    </div>
                    <button type="button" class="adm-icon-btn -mr-2" data-drawer-close @click="closeEdit()" aria-label="关闭"><x-admin.icon name="x" class="h-4 w-4" /></button>
                </div>

                <div class="flex-1 space-y-6 overflow-y-auto px-6 py-5">
                    <template x-if="rowErrors(editing).length">
                        <ul class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-[12px] text-rose-700">
                            <template x-for="message in rowErrors(editing)"><li x-text="message"></li></template>
                        </ul>
                    </template>

                    {{-- 1. 链接到什么 --}}
                    <div>
                        <p class="adm-label">链接到</p>
                        <div class="grid grid-cols-2 gap-2">
                            <template x-for="(info, type) in options.types" :key="type">
                                <button type="button" class="flex items-center gap-2 rounded-xl border px-3 py-2 text-left text-[12px] font-bold transition"
                                        :class="editing.type === type ? 'border-sky-500 bg-sky-50 text-sky-700 ring-1 ring-sky-500' : 'border-slate-200 text-slate-600 hover:border-slate-300 hover:bg-slate-50'"
                                        :aria-pressed="(editing.type === type).toString()" @click="changeType(editing, type)">
                                    <span x-text="info.label"></span>
                                </button>
                            </template>
                        </div>
                    </div>

                    {{-- 2. 具体目标 --}}
                    <div>
                        <template x-if="editing.type === 'route'">
                            <div>
                                <p class="adm-label">选择内置页面</p>
                                <div class="space-y-1.5">
                                    <template x-for="(route, key) in options.routes" :key="key">
                                        <button type="button" class="flex w-full items-center justify-between gap-3 rounded-xl border px-3 py-2 text-left transition"
                                                :class="editing.route_key === key ? 'border-sky-500 bg-sky-50 ring-1 ring-sky-500' : 'border-slate-200 hover:bg-slate-50'"
                                                @click="editing.route_key = key; if (key !== 'products') editing.auto_children = false; clearErrors(editing)">
                                            <span>
                                                <span class="block text-[13px] font-bold text-slate-800" x-text="route.label"></span>
                                                <span class="block text-[11px] text-slate-400" x-text="'前台名称 ' + route.default"></span>
                                            </span>
                                            <span class="font-mono text-[11px] text-slate-400" x-text="route.url"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </template>

                        <template x-if="editing.type === 'group'">
                            <div>
                                <p class="adm-label">自动组</p>
                                <div class="space-y-1.5">
                                    <template x-for="(label, key) in options.groups" :key="key">
                                        <button type="button" x-show="key === 'header_pages' || editing.route_key === key"
                                                class="w-full rounded-xl border px-3 py-2 text-left text-[13px] font-bold transition"
                                                :class="editing.route_key === key ? 'border-sky-500 bg-sky-50 text-sky-700 ring-1 ring-sky-500' : 'border-slate-200 text-slate-700 hover:bg-slate-50'"
                                                @click="editing.route_key = key" x-text="label"></button>
                                    </template>
                                </div>
                                <p class="adm-hint">在 内容管理 → 页面管理 编辑页面时勾选「显示在顶部导航」，页面就会出现在这个位置。</p>
                            </div>
                        </template>

                        <template x-if="editing.type === 'link'">
                            <div>
                                <label class="adm-label" for="menu-drawer-url">网址</label>
                                <input id="menu-drawer-url" type="text" class="adm-input font-mono" maxlength="500" placeholder="/pages/about 或 https://example.com/catalog.pdf"
                                       x-model="editing.url" @input="clearErrors(editing)">
                                <p class="adm-hint">站内页面填以 / 开头的路径；其他网站填 https:// 开头的完整网址。</p>
                            </div>
                        </template>

                        <template x-if="['category', 'page', 'product', 'project'].includes(editing.type)">
                            <div>
                                <label class="adm-label" for="menu-drawer-search" x-text="'选择' + typeLabel(editing.type)"></label>
                                <div class="relative">
                                    <x-admin.icon name="search" class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                    <input id="menu-drawer-search" type="search" class="adm-input pl-9" placeholder="输入名称搜索" x-model="drawerQuery">
                                </div>
                                <div class="mt-2 max-h-64 overflow-y-auto rounded-xl border border-slate-200">
                                    <template x-for="option in drawerOptions(editing.type)" :key="option.value">
                                        <button type="button" class="flex w-full items-center justify-between gap-3 border-b border-slate-100 py-2 pr-3 text-left text-[13px] last:border-b-0 hover:bg-slate-50"
                                                :class="String(editing.target_id) === String(option.value) && 'bg-sky-50 font-bold text-sky-700'"
                                                :style="`padding-left: ${0.75 + (option.level || 0) * 1.1}rem`"
                                                @click="pickTarget(editing, option.value)">
                                            <span class="min-w-0 truncate"><span x-show="option.level" class="text-slate-300">└ </span><span x-text="option.label"></span></span>
                                            <span class="flex shrink-0 items-center gap-1.5">
                                                <span x-show="option.reason" class="rounded bg-amber-50 px-1 py-0.5 text-[10px] font-bold text-amber-700" x-text="option.reason"></span>
                                                <x-admin.icon name="check" class="h-4 w-4 text-sky-600" x-show="String(editing.target_id) === String(option.value)" />
                                            </span>
                                        </button>
                                    </template>
                                    <p x-show="drawerOptions(editing.type).length === 0" class="px-3 py-6 text-center text-[12px] text-slate-400">没有找到</p>
                                </div>
                                <p class="adm-hint" x-show="moreTargets(editing.type, drawerQuery) > 0" x-text="'还有 ' + moreTargets(editing.type, drawerQuery) + ' 项没显示，输入名称搜索。'"></p>
                            </div>
                        </template>
                    </div>

                    {{-- 3. 名称 --}}
                    <div x-show="editing.type !== 'group'" class="space-y-3">
                        <div>
                            <label class="adm-label" for="menu-drawer-label">菜单名称（英文）</label>
                            <input id="menu-drawer-label" type="text" class="adm-input" maxlength="100" x-model="editing.label" @input="clearErrors(editing)"
                                   :placeholder="defaultName(editing) && editing.type !== 'link' ? defaultName(editing) : 'Catalog'">
                            <p class="adm-hint" x-text="editing.type === 'link' ? '访客在前台看到的名称，必填。' : '留空时使用「' + (defaultName(editing) || '目标名称') + '」，目标改名后菜单会跟着变。'"></p>
                        </div>
                        @if ($zh)
                            <div>
                                <label class="adm-label" for="menu-drawer-label-zh">中文名称</label>
                                <input id="menu-drawer-label-zh" type="text" class="adm-input" maxlength="100" x-model="editing.label_zh" placeholder="前台切换到中文时显示，可选">
                            </div>
                        @endif
                    </div>

                    {{-- 4. 下拉样式（只有一级菜单） --}}
                    <div x-show="editing.depth === 0 && editing.type !== 'group'">
                        <p class="adm-label">下拉样式</p>
                        <div class="grid grid-cols-2 gap-3">
                            <button type="button" class="rounded-xl border p-3 text-left transition"
                                    :class="editing.dropdown === 'list' ? 'border-sky-500 bg-sky-50/60 ring-1 ring-sky-500' : 'border-slate-200 hover:bg-slate-50'"
                                    :aria-pressed="(editing.dropdown === 'list').toString()" @click="editing.dropdown = 'list'">
                                <span class="block rounded-md border border-slate-200 bg-white p-1.5" aria-hidden="true">
                                    <span class="block h-1.5 w-8 rounded bg-slate-700"></span>
                                    <span class="mt-1 block w-14 space-y-1 rounded border border-slate-200 p-1">
                                        <span class="block h-1 w-10 rounded bg-slate-300"></span>
                                        <span class="block h-1 w-8 rounded bg-sky-400"></span>
                                        <span class="block h-1 w-9 rounded bg-slate-300"></span>
                                    </span>
                                </span>
                                <span class="mt-2 block text-[13px] font-bold text-slate-800">普通下拉</span>
                                <span class="block text-[11px] text-slate-500">子菜单竖着排成一列</span>
                            </button>
                            <button type="button" class="rounded-xl border p-3 text-left transition"
                                    :class="editing.dropdown === 'mega' ? 'border-sky-500 bg-sky-50/60 ring-1 ring-sky-500' : 'border-slate-200 hover:bg-slate-50'"
                                    :aria-pressed="(editing.dropdown === 'mega').toString()" @click="editing.dropdown = 'mega'">
                                <span class="block rounded-md border border-slate-200 bg-white p-1.5" aria-hidden="true">
                                    <span class="block h-1.5 w-8 rounded bg-slate-700"></span>
                                    <span class="mt-1 grid grid-cols-[40%_1fr] overflow-hidden rounded border border-slate-200">
                                        <span class="space-y-1 bg-slate-50 p-1">
                                            <span class="block h-1 w-full rounded bg-sky-500"></span>
                                            <span class="block h-1 w-3/4 rounded bg-slate-300"></span>
                                            <span class="block h-1 w-4/5 rounded bg-slate-300"></span>
                                        </span>
                                        <span class="space-y-1 p-1">
                                            <span class="block h-1 w-4 rounded bg-sky-500"></span>
                                            <span class="grid grid-cols-2 gap-1"><span class="h-1 rounded bg-slate-200"></span><span class="h-1 rounded bg-slate-200"></span><span class="h-1 rounded bg-slate-200"></span><span class="h-1 rounded bg-slate-200"></span></span>
                                        </span>
                                    </span>
                                </span>
                                <span class="mt-2 block text-[13px] font-bold text-slate-800">分类大菜单</span>
                                <span class="block text-[11px] text-slate-500">左边分类，右边它的子分类</span>
                            </button>
                        </div>
                        <p class="adm-hint">分类大菜单适合带很多分类的菜单，例如 Products。手机上都显示成折叠菜单。</p>
                    </div>

                    {{-- 5. 自动显示分类 --}}
                    <label x-show="supportsAuto(editing)" class="flex cursor-pointer items-start justify-between gap-4 rounded-xl border border-sky-100 bg-sky-50/50 p-4">
                        <span>
                            <span class="block text-[13px] font-bold text-slate-800" x-text="autoLabel(editing)"></span>
                            <span class="mt-0.5 block text-[11px] leading-relaxed text-slate-500"
                                  x-text="editing.type === 'route'
                                      ? '下拉里自动列出全部启用的顶级分类和它们的子分类。以后新建或停用分类，菜单自动更新，不用再来这里修改。'
                                      : '这个分类的子分类自动显示成下一级菜单，新建的子分类会自动出现。'"></span>
                        </span>
                        <input type="checkbox" class="peer sr-only" x-model="editing.auto_children">
                        <span class="relative mt-0.5 inline-flex h-5 w-9 shrink-0 rounded-full transition peer-focus-visible:ring-2 peer-focus-visible:ring-sky-400"
                              :class="editing.auto_children ? 'bg-sky-600' : 'bg-slate-300'" aria-hidden="true">
                            <span class="absolute top-0.5 left-0.5 h-4 w-4 rounded-full bg-white shadow transition" :class="editing.auto_children && 'translate-x-4'"></span>
                        </span>
                    </label>

                    {{-- 6. 其他 --}}
                    <div class="space-y-3 border-t border-slate-100 pt-5">
                        <label x-show="editing.type !== 'group'" class="flex cursor-pointer items-center justify-between gap-4">
                            <span>
                                <span class="block text-[13px] font-bold text-slate-700">在新窗口打开</span>
                                <span class="block text-[11px] text-slate-400">适合 PDF、其他网站的链接</span>
                            </span>
                            <input type="checkbox" class="peer sr-only" x-model="editing.open_new_tab">
                            <span class="relative inline-flex h-5 w-9 shrink-0 rounded-full transition peer-focus-visible:ring-2 peer-focus-visible:ring-sky-400" :class="editing.open_new_tab ? 'bg-sky-600' : 'bg-slate-300'" aria-hidden="true">
                                <span class="absolute top-0.5 left-0.5 h-4 w-4 rounded-full bg-white shadow transition" :class="editing.open_new_tab && 'translate-x-4'"></span>
                            </span>
                        </label>
                        <label class="flex cursor-pointer items-center justify-between gap-4">
                            <span>
                                <span class="block text-[13px] font-bold text-slate-700">启用</span>
                                <span class="block text-[11px] text-slate-400">关闭后前台暂时不显示（连同子菜单），设置会保留</span>
                            </span>
                            <input type="checkbox" class="peer sr-only" x-model="editing.is_active">
                            <span class="relative inline-flex h-5 w-9 shrink-0 rounded-full transition peer-focus-visible:ring-2 peer-focus-visible:ring-sky-400" :class="editing.is_active ? 'bg-sky-600' : 'bg-slate-300'" aria-hidden="true">
                                <span class="absolute top-0.5 left-0.5 h-4 w-4 rounded-full bg-white shadow transition" :class="editing.is_active && 'translate-x-4'"></span>
                            </span>
                        </label>
                    </div>
                </div>

                <div class="flex items-center justify-between gap-3 border-t border-slate-100 px-6 py-4">
                    <button type="button" class="adm-btn adm-btn-ghost text-rose-600" @click="remove(editing._key)">
                        <x-admin.icon name="trash" class="h-4 w-4" /> 删除
                    </button>
                    <div class="flex items-center gap-3">
                        <span class="text-[11px] text-slate-400">点底部「保存菜单」后生效</span>
                        <button type="button" class="adm-btn adm-btn-primary" @click="closeEdit()">完成</button>
                    </div>
                </div>
            </div>
        </template>
    </aside>
</div>
