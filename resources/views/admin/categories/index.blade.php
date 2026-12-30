@php
    // 前台 Products 大菜单只展开两级分类（MainMenu：Products → 顶级分类 → 子分类）
    $menuDepth = App\Models\MenuItem::MAX_DEPTH - 1;
@endphp
<x-layouts.admin title="分类管理">
    <div class="w-full space-y-6"
         x-data="adminCategoryTree({ items: @js($items), readonly: @js(! $canUpdate), canDelete: @js($canDelete), menuDepth: @js($menuDepth) })"
         @keydown.escape.window="menuKey = null">
        <x-admin.page-header title="分类管理"
                             description="分类组成店铺的商品导航，可以有多级子分类。拖动左侧把手调整顺序，拖到另一个分类的中间变成它的子分类；改完点底部「保存排序」才会生效。">
            <x-slot:actions>
                @if ($canCreate)
                    <a href="{{ route('admin.categories.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 新增分类</a>
                @endif
            </x-slot:actions>
        </x-admin.page-header>

        @error('items')
            <div class="rounded-2xl border border-rose-200 bg-rose-50 px-5 py-3 text-[13px] text-rose-700" role="alert">{{ $message }}</div>
        @enderror

        @if ($canUpdate)
            <form id="category-tree-form" method="POST" action="{{ route('admin.categories.tree') }}" @submit="submitting = true">
                @csrf
                @method('PUT')
                <template x-for="(item, index) in items" :key="'f' + item._key">
                    <div hidden>
                        <input type="hidden" :name="field(index, 'id')" :value="item.id">
                        <input type="hidden" :name="field(index, 'depth')" :value="item.depth">
                    </div>
                </template>
            </form>
        @endif

        @if ($canDelete)
            {{-- 单个删除：category-tree.js 的 remove() 自己弹确认框（写明子分类和商品数），再填入删除地址提交 --}}
            <x-admin.delete-form id="category-delete-form" action="" title="删除分类" message="删除后无法恢复。子分类会变成顶级分类，商品不会被删除。" />
        @endif

        <section class="adm-card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div class="flex min-w-0 items-center gap-3">
                    @if ($canDelete)
                        <input type="checkbox" @change="toggleAll()" :checked="allSelected" aria-label="全选" x-show="items.length">
                    @endif
                    <div>
                        <h2 class="text-sm font-extrabold text-slate-900">分类结构</h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            共 <span x-text="items.length">{{ count($items) }}</span> 个分类<span x-show="searching" x-cloak>，找到 <span x-text="matchCount"></span> 个</span>。缩进的是子分类。
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="relative">
                        <x-admin.icon name="search" class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                        <input type="search" x-model="query" placeholder="搜索分类名称或网址名称…" aria-label="搜索分类" class="adm-input w-64 py-2 pl-9">
                    </div>
                    <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" x-show="anyCollapsible && ! searching" @click="setCollapsed(true)">全部收起</button>
                    <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" x-show="anyCollapsible && ! searching" @click="setCollapsed(false)">全部展开</button>
                </div>
            </div>

            @if ($canDelete)
                <x-admin.bulk-bar :delete="route('admin.categories.bulk-destroy')" label="个分类" confirm="子分类会变成顶级分类，商品不会被删除。" />
            @endif

            <p x-show="searching && matchCount === 0" x-cloak class="px-6 py-10 text-center text-[13px] text-slate-500">没有找到匹配的分类。</p>
            <p x-show="searching && matchCount > 0" x-cloak class="border-b border-slate-100 bg-amber-50/60 px-5 py-2 text-[12px] text-amber-800">搜索时不能拖动排序，清空搜索框后再调整。</p>

            @if ($items === [])
                <div class="px-5 py-16 text-center">
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
                        <x-admin.icon name="folder" class="h-6 w-6" />
                    </div>
                    <p class="mt-3 text-sm font-bold text-slate-600">还没有分类</p>
                    <p class="mt-1 text-xs text-slate-400">顾客在前台按分类浏览商品。先建好分类，新建商品时就能选。</p>
                    @if ($canCreate)
                        <a href="{{ route('admin.categories.create') }}" class="adm-btn adm-btn-primary mt-4"><x-admin.icon name="plus" class="h-4 w-4" /> 添加第一个分类</a>
                    @endif
                </div>
            @endif

            <div role="tree" aria-label="商品分类">
                <template x-for="(item, index) in items" :key="item._key">
                    <div x-show="! isHidden(index)" role="treeitem" :aria-level="item.depth + 1">
                        <div class="relative flex items-center gap-2.5 border-b border-slate-100 py-2.5 pr-3 transition-colors"
                             :style="{ paddingLeft: (1 + item.depth * 2.25) + 'rem' }"
                             :class="{
                                 'bg-sky-50 ring-2 ring-inset ring-sky-400': drag.over === item._key && drag.pos === 'inside',
                                 'opacity-40': drag.from === index,
                                 'bg-sky-50': flashKeys.includes(item._key) || isMatch(item),
                                 'bg-slate-50/60': item.depth > 0 && ! flashKeys.includes(item._key) && ! isMatch(item),
                             }"
                             @dragover="dragOver(index, $event)" @drop.prevent="drop()">

                            {{-- 树的连接线 --}}
                            <template x-for="level in item.depth" :key="level">
                                <span class="pointer-events-none absolute inset-y-0 w-px bg-slate-200" :style="{ left: ((level - 1) * 2.25 + 1.95) + 'rem' }" aria-hidden="true"></span>
                            </template>

                            {{-- 拖动时的插入线 --}}
                            <template x-if="dropLine(item)">
                                <div class="pointer-events-none absolute right-3 z-10 h-0.5 rounded-full bg-sky-500 shadow-[0_0_0_3px_rgba(14,165,233,0.15)]"
                                     :class="dropLine(item).top ? '-top-px' : '-bottom-px'" :style="{ left: dropLine(item).indent }"></div>
                            </template>

                            @if ($canUpdate)
                                <span draggable="true" class="rounded-md p-1 transition"
                                      :class="searching ? 'cursor-not-allowed text-slate-200' : 'cursor-grab text-slate-300 hover:bg-slate-100 hover:text-slate-600 active:cursor-grabbing'"
                                      :title="searching ? '搜索时不能拖动' : '按住拖动：上下调整顺序，拖到另一个分类中间变成它的子分类'"
                                      @dragstart="dragStart(index, $event)" @dragend="dragEnd()">
                                    <x-admin.icon name="drag" class="h-4 w-4" stroke="2" />
                                </span>
                            @endif

                            @if ($canDelete)
                                <input type="checkbox" x-model.number="selected" :value="item.id" :aria-label="'选择 ' + item.name">
                            @endif

                            <button type="button" class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                                    x-show="hasChildren(index) && ! searching" @click="item._collapsed = ! item._collapsed"
                                    :aria-expanded="(! item._collapsed).toString()" :title="item._collapsed ? '展开子分类' : '收起子分类'">
                                <x-admin.icon name="right" class="h-3.5 w-3.5 transition" stroke="2.2" ::class="! item._collapsed && 'rotate-90'" />
                            </button>
                            <span x-show="! hasChildren(index) || searching" class="w-6 shrink-0" aria-hidden="true"></span>

                            <span class="adm-checker flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-lg ring-1 ring-slate-200">
                                <template x-if="item.image"><img :src="item.image" alt="" class="h-full w-full object-cover" loading="lazy"></template>
                                <template x-if="! item.image"><x-admin.icon name="folder" class="h-4 w-4 text-slate-300" /></template>
                            </span>

                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <a :href="item.edit_url" class="truncate text-[14px] font-bold hover:text-sky-700"
                                       :class="item.active && ! hiddenByParent(index) ? 'text-slate-800' : 'text-slate-400'" x-text="item.name"></a>
                                    <span x-show="templateOf(index)" class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[10px] font-bold ring-1"
                                          :class="templateOf(index)?.inherited ? 'bg-white text-slate-400 ring-slate-200' : 'bg-indigo-50 text-indigo-600 ring-indigo-100'"
                                          :title="templateOf(index)?.inherited ? '没有单独选择，沿用上级分类的参数模板' : '参数模板'">
                                        <x-admin.icon name="adjustments" class="h-3 w-3" /> <span x-text="templateOf(index) ? templateOf(index).name + (templateOf(index).inherited ? '（沿用）' : '') : ''"></span>
                                    </span>
                                    <span x-show="! item.active" class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-500">已隐藏</span>
                                    <span x-show="hiddenByParent(index)" class="rounded-md bg-amber-50 px-1.5 py-0.5 text-[10px] font-bold text-amber-700 ring-1 ring-amber-100">上级已隐藏，前台不显示</span>
                                    <span x-show="notInMenu(item)" class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-500"
                                          title="前台顶部 Products 大菜单只显示两级分类；这个分类的页面、面包屑和上级分类页面不受影响">不在 Products 下拉菜单里显示</span>
                                    <span x-show="item._collapsed && ! searching" class="text-[11px] text-slate-400" x-text="descendantCount(index) + ' 个子分类已收起'"></span>
                                </div>
                                <p class="mt-0.5 truncate text-[11px] text-slate-400">
                                    <span x-show="item.sub" x-text="item.sub + ' · '"></span><span class="font-mono" x-text="'/' + item.slug"></span>
                                </p>
                            </div>

                            <a :href="item.products_url || null" class="w-20 shrink-0 text-right text-[12px] text-slate-500" :class="item.products_url && 'hover:text-sky-700'"
                               :title="'直接归属这个分类的商品 ' + item.products + ' 个'">
                                <span class="font-mono font-bold text-slate-700" x-text="item.products"></span> 个商品
                            </a>

                            <button type="button" role="switch" :aria-checked="item.active.toString()" :aria-label="'在前台显示 ' + item.name"
                                    @click="toggleActive(item)" :disabled="readonly"
                                    :title="readonly ? '在前台显示（没有编辑权限）' : '在前台显示'"
                                    class="relative inline-flex h-5 w-9 shrink-0 rounded-full transition focus-visible:ring-2 focus-visible:ring-sky-400 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                                    :class="[item.active ? 'bg-emerald-500' : 'bg-slate-300', item._busy && 'opacity-60']">
                                <span class="absolute top-0.5 left-0.5 h-4 w-4 rounded-full bg-white shadow transition" :class="item.active && 'translate-x-4'"></span>
                            </button>

                            <div class="flex shrink-0 items-center gap-0.5">
                                <a :href="item.edit_url" class="adm-icon-btn" title="{{ $canUpdate ? '编辑' : '查看' }}" aria-label="{{ $canUpdate ? '编辑' : '查看' }}">
                                    <x-admin.icon :name="$canUpdate ? 'pencil' : 'eye'" class="h-4 w-4" />
                                </a>
                                @if ($canCreate)
                                    <a :href="item.child_url" class="adm-icon-btn" title="添加子分类" aria-label="添加子分类"><x-admin.icon name="plus" class="h-4 w-4" /></a>
                                @endif
                                @if ($canUpdate || $canDelete)
                                    <div class="relative">
                                        <button type="button" class="adm-icon-btn" @click="menuKey = menuKey === item._key ? null : item._key" :aria-expanded="(menuKey === item._key).toString()" title="更多操作" aria-label="更多操作">
                                            <x-admin.icon name="dots" class="h-4 w-4" />
                                        </button>
                                        <div x-show="menuKey === item._key" x-cloak @click.outside="menuKey = null" x-transition.origin.top.right
                                             class="absolute top-full right-0 z-40 mt-1 w-64 rounded-xl border border-slate-200 bg-white py-1.5 text-[13px] shadow-xl">
                                            <template x-if="item.front_url">
                                                <a :href="item.front_url" target="_blank" rel="noopener" class="flex w-full items-center gap-2 px-3 py-2 text-left hover:bg-slate-50">
                                                    <x-admin.icon name="external" class="h-4 w-4 text-slate-400" /> 在前台查看
                                                </a>
                                            </template>
                                            @if ($canUpdate)
                                                <div x-show="! searching">
                                                    <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40" :disabled="previousSibling(index) === -1" @click="moveUp(item._key)">
                                                        <x-admin.icon name="up" class="h-4 w-4 text-slate-400" /> 上移
                                                    </button>
                                                    <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40" :disabled="nextSibling(index) === -1" @click="moveDown(item._key)">
                                                        <x-admin.icon name="down" class="h-4 w-4 text-slate-400" /> 下移
                                                    </button>
                                                    <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40" :disabled="! canIndent(item._key)" @click="indent(item._key)">
                                                        <x-admin.icon name="right" class="h-4 w-4 text-slate-400" /> 变成上一个分类的子分类
                                                    </button>
                                                    <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40" :disabled="item.depth === 0" @click="outdent(item._key)">
                                                        <x-admin.icon name="left" class="h-4 w-4 text-slate-400" /> 提升一级
                                                    </button>
                                                    <div class="my-1.5 border-t border-slate-100"></div>
                                                    <p class="px-3 pt-1 pb-1 text-[11px] font-bold text-slate-400">移到…</p>
                                                    <div class="max-h-52 overflow-y-auto">
                                                        <button type="button" x-show="item.depth > 0" class="flex w-full items-center gap-2 px-3 py-1.5 text-left hover:bg-slate-50" @click="moveInto(item._key, null)">
                                                            <x-admin.icon name="menu" class="h-3.5 w-3.5 text-slate-400" /> 顶级分类（放到最后）
                                                        </button>
                                                        <template x-for="choice in (menuKey === item._key ? moveTargets(item._key) : [])" :key="choice._key">
                                                            <button type="button" class="flex w-full items-center gap-2 py-1.5 pr-3 text-left hover:bg-slate-50" :style="{ paddingLeft: (0.75 + choice.depth) + 'rem' }" @click="moveInto(item._key, choice._key)">
                                                                <span class="truncate">放到「<span x-text="choice.name"></span>」下面</span>
                                                            </button>
                                                        </template>
                                                    </div>
                                                </div>
                                            @endif
                                            @if ($canDelete)
                                                <div class="my-1.5 border-t border-slate-100"></div>
                                                <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left text-rose-600 hover:bg-rose-50" @click="remove(item)">
                                                    <x-admin.icon name="trash" class="h-4 w-4" /> 删除
                                                </button>
                                            @endif
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            @if ($canUpdate && $items !== [])
                {{-- 拖到这里：放到顶级分类最后 --}}
                <div class="p-3" @dragover="dragOverEnd($event)" @drop.prevent="drop()" x-show="drag.from !== null" x-cloak>
                    <div class="flex w-full items-center justify-center rounded-xl border-2 border-dashed px-4 py-3 text-[13px] font-bold transition"
                         :class="drag.over === '__end' ? 'border-sky-400 bg-sky-50 text-sky-700' : 'border-slate-200 text-slate-500'">
                        拖到这里：放到顶级分类的最后
                    </div>
                </div>
            @endif
        </section>

        {{-- ───────────── 底部保存栏 ───────────── --}}
        @if ($canUpdate && $items !== [])
            <div class="sticky -bottom-4 z-20 -mx-4 -mb-4 border-t border-slate-200 bg-white/90 px-4 py-3 backdrop-blur sm:-bottom-8 sm:-mx-8 sm:-mb-8 sm:px-8">
                <div class="flex flex-wrap items-center justify-end gap-3">
                    <p x-show="dirty" x-cloak class="mr-auto flex items-center gap-2 text-[13px] font-bold text-amber-700">
                        <span class="h-2 w-2 animate-pulse rounded-full bg-amber-500"></span> 有未保存的排序修改
                    </p>
                    <p x-show="! dirty" class="mr-auto text-xs text-slate-400">拖动或用「⋯」菜单调整后，点「保存排序」才会在前台生效。显示开关点一下立即保存。</p>
                    <button type="button" x-show="dirty" x-cloak class="adm-btn adm-btn-ghost" @click="revert()">
                        <x-admin.icon name="undo" class="h-4 w-4" /> 撤销修改
                    </button>
                    <button type="submit" form="category-tree-form" class="adm-btn adm-btn-primary" :disabled="! dirty">保存排序</button>
                </div>
            </div>
        @endif
    </div>
</x-layouts.admin>
