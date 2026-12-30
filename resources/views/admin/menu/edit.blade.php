@php
    $zh = \App\Support\Locales::chineseEnabled();
    $oldItems = old('items');
    $editorItems = is_array($oldItems) ? array_values($oldItems) : $items;
    $types = $options['types'];
    $typeTone = [
        'route' => 'bg-sky-50 text-sky-600 ring-sky-100',
        'category' => 'bg-indigo-50 text-indigo-600 ring-indigo-100',
        'page' => 'bg-emerald-50 text-emerald-600 ring-emerald-100',
        'product' => 'bg-amber-50 text-amber-600 ring-amber-100',
        'project' => 'bg-violet-50 text-violet-600 ring-violet-100',
        'link' => 'bg-slate-100 text-slate-600 ring-slate-200',
        'group' => 'bg-teal-50 text-teal-600 ring-teal-100',
    ];
@endphp

<x-layouts.admin title="导航菜单">
    <div class="w-full space-y-6"
         x-data="adminMenuEditor({ items: @js($editorItems), saved: @js($items), options: @js($options), errors: @js($errors->getMessages()), readonly: @js($readonly), zh: @js($zh) })"
         @keydown.escape.window="closeEdit(); closeAdd(); menuKey = null">

        <x-admin.page-header title="导航菜单" description="前台顶部的主导航，最多三级。拖动左侧把手调整顺序，拖到另一项的中间变成它的子菜单；改完点底部「保存菜单」才会生效。">
            <x-slot:actions>
                <a href="{{ route('home') }}" target="_blank" rel="noopener" class="adm-btn adm-btn-ghost">
                    <x-admin.icon name="external" class="h-4 w-4" /> 查看前台
                </a>
                @unless ($readonly)
                    <form method="POST" action="{{ route('admin.menu.reset') }}"
                          x-confirm="{ title: '恢复默认菜单', message: '当前菜单会被替换成默认菜单：Products（分类大菜单）、Projects、Get a Quote、Blog 和顶部导航页面。', confirmText: '恢复默认', danger: true }"
                          @submit="if ($el.dataset.confirmed === '1') submitting = true">
                        @csrf
                        <button type="submit" class="adm-btn adm-btn-ghost">
                            <x-admin.icon name="undo" class="h-4 w-4" /> 恢复默认
                        </button>
                    </form>
                    <button type="button" class="adm-btn adm-btn-primary" @click="openAdd()">
                        <x-admin.icon name="plus" class="h-4 w-4" /> 添加菜单
                    </button>
                @endunless
            </x-slot:actions>
        </x-admin.page-header>

        @if ($readonly)
            <x-admin.readonly-notice />
        @endif

        {{-- 服务器校验错误：点击定位到出错的菜单项 --}}
        <div x-show="errorList.length" x-cloak role="alert" class="rounded-2xl border border-rose-200 bg-rose-50 px-5 py-4 text-[13px] text-rose-700">
            <p class="font-bold">菜单没有保存，请修改下面的问题：</p>
            <ul class="mt-2 space-y-1">
                <template x-for="(error, i) in errorList" :key="i">
                    <li>
                        <template x-if="error.key">
                            <button type="button" class="text-left underline decoration-rose-300 underline-offset-2 hover:decoration-rose-600" @click="openEdit(error.key)">
                                「<span x-text="error.name"></span>」<span x-text="error.message"></span>
                            </button>
                        </template>
                        <template x-if="! error.key"><span x-text="error.message"></span></template>
                    </li>
                </template>
            </ul>
        </div>

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_26rem]">
            {{-- ───────────── 菜单结构 ───────────── --}}
            <form id="menu-form" method="POST" action="{{ route('admin.menu.update') }}" @submit="submitting = true" class="min-w-0">
                @csrf
                @method('PUT')

                {{-- 提交的字段：按显示顺序 --}}
                <template x-for="(item, index) in items" :key="'f' + item._key">
                    <div hidden>
                        <template x-for="key in fields" :key="key">
                            <input type="hidden" :name="field(index, key)" :value="submitValue(item, key)">
                        </template>
                    </div>
                </template>

                <section class="adm-card overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                        <div>
                            <h2 class="text-sm font-extrabold text-slate-900">菜单结构</h2>
                            <p class="mt-0.5 text-xs text-slate-500">
                                共 <span x-text="items.length"></span> 项。缩进的是子菜单：一级显示在顶部导航栏，二级、三级显示在下拉里。
                            </p>
                        </div>
                        @unless ($readonly)
                            <div class="flex items-center gap-2 text-[11px] text-slate-400">
                                <x-admin.icon name="drag" class="h-4 w-4" /> 拖动排序
                            </div>
                        @endunless
                    </div>

                    <p x-show="items.length === 0" x-cloak class="px-6 py-14 text-center text-[13px] text-slate-500">
                        菜单是空的，前台不显示主导航。
                        @unless ($readonly)
                            <button type="button" class="font-bold text-sky-600 hover:underline" @click="openAdd()">添加第一个菜单</button>
                        @endunless
                    </p>

                    <div x-ref="list" role="tree" aria-label="导航菜单">
                        <template x-for="(item, index) in items" :key="item._key">
                            <div x-show="! isHidden(index)" :data-menu-key="item._key" role="treeitem" :aria-level="item.depth + 1">
                                <div class="relative flex items-center gap-2.5 border-b border-slate-100 py-3 pr-3 transition-colors"
                                     :style="`padding-left: ${1 + item.depth * 2.25}rem`"
                                     :class="{
                                         'bg-sky-50 ring-2 ring-inset ring-sky-400': drag.over === item._key && drag.pos === 'inside',
                                         'opacity-40': drag.from === index,
                                         'bg-sky-50': flashKeys.includes(item._key),
                                         'bg-rose-50/70': rowErrors(item).length > 0,
                                         'bg-slate-50/60': item.depth > 0 && ! flashKeys.includes(item._key) && ! rowErrors(item).length,
                                     }"
                                     @dragover="dragOver(index, $event)" @drop.prevent="drop()">

                                    {{-- 树的连接线 --}}
                                    <template x-for="level in item.depth" :key="level">
                                        <span class="pointer-events-none absolute inset-y-0 w-px bg-slate-200" :style="`left: ${(level - 1) * 2.25 + 1.95}rem`" aria-hidden="true"></span>
                                    </template>
                                    <span x-show="item.depth > 0" class="pointer-events-none absolute top-1/2 h-px w-3 bg-slate-200" :style="{ left: `${(item.depth - 1) * 2.25 + 1.95}rem` }" aria-hidden="true"></span>

                                    {{-- 拖动时的插入线 --}}
                                    <template x-if="dropLine(item)">
                                        <div class="pointer-events-none absolute right-3 z-10 h-0.5 rounded-full bg-sky-500 shadow-[0_0_0_3px_rgba(14,165,233,0.15)]"
                                             :class="dropLine(item).top ? '-top-px' : '-bottom-px'" :style="{ left: dropLine(item).indent }"></div>
                                    </template>

                                    @unless ($readonly)
                                        <span draggable="true" class="cursor-grab rounded-md p-1 text-slate-300 transition hover:bg-slate-100 hover:text-slate-600 active:cursor-grabbing"
                                              title="按住拖动：上下调整顺序，拖到另一项中间变成它的子菜单"
                                              @dragstart="dragStart(index, $event)" @dragend="dragEnd()">
                                            <x-admin.icon name="drag" class="h-4 w-4" stroke="2" />
                                        </span>
                                    @endunless

                                    <button type="button" class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                                            x-show="hasChildren(index)" @click="item._collapsed = ! item._collapsed"
                                            :aria-expanded="(! item._collapsed).toString()" :title="item._collapsed ? '展开子菜单' : '收起子菜单'">
                                        <x-admin.icon name="right" class="h-3.5 w-3.5 transition" stroke="2.2" ::class="! item._collapsed && 'rotate-90'" />
                                    </button>
                                    <span x-show="! hasChildren(index)" class="w-6 shrink-0" aria-hidden="true"></span>

                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl ring-1" :class="@js($typeTone)[item.type] || ''">
                                        @foreach ($types as $type => $info)
                                            <template x-if="item.type === '{{ $type }}'"><x-admin.icon :name="$info['icon']" class="h-4 w-4" /></template>
                                        @endforeach
                                    </span>

                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                            <button type="button" class="truncate text-left text-[14px] font-bold text-slate-800 hover:text-sky-700"
                                                    :class="reason(item) && 'text-slate-400 line-through decoration-slate-300'"
                                                    @click="openEdit(item._key)" x-text="name(item)"></button>
                                            <span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-500" x-text="typeLabel(item.type)"></span>
                                            <span x-show="isMega(item)" class="rounded-md bg-indigo-50 px-1.5 py-0.5 text-[10px] font-bold text-indigo-600 ring-1 ring-indigo-100">分类大菜单</span>
                                            <span x-show="item.auto_children && supportsAuto(item)" class="inline-flex items-center gap-1 rounded-md bg-sky-50 px-1.5 py-0.5 text-[10px] font-bold text-sky-600 ring-1 ring-sky-100">
                                                <x-admin.icon name="sparkles" class="h-3 w-3" /> <span x-text="autoLabel(item)"></span>
                                            </span>
                                            <span x-show="item.open_new_tab" class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-500">新窗口</span>
                                            <span x-show="reason(item)" class="rounded-md bg-amber-50 px-1.5 py-0.5 text-[10px] font-bold text-amber-700 ring-1 ring-amber-100" x-text="'前台不显示：' + reason(item)"></span>
                                            <span x-show="item._collapsed" class="text-[11px] text-slate-400" x-text="childCount(index) + ' 个子菜单已收起'"></span>
                                        </div>
                                        <p class="mt-0.5 truncate font-mono text-[11px] text-slate-400" x-show="url(item)" x-text="url(item)"></p>
                                        <p class="mt-0.5 flex min-w-0 items-center gap-1 text-[11px] text-sky-700" x-show="autoSummary(item)">
                                            <x-admin.icon name="sparkles" class="h-3 w-3 shrink-0" /><span class="truncate" x-text="autoSummary(item)"></span>
                                        </p>
                                    </div>

                                    @unless ($readonly)
                                        <div class="flex shrink-0 items-center gap-0.5">
                                            <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" @click="openEdit(item._key)">
                                                <x-admin.icon name="pencil" class="h-3.5 w-3.5" /> 编辑
                                            </button>
                                            <button type="button" class="adm-icon-btn" x-show="canNest(item)" @click="openAdd(String(item._key))" title="添加子菜单" aria-label="添加子菜单">
                                                <x-admin.icon name="plus" class="h-4 w-4" />
                                            </button>
                                            <div class="relative">
                                                <button type="button" class="adm-icon-btn" @click="menuKey = menuKey === item._key ? null : item._key" :aria-expanded="(menuKey === item._key).toString()" title="更多操作" aria-label="更多操作">
                                                    <x-admin.icon name="dots" class="h-4 w-4" />
                                                </button>
                                                <div x-show="menuKey === item._key" x-cloak @click.outside="menuKey = null" x-transition.origin.top.right
                                                     class="absolute top-full right-0 z-40 mt-1 w-64 rounded-xl border border-slate-200 bg-white py-1.5 text-[13px] shadow-xl">
                                                    <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40" :disabled="previousSibling(index) === -1" @click="moveUp(item._key); menuKey = null">
                                                        <x-admin.icon name="up" class="h-4 w-4 text-slate-400" /> 上移
                                                    </button>
                                                    <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40" :disabled="nextSibling(index) === -1" @click="moveDown(item._key); menuKey = null">
                                                        <x-admin.icon name="down" class="h-4 w-4 text-slate-400" /> 下移
                                                    </button>
                                                    <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40" :disabled="! canIndent(item._key)" @click="indent(item._key); menuKey = null">
                                                        <x-admin.icon name="right" class="h-4 w-4 text-slate-400" /> 变成上一项的子菜单
                                                    </button>
                                                    <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40" :disabled="item.depth === 0" @click="outdent(item._key); menuKey = null">
                                                        <x-admin.icon name="left" class="h-4 w-4 text-slate-400" /> 提升一级
                                                    </button>
                                                    <div class="my-1.5 border-t border-slate-100"></div>
                                                    <p class="px-3 pt-1 pb-1 text-[11px] font-bold text-slate-400">移到…</p>
                                                    <div class="max-h-52 overflow-y-auto">
                                                        <button type="button" x-show="item.depth > 0" class="flex w-full items-center gap-2 px-3 py-1.5 text-left hover:bg-slate-50" @click="moveInto(item._key, null)">
                                                            <x-admin.icon name="menu" class="h-3.5 w-3.5 text-slate-400" /> 一级菜单（放到最后）
                                                        </button>
                                                        <template x-for="choice in (menuKey === item._key ? moveTargets(item._key) : [])" :key="choice.key">
                                                            <button type="button" class="flex w-full items-center gap-2 py-1.5 pr-3 text-left hover:bg-slate-50" :style="`padding-left: ${0.75 + choice.depth * 1}rem`" @click="moveInto(item._key, choice.key)">
                                                                <span class="truncate">放到「<span x-text="choice.name"></span>」下面</span>
                                                            </button>
                                                        </template>
                                                    </div>
                                                    <div class="my-1.5 border-t border-slate-100"></div>
                                                    <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left text-rose-600 hover:bg-rose-50" @click="menuKey = null; remove(item._key)">
                                                        <x-admin.icon name="trash" class="h-4 w-4" /> 删除
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    @endunless
                                </div>

                                <template x-if="rowErrors(item).length">
                                    <ul class="border-b border-rose-100 bg-rose-50/70 py-1.5 pr-4 text-[12px] text-rose-600" :style="`padding-left: ${4.75 + item.depth * 2.25}rem`">
                                        <template x-for="message in rowErrors(item)"><li x-text="message"></li></template>
                                    </ul>
                                </template>
                            </div>
                        </template>
                    </div>

                    @unless ($readonly)
                        {{-- 拖到这里：放到一级菜单最后 --}}
                        <div class="p-3" @dragover="dragOverEnd($event)" @drop.prevent="drop()">
                            <button type="button" @click="openAdd()"
                                    class="flex w-full items-center justify-center gap-2 rounded-xl border-2 border-dashed px-4 py-3 text-[13px] font-bold transition"
                                    :class="drag.over === '__end' ? 'border-sky-400 bg-sky-50 text-sky-700' : 'border-slate-200 text-slate-500 hover:border-sky-300 hover:bg-sky-50/50 hover:text-sky-700'">
                                <template x-if="drag.from === null"><span class="inline-flex items-center gap-2"><x-admin.icon name="plus" class="h-4 w-4" /> 添加菜单</span></template>
                                <template x-if="drag.from !== null"><span>拖到这里：放到一级菜单的最后</span></template>
                            </button>
                        </div>
                    @endunless
                </section>
            </form>

            {{-- ───────────── 实时预览 ───────────── --}}
            <aside class="min-w-0 space-y-4 xl:sticky xl:top-4">
                <section class="adm-card overflow-hidden">
                    <div class="border-b border-slate-100 px-5 py-4">
                        <h2 class="text-sm font-extrabold text-slate-900">前台效果预览</h2>
                        <p class="mt-0.5 text-xs text-slate-500">还没保存的修改也会显示在这里。把鼠标移到带 ▾ 的菜单上，看下拉效果。</p>
                    </div>

                    <div class="bg-slate-100 p-3">
                        <div class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-slate-200">
                            <div class="flex items-center gap-2 bg-slate-950 px-3 py-2">
                                <span class="flex h-5 w-5 items-center justify-center rounded-md bg-gradient-to-tr from-sky-500 to-indigo-600 text-[9px] font-black text-white">L</span>
                                <span class="h-1.5 w-16 rounded bg-white/20"></span>
                                <span class="ml-auto h-4 w-10 rounded-md bg-sky-500/80"></span>
                            </div>
                            <nav class="flex flex-wrap gap-x-3.5 gap-y-1 border-t border-white/10 bg-slate-900 px-3 py-2 text-[11px] font-semibold text-slate-300" aria-label="预览">
                                <template x-for="(node, i) in preview.nodes" :key="node.key + '-' + i">
                                    <button type="button" class="inline-flex items-center gap-0.5 transition hover:text-sky-400"
                                            :class="previewOpen && previewOpen.key === node.key && 'text-sky-400'"
                                            @mouseenter="showPreview(node)" @focus="showPreview(node)" @click="showPreview(node)">
                                        <span x-text="node.label"></span>
                                        <span x-show="node.children.length" class="text-[9px] opacity-60">▾</span>
                                    </button>
                                </template>
                                <span x-show="preview.nodes.length === 0" class="text-slate-500">（前台不显示主导航）</span>
                            </nav>

                            <div class="min-h-44 bg-slate-50/60 p-3">
                                <template x-if="previewOpen && previewOpen.children.length && previewOpen.mega">
                                    <div class="grid grid-cols-[42%_minmax(0,1fr)] overflow-hidden rounded-lg border border-slate-200 bg-white shadow-md">
                                        <ul class="border-r border-slate-200 bg-slate-50 py-1.5">
                                            <template x-for="(child, i) in previewOpen.children" :key="child.key + '-' + i">
                                                <li>
                                                    <button type="button" class="relative flex w-full items-center justify-between gap-1 px-3 py-1.5 text-left text-[11px] font-semibold transition"
                                                            :class="previewSub === i ? 'bg-sky-600 text-white before:absolute before:inset-y-0 before:left-0 before:w-0.5 before:bg-sky-300' : 'text-slate-600 hover:text-sky-700'"
                                                            @mouseenter="previewSub = i" @click="previewSub = i">
                                                        <span class="truncate" x-text="child.label"></span><span class="opacity-50">›</span>
                                                    </button>
                                                </li>
                                            </template>
                                        </ul>
                                        <div class="min-w-0 p-3" x-data="{ get sub() { return previewOpen.children[previewSub] || previewOpen.children[0]; } }">
                                            <span class="block h-0.5 w-7 rounded-full bg-sky-600"></span>
                                            <p class="mt-1.5 truncate text-[13px] font-extrabold text-slate-900" x-text="sub.label"></p>
                                            <ul class="mt-1.5 grid grid-cols-2 gap-x-3">
                                                <template x-for="(grand, j) in sub.children" :key="grand.key + '-' + j">
                                                    <li class="truncate border-b border-slate-100 py-1 text-[10px] text-slate-600" x-text="grand.label"></li>
                                                </template>
                                            </ul>
                                            <p class="mt-2 text-[10px] font-bold text-sky-600">View all →</p>
                                        </div>
                                    </div>
                                </template>
                                <template x-if="previewOpen && previewOpen.children.length && ! previewOpen.mega">
                                    <ul class="w-52 rounded-lg border border-slate-200 bg-white py-1.5 text-[11px] text-slate-700 shadow-md">
                                        <template x-for="(child, i) in previewOpen.children" :key="child.key + '-' + i">
                                            <li>
                                                <p class="flex items-center justify-between px-3 py-1 font-medium">
                                                    <span class="truncate" x-text="child.label"></span>
                                                    <span x-show="child.children.length" class="opacity-40">›</span>
                                                </p>
                                                <template x-for="(grand, j) in child.children" :key="grand.key + '-' + j">
                                                    <p class="truncate py-0.5 pr-3 pl-6 text-[10px] text-slate-400" x-text="'└ ' + grand.label"></p>
                                                </template>
                                            </li>
                                        </template>
                                    </ul>
                                </template>
                                <p x-show="! previewOpen || ! previewOpen.children.length" class="py-10 text-center text-[11px] text-slate-400"
                                   x-text="previewOpen ? '「' + previewOpen.label + '」没有下拉菜单，点击直接打开页面。' : '把鼠标移到上面的菜单，看它的下拉效果。'"></p>
                            </div>
                        </div>
                    </div>

                    <div class="px-5 py-3 text-[11px] text-slate-500" x-show="previewOpen && previewOpen.children.length">
                        <span x-show="previewOpen && previewOpen.mega">分类大菜单：左边是二级菜单，鼠标移上去右边显示它的子菜单。</span>
                        <span x-show="previewOpen && ! previewOpen.mega">普通下拉：二级菜单竖着排列，三级菜单在二级菜单旁边弹出。</span>
                    </div>

                    <div x-show="preview.hidden.length" x-cloak class="border-t border-slate-100 px-5 py-4">
                        <p class="text-xs font-bold text-slate-600">前台不显示的菜单项</p>
                        <ul class="mt-2 space-y-1">
                            <template x-for="entry in preview.hidden" :key="entry.key">
                                <li class="flex items-center justify-between gap-3 text-[12px]">
                                    <button type="button" class="truncate text-left text-slate-500 line-through decoration-slate-300 hover:text-sky-700" @click="openEdit(entry.key)" x-text="entry.name"></button>
                                    <span class="shrink-0 rounded-md bg-amber-50 px-1.5 py-0.5 text-[10px] font-bold text-amber-700" x-text="entry.reason"></span>
                                </li>
                            </template>
                        </ul>
                    </div>
                </section>

                <section class="adm-card px-5 py-4">
                    <h2 class="text-xs font-extrabold text-slate-700">小提示</h2>
                    <ul class="mt-2 list-disc space-y-1.5 pl-4 text-xs leading-relaxed text-slate-500">
                        <li>名称留空时使用目标的名称（分类名、页面标题等），改了分类名菜单会跟着变。</li>
                        <li>指向的分类、页面、商品或案例被删除、停用或下架后，菜单项在前台自动隐藏。</li>
                        <li>Products 打开「自动显示全部商品分类」后，新建的分类会自动出现在大菜单里，不用再来这里添加。</li>
                        <li>顶部的搜索框和币种切换在 店铺设置 → 导航菜单 里开关。</li>
                    </ul>
                </section>
            </aside>
        </div>

        {{-- ───────────── 底部保存栏 ───────────── --}}
        @unless ($readonly)
            <div class="sticky -bottom-4 z-20 -mx-4 -mb-4 border-t border-slate-200 bg-white/90 px-4 py-3 backdrop-blur sm:-bottom-8 sm:-mx-8 sm:-mb-8 sm:px-8">
                <div class="flex flex-wrap items-center justify-end gap-3">
                    <p x-show="dirty" x-cloak class="mr-auto flex items-center gap-2 text-[13px] font-bold text-amber-700">
                        <span class="h-2 w-2 animate-pulse rounded-full bg-amber-500"></span> 有未保存的修改
                    </p>
                    <p x-show="! dirty" class="mr-auto text-xs text-slate-400">改动点「保存菜单」后才会在前台生效。</p>
                    <button type="button" x-show="dirty" x-cloak class="adm-btn adm-btn-ghost" @click="revert()">
                        <x-admin.icon name="undo" class="h-4 w-4" /> 撤销修改
                    </button>
                    <button type="submit" form="menu-form" class="adm-btn adm-btn-primary">保存菜单</button>
                </div>
            </div>
        @endunless

        @unless ($readonly)
            @include('admin.menu.partials.drawer', ['zh' => $zh])
            @include('admin.menu.partials.add-dialog', ['types' => $types, 'typeTone' => $typeTone])
        @endunless
    </div>
</x-layouts.admin>
