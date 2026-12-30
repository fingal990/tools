/*
 * 分类列表（admin/categories/index.blade.php）：分类树，拖动调整顺序和层级，点「保存排序」提交整棵树
 * （items[序号][id]、items[序号][depth]，见 CategoryTreeRequest）。显示开关、删除立即生效。
 * 拖动、按钮移动的树操作在 ../lib/tree.js。
 */
import { treeMethods } from '../lib/tree';

let keySeed = 0;

const withKey = (item) => ({ ...item, depth: Number(item.depth) || 0, _key: ++keySeed, _collapsed: false, _busy: false });

export default function (Alpine) {
    Alpine.data('adminCategoryTree', ({ items = [], readonly = false, canDelete = false, menuDepth = 2 }) => ({
        ...treeMethods(),
        original: items,
        items: items.map(withKey),
        snapshot: '',
        readonly,
        canDelete,
        menuDepth,
        query: '',
        menuKey: null,
        selected: [],
        flashKeys: [],
        submitting: false,

        init() {
            this.snapshot = this.signature();
            window.addEventListener('beforeunload', (event) => {
                if (this.dirty && !this.submitting) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            });
        },

        // ── 保存状态 ──
        signature() {
            return this.items.map((item) => `${item.id}:${item.depth}`).join(',');
        },
        get dirty() {
            return this.signature() !== this.snapshot;
        },
        async revert() {
            const ok = await this.$store.confirm.ask({
                title: '撤销修改',
                message: '恢复到上次保存的分类结构，这次拖动的修改都会丢掉。',
                confirmText: '撤销修改',
                danger: true,
            });
            if (ok) {
                // 显示开关已经单独保存，撤销时保留当前的开关状态
                const active = Object.fromEntries(this.items.map((item) => [item.id, item.active]));
                this.items = this.original.map((item) => withKey({ ...item, active: active[item.id] ?? item.active }));
                this.menuKey = null;
            }
        },
        field(index, key) {
            return `items[${index}][${key}]`;
        },

        // ── 树操作的钩子 ──
        dragLocked() {
            return this.searching;
        },
        afterMove(block) {
            this.menuKey = null;
            const keys = block.map((item) => item._key);
            this.flashKeys = keys;
            setTimeout(() => {
                if (this.flashKeys === keys) {
                    this.flashKeys = [];
                }
            }, 1200);
        },

        // ── 搜索：显示匹配的分类和它们的上级 ──
        get searching() {
            return this.query.trim() !== '';
        },
        get visibleIndexes() {
            const q = this.query.trim().toLowerCase();
            if (!q) {
                return null;
            }
            const visible = new Set();
            this.items.forEach((item, index) => {
                if (`${item.name} ${item.sub} ${item.slug}`.toLowerCase().includes(q)) {
                    visible.add(index);
                    this.ancestorIndexes(index).forEach((parent) => visible.add(parent));
                }
            });
            return visible;
        },
        get matchCount() {
            const q = this.query.trim().toLowerCase();
            return q ? this.items.filter((item) => `${item.name} ${item.sub} ${item.slug}`.toLowerCase().includes(q)).length : this.items.length;
        },
        isHidden(index) {
            const visible = this.visibleIndexes;
            return visible ? !visible.has(index) : this.isCollapsedAway(index);
        },
        isMatch(item) {
            const q = this.query.trim().toLowerCase();
            return q !== '' && `${item.name} ${item.sub} ${item.slug}`.toLowerCase().includes(q);
        },
        setCollapsed(collapsed) {
            this.items.forEach((item, index) => {
                item._collapsed = collapsed && this.hasChildren(index);
            });
        },
        get anyCollapsible() {
            return this.items.some((item, index) => this.hasChildren(index));
        },

        // ── 前台显示 ──
        // 自己是显示的，但上级（或更上级）被隐藏了，前台也看不到
        hiddenByParent(index) {
            return this.items[index].active && this.ancestorIndexes(index).some((parent) => !this.items[parent].active);
        },
        // 参数模板：自己选的，或者沿用最近的上级分类的
        templateOf(index) {
            const own = this.items[index].template;
            if (own) {
                return { name: own, inherited: false };
            }
            const parent = this.ancestorIndexes(index).find((i) => this.items[i].template);
            return parent === undefined ? null : { name: this.items[parent].template, inherited: true };
        },
        notInMenu(item) {
            return item.depth >= this.menuDepth;
        },
        async toggleActive(item) {
            if (this.readonly || item._busy) {
                return;
            }
            const next = !item.active;
            item.active = next;
            item._busy = true;
            try {
                const data = await window.adminFetch(item.toggle_url, { method: 'PATCH', body: { field: 'is_active', value: next } });
                item.active = Boolean(data.value);
                const original = this.original.find((row) => row.id === item.id);
                if (original) {
                    original.active = item.active;
                }
                window.adminToast?.(item.active ? `「${item.name}」已在前台显示。` : `「${item.name}」已从前台隐藏。`);
            } catch (e) {
                item.active = !next;
                window.adminToast?.(e.message, 'error');
            } finally {
                item._busy = false;
            }
        },

        // ── 选择和删除 ──
        get allSelected() {
            return this.items.length > 0 && this.selected.length === this.items.length;
        },
        toggleAll() {
            this.selected = this.allSelected ? [] : this.items.map((item) => item.id);
        },
        async remove(item) {
            this.menuKey = null;
            const index = this.indexOf(item._key);
            const children = index === -1 ? 0 : this.childCount(index);
            const parts = [`删除「${item.name}」后无法恢复。`];
            if (children > 0) {
                parts.push(`它的 ${children} 个子分类会变成顶级分类。`);
            }
            if (item.products > 0) {
                parts.push(`${item.products} 个商品只是不再属于这个分类，不会被删除。`);
            }
            if (this.dirty) {
                parts.push('列表里还没保存的排序会丢失。');
            }
            const ok = await this.$store.confirm.ask({ title: '删除分类', message: parts.join(''), confirmText: '删除', danger: true });
            if (!ok) {
                return;
            }
            this.submitting = true;
            // form.submit() 不触发 submit 事件，x-admin.delete-form 自带的确认框不会再弹一次
            const form = document.getElementById('category-delete-form');
            form.action = item.destroy_url;
            form.submit();
        },
    }));
}
