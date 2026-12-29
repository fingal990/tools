/*
 * 导航菜单编辑器（admin/menu/edit.blade.php）。
 *
 * 菜单在内部是按显示顺序排列的扁平列表，每项有 depth（0–2）：一项的父级是它前面最近的、depth 小一级的项；
 * 一项连同它下面 depth 更大的项组成一个「子树」，移动、拖动和删除都按子树进行。界面把列表画成缩进的树，
 * 提交时按列表顺序生成 items[序号][字段]（格式见 MenuRequest）。
 *
 * 功能：拖动排序和改层级、侧边编辑面板、分步「添加菜单」弹窗、实时预览、未保存提示和撤销修改。
 */
const FIELDS = ['depth', 'type', 'target_id', 'route_key', 'label', 'label_zh', 'url', 'open_new_tab', 'auto_children', 'dropdown', 'is_active'];
const TARGET_TYPES = ['category', 'page', 'product', 'project'];
// 和 MenuRequest 一样：站内路径或 http(s) 网址
const LINK = /^(\/(?!\/)|https?:\/\/)/i;
const LIST_LIMIT = 100;

let keySeed = 0;

const bool = (value) => value === true || value === 1 || value === '1' || value === 'true';

function normalize(item) {
    return {
        depth: Math.max(0, Math.min(2, parseInt(item.depth, 10) || 0)),
        type: item.type || 'link',
        target_id: item.target_id === null || item.target_id === undefined ? '' : String(item.target_id),
        route_key: item.route_key || '',
        label: item.label || '',
        label_zh: item.label_zh || '',
        url: item.url || '',
        open_new_tab: bool(item.open_new_tab),
        auto_children: bool(item.auto_children),
        dropdown: item.dropdown === 'mega' ? 'mega' : 'list',
        is_active: item.is_active === undefined || item.is_active === null ? true : bool(item.is_active),
    };
}

const withKey = (item) => ({ ...normalize(item), _key: ++keySeed, _collapsed: false });

const plain = (item) => FIELDS.reduce((row, field) => ({ ...row, [field]: item[field] }), {});

function blankAdd(parentKey = '') {
    return { open: false, step: 1, type: null, selected: [], query: '', routeKey: '', url: '', label: '', newTab: false, parentKey, error: '' };
}

export default function (Alpine) {
    Alpine.data('adminMenuEditor', ({ items = [], saved = [], options = {}, errors = {}, readonly = false, zh = false }) => ({
        items: items.map(withKey),
        snapshot: JSON.stringify(saved.map((item) => plain(normalize(item)))),
        options,
        readonly,
        zh,
        fields: FIELDS,
        maxLevel: (options.maxDepth || 3) - 1,
        errorsByKey: {},
        generalErrors: [],
        editingKey: null,
        drawerQuery: '',
        menuKey: null,
        add: blankAdd(),
        drag: { from: null, over: null, pos: null },
        flashKeys: [],
        previewKey: null,
        previewSub: 0,
        submitting: false,

        init() {
            // 服务器返回的错误 items.N.字段 → 挂到对应的菜单项上（之后移动也跟着走）
            Object.entries(errors).forEach(([key, messages]) => {
                const match = key.match(/^items\.(\d+)\.\w+$/);
                const item = match ? this.items[Number(match[1])] : null;
                if (item) {
                    this.errorsByKey[item._key] = [...(this.errorsByKey[item._key] || []), ...messages];
                } else if (key.startsWith('items')) {
                    this.generalErrors.push(...messages);
                }
            });

            window.addEventListener('beforeunload', (event) => {
                if (this.dirty && !this.submitting) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            });

            this.previewKey = this.preview.nodes.find((node) => node.children.length)?.key ?? null;
        },

        // ── 保存状态 ──
        get dirty() {
            return JSON.stringify(this.items.map(plain)) !== this.snapshot;
        },
        async revert() {
            const ok = await this.$store.confirm.ask({
                title: '撤销修改',
                message: '恢复到上次保存的菜单，这次的修改都会丢掉。',
                confirmText: '撤销修改',
                danger: true,
            });
            if (ok) {
                this.items = JSON.parse(this.snapshot).map(withKey);
                this.errorsByKey = {};
                this.generalErrors = [];
                this.editingKey = null;
            }
        },
        field(index, key) {
            return `items[${index}][${key}]`;
        },
        submitValue(item, key) {
            const value = item[key];
            return typeof value === 'boolean' ? (value ? 1 : 0) : value;
        },
        get errorList() {
            return [
                ...this.generalErrors.map((message) => ({ key: null, name: '', message })),
                ...this.items.flatMap((item) => (this.errorsByKey[item._key] || []).map((message) => ({ key: item._key, name: this.name(item), message }))),
            ];
        },
        rowErrors(item) {
            return this.errorsByKey[item._key] || [];
        },
        clearErrors(item) {
            delete this.errorsByKey[item._key];
        },

        // ── 子树、兄弟项、父级（按序号） ──
        indexOf(key) {
            return this.items.findIndex((item) => item._key === key);
        },
        subtreeEnd(index) {
            const depth = this.items[index].depth;
            let end = index + 1;
            while (end < this.items.length && this.items[end].depth > depth) {
                end++;
            }
            return end;
        },
        subtreeDepth(index) {
            let max = this.items[index].depth;
            for (let i = index + 1; i < this.subtreeEnd(index); i++) {
                max = Math.max(max, this.items[i].depth);
            }
            return max - this.items[index].depth;
        },
        hasChildren(index) {
            return this.subtreeEnd(index) > index + 1;
        },
        childCount(index) {
            const depth = this.items[index].depth;
            return this.items.slice(index + 1, this.subtreeEnd(index)).filter((item) => item.depth === depth + 1).length;
        },
        parentIndex(index) {
            const depth = this.items[index].depth;
            for (let i = index - 1; i >= 0; i--) {
                if (this.items[i].depth < depth) {
                    return i;
                }
            }
            return -1;
        },
        previousSibling(index) {
            const depth = this.items[index].depth;
            for (let i = index - 1; i >= 0; i--) {
                if (this.items[i].depth < depth) {
                    return -1;
                }
                if (this.items[i].depth === depth) {
                    return i;
                }
            }
            return -1;
        },
        nextSibling(index) {
            const end = this.subtreeEnd(index);
            return end < this.items.length && this.items[end].depth === this.items[index].depth ? end : -1;
        },
        isHidden(index) {
            // 父级（或更上级）被折叠
            for (let parent = this.parentIndex(index); parent !== -1; parent = this.parentIndex(parent)) {
                if (this.items[parent]._collapsed) {
                    return true;
                }
            }
            return false;
        },
        isLastSibling(index) {
            return this.nextSibling(index) === -1;
        },

        // ── 菜单项的名称、网址、状态 ──
        typeLabel(type) {
            return this.options.types?.[type]?.label || type;
        },
        targetList(type) {
            return this.options.targets?.[type] || [];
        },
        target(item) {
            return this.targetList(item.type).find((option) => String(option.value) === String(item.target_id));
        },
        defaultName(item) {
            switch (item.type) {
                case 'route':
                    return this.options.routes?.[item.route_key]?.default || '';
                case 'group':
                    return this.options.groups?.[item.route_key] || '自动组';
                case 'link':
                    return item.url;
                default:
                    return this.target(item)?.label || (item.target_id ? `#${item.target_id}` : '');
            }
        },
        name(item) {
            if (item.type === 'group') {
                return this.defaultName(item);
            }
            return item.label.trim() || this.defaultName(item) || '（未命名）';
        },
        url(item) {
            switch (item.type) {
                case 'route':
                    return this.options.routes?.[item.route_key]?.url || '';
                case 'group':
                    return '';
                case 'link':
                    return item.url;
                default:
                    return this.target(item)?.url || '';
            }
        },
        // 前台不显示这一项的原因；null 表示显示
        reason(item) {
            if (!item.is_active) {
                return '已停用';
            }
            switch (item.type) {
                case 'route':
                    return this.options.routes?.[item.route_key] ? null : '没有选择内置页面';
                case 'group':
                    return this.options.groups?.[item.route_key] ? null : '没有选择自动组';
                case 'link':
                    if (!item.url.trim()) {
                        return '没有填写网址';
                    }
                    return LINK.test(item.url.trim()) ? (item.label.trim() ? null : '没有填写名称') : '网址格式不对';
                default: {
                    if (!item.target_id) {
                        return `没有选择${this.typeLabel(item.type)}`;
                    }
                    const target = this.target(item);
                    return target ? target.reason : `${this.typeLabel(item.type)}已删除`;
                }
            }
        },
        canNest(item) {
            return item.type !== 'group' && item.depth < this.maxLevel;
        },
        supportsAuto(item) {
            return item.type === 'category' || (item.type === 'route' && item.route_key === 'products');
        },
        autoLabel(item) {
            return item.type === 'route' ? '自动显示全部商品分类' : '自动显示子分类';
        },
        // 自动内容现在会显示什么（树里的一行说明）
        autoSummary(item) {
            const list = (names, unit) => {
                if (names.length === 0) {
                    return '';
                }
                const shown = names.slice(0, 4).join('、');
                return `自动显示 ${names.length} 个${unit}：${shown}${names.length > 4 ? ' 等' : ''}`;
            };
            if (item.type === 'group' && item.route_key === 'header_pages') {
                return list(this.options.headerPages || [], '页面') || '现在没有勾选「显示在顶部导航」的页面，前台暂时不显示';
            }
            if (item.type === 'group' && item.route_key === 'categories') {
                return list((this.options.categoryTree || []).map((c) => c.label), '分类');
            }
            if (!item.auto_children || !this.supportsAuto(item)) {
                return '';
            }
            if (item.type === 'route') {
                return list((this.options.categoryTree || []).map((c) => c.label), '分类') || '还没有启用的分类';
            }
            const found = this.findCategory(this.options.categoryTree || [], Number(item.target_id));
            return found ? (list(found.children.map((c) => c.label), '子分类') || '这个分类现在没有子分类') : '';
        },
        isMega(item) {
            return item.depth === 0 && item.type !== 'group' && item.dropdown === 'mega';
        },

        // ── 侧边编辑面板 ──
        get editing() {
            return this.items.find((item) => item._key === this.editingKey) || null;
        },
        openEdit(key) {
            this.editingKey = key;
            this.menuKey = null;
            this.drawerQuery = '';
            // 焦点放在关闭按钮上，面板从顶部开始显示
            this.$nextTick(() => this.$refs.drawer?.querySelector('[data-drawer-close]')?.focus({ preventScroll: true }));
        },
        closeEdit() {
            this.editingKey = null;
        },
        changeType(item, type) {
            if (type === item.type) {
                return;
            }
            const index = this.indexOf(item._key);
            if (type === 'group' && this.hasChildren(index)) {
                window.adminToast?.('自动组不能有子菜单，请先移走或删除它的子菜单。', 'error');
                return;
            }
            item.type = type;
            item.target_id = '';
            item.route_key = type === 'group' ? 'header_pages' : '';
            item.auto_children = false;
            if (type === 'group') {
                item.label = '';
                item.label_zh = '';
                item.open_new_tab = false;
                item.dropdown = 'list';
            }
            this.drawerQuery = '';
            this.clearErrors(item);
        },
        drawerOptions(type) {
            return this.filterTargets(type, this.drawerQuery);
        },
        filterTargets(type, query) {
            const q = query.trim().toLowerCase();
            const list = this.targetList(type);
            const found = q ? list.filter((option) => `${option.label} #${option.value} ${option.url}`.toLowerCase().includes(q)) : list;
            return found.slice(0, LIST_LIMIT);
        },
        moreTargets(type, query) {
            const q = query.trim().toLowerCase();
            const list = this.targetList(type);
            const count = q ? list.filter((option) => `${option.label} #${option.value} ${option.url}`.toLowerCase().includes(q)).length : list.length;
            return Math.max(0, count - LIST_LIMIT);
        },
        pickTarget(item, value) {
            item.target_id = String(value);
            this.clearErrors(item);
        },

        // ── 删除和按钮移动 ──
        async remove(key) {
            const index = this.indexOf(key);
            if (index === -1) {
                return;
            }
            const count = this.subtreeEnd(index) - index - 1;
            const ok = await this.$store.confirm.ask({
                title: '删除菜单项',
                message: count > 0
                    ? `「${this.name(this.items[index])}」和它下面的 ${count} 个子菜单会一起删除。点「保存菜单」后才会生效。`
                    : `删除「${this.name(this.items[index])}」？点「保存菜单」后才会生效。`,
                confirmText: '删除',
                danger: true,
            });
            if (!ok) {
                return;
            }
            const removed = this.items.splice(index, this.subtreeEnd(index) - index);
            if (removed.some((item) => item._key === this.editingKey)) {
                this.editingKey = null;
            }
        },
        moveUp(key) {
            const index = this.indexOf(key);
            const previous = this.previousSibling(index);
            if (previous !== -1) {
                this.moveBlock(index, this.items[previous]._key, 'before');
            }
        },
        moveDown(key) {
            const index = this.indexOf(key);
            const next = this.nextSibling(index);
            if (next !== -1) {
                this.moveBlock(index, this.items[next]._key, 'after');
            }
        },
        outdent(key) {
            const index = this.indexOf(key);
            const parent = this.parentIndex(index);
            if (parent !== -1) {
                this.moveBlock(index, this.items[parent]._key, 'after');
            }
        },
        canIndent(key) {
            const index = this.indexOf(key);
            const previous = this.previousSibling(index);
            return previous !== -1 && this.canDrop(index, this.items[previous]._key, 'inside');
        },
        indent(key) {
            const index = this.indexOf(key);
            const previous = this.previousSibling(index);
            if (previous !== -1) {
                this.moveBlock(index, this.items[previous]._key, 'inside');
            }
        },
        // 「移到…」菜单：可以作为父级的项（不能是自己的子树、自动组，层级不能超过三级）
        moveTargets(key) {
            const index = this.indexOf(key);
            if (index === -1) {
                return [];
            }
            const own = this.items.slice(index, this.subtreeEnd(index)).map((item) => item._key);
            const parent = this.parentIndex(index);
            return this.items
                .filter((item) => !own.includes(item._key) && (parent === -1 || item._key !== this.items[parent]._key))
                .filter((item) => this.canDrop(index, item._key, 'inside'))
                .map((item) => ({ key: item._key, name: this.name(item), depth: item.depth }));
        },
        moveInto(key, parentKey) {
            const index = this.indexOf(key);
            this.moveBlock(index, parentKey, parentKey ? 'inside' : 'end');
            this.menuKey = null;
        },

        // ── 移动一棵子树：before / after（同级）、inside（最后一个子菜单）、first（第一个子菜单）、end（一级菜单最后） ──
        canDrop(fromIndex, targetKey, pos) {
            if (fromIndex === null || fromIndex < 0 || fromIndex >= this.items.length) {
                return false;
            }
            const end = this.subtreeEnd(fromIndex);
            let depth = 0;
            if (pos !== 'end') {
                const targetIndex = this.indexOf(targetKey);
                if (targetIndex === -1 || (targetIndex >= fromIndex && targetIndex < end)) {
                    return false;
                }
                const target = this.items[targetIndex];
                depth = pos === 'inside' || pos === 'first' ? target.depth + 1 : target.depth;
                if ((pos === 'inside' || pos === 'first') && target.type === 'group') {
                    return false;
                }
                // 放到原来的位置不算移动
                if (pos === 'after' && this.subtreeEnd(targetIndex) === fromIndex && target.depth === this.items[fromIndex].depth) {
                    return false;
                }
                if (pos === 'before' && targetIndex === end && target.depth === this.items[fromIndex].depth) {
                    return false;
                }
            }
            return depth + this.subtreeDepth(fromIndex) <= this.maxLevel;
        },
        moveBlock(fromIndex, targetKey, pos) {
            if (!this.canDrop(fromIndex, targetKey, pos)) {
                return false;
            }
            const block = this.items.splice(fromIndex, this.subtreeEnd(fromIndex) - fromIndex);
            let at = this.items.length;
            let depth = 0;
            if (pos !== 'end') {
                const targetIndex = this.indexOf(targetKey);
                const target = this.items[targetIndex];
                if (pos === 'before') {
                    at = targetIndex;
                    depth = target.depth;
                } else if (pos === 'after') {
                    at = this.subtreeEnd(targetIndex);
                    depth = target.depth;
                } else {
                    at = pos === 'first' ? targetIndex + 1 : this.subtreeEnd(targetIndex);
                    depth = target.depth + 1;
                    target._collapsed = false;
                }
            }
            const delta = depth - block[0].depth;
            block.forEach((item) => {
                item.depth += delta;
                // 不是一级菜单就没有下拉样式
                if (item.depth > 0) {
                    item.dropdown = 'list';
                }
            });
            this.items.splice(at, 0, ...block);
            this.flash([block[0]._key]);
            return true;
        },

        // ── 拖动 ──
        dragStart(index, event) {
            if (this.readonly) {
                return;
            }
            this.drag = { from: index, over: null, pos: null };
            this.menuKey = null;
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', String(this.items[index]._key));
        },
        dragOver(index, event) {
            if (this.drag.from === null) {
                return;
            }
            const target = this.items[index];
            const rect = event.currentTarget.getBoundingClientRect();
            const ratio = (event.clientY - rect.top) / Math.max(rect.height, 1);
            let pos = ratio < 0.3 ? 'before' : ratio > 0.7 ? 'after' : 'inside';
            // 展开的父级下半部分：变成它的第一个子菜单（插入线画在它和第一个子菜单之间）
            if (pos === 'after' && this.hasChildren(index) && !target._collapsed) {
                pos = 'first';
            }
            if (pos === 'inside' && !this.canDrop(this.drag.from, target._key, 'inside')) {
                pos = ratio < 0.5 ? 'before' : 'after';
            }
            if (!this.canDrop(this.drag.from, target._key, pos)) {
                this.drag.over = null;
                this.drag.pos = null;
                return;
            }
            event.preventDefault();
            event.dataTransfer.dropEffect = 'move';
            this.drag.over = target._key;
            this.drag.pos = pos;
        },
        dragOverEnd(event) {
            if (this.drag.from === null || !this.canDrop(this.drag.from, null, 'end')) {
                return;
            }
            event.preventDefault();
            this.drag.over = '__end';
            this.drag.pos = 'end';
        },
        drop() {
            const { from, over, pos } = this.drag;
            if (from !== null && pos) {
                this.moveBlock(from, over === '__end' ? null : over, pos);
            }
            this.dragEnd();
        },
        dragEnd() {
            this.drag = { from: null, over: null, pos: null };
        },
        dropLine(item) {
            if (this.drag.over !== item._key || this.drag.pos === 'inside') {
                return null;
            }
            const depth = this.drag.pos === 'first' ? item.depth + 1 : item.depth;
            return { top: this.drag.pos === 'before', indent: `${1 + depth * 2.25}rem` };
        },

        // ── 添加菜单弹窗 ──
        openAdd(parentKey = '') {
            this.add = { ...blankAdd(parentKey), open: true };
            this.menuKey = null;
            this.$nextTick(() => this.$refs.addDialog?.querySelector('button[data-type]')?.focus());
        },
        closeAdd() {
            this.add.open = false;
        },
        chooseType(type) {
            this.add.type = type;
            this.add.step = 2;
            this.add.selected = [];
            this.add.query = '';
            this.add.error = '';
            this.add.routeKey = '';
            this.$nextTick(() => this.$refs.addDialog?.querySelector('input:not([type=checkbox]):not([type=radio])')?.focus());
        },
        get addTargets() {
            return this.add.type && TARGET_TYPES.includes(this.add.type) ? this.filterTargets(this.add.type, this.add.query) : [];
        },
        isAdded(type, value) {
            return this.items.some((item) => item.type === type && String(item.target_id) === String(value));
        },
        routeAdded(key) {
            return this.items.some((item) => item.type === 'route' && item.route_key === key);
        },
        groupAdded(key) {
            return this.items.some((item) => item.type === 'group' && item.route_key === key);
        },
        toggleSelect(value) {
            const v = String(value);
            this.add.selected = this.add.selected.includes(v) ? this.add.selected.filter((s) => s !== v) : [...this.add.selected, v];
            this.add.error = '';
        },
        get parentChoices() {
            return this.items.filter((item) => this.canNest(item)).map((item) => ({ key: String(item._key), name: this.name(item), depth: item.depth }));
        },
        get addCount() {
            switch (this.add.type) {
                case 'route':
                    return this.add.routeKey ? 1 : 0;
                case 'link':
                case 'group':
                    return 1;
                default:
                    return this.add.selected.length;
            }
        },
        confirmAdd() {
            const type = this.add.type;
            let rows = [];

            if (type === 'link') {
                const url = this.add.url.trim();
                if (!url) {
                    this.add.error = '请填写网址。';
                    return;
                }
                if (!LINK.test(url)) {
                    this.add.error = '网址请填写站内路径（以 / 开头，例如 /pages/about）或 http(s):// 开头的完整网址。';
                    return;
                }
                if (!this.add.label.trim()) {
                    this.add.error = '请填写菜单名称，访客在前台看到的就是这个名称。';
                    return;
                }
                rows = [{ type, url, label: this.add.label.trim(), open_new_tab: this.add.newTab }];
            } else if (type === 'route') {
                if (!this.add.routeKey) {
                    this.add.error = '请选择一个内置页面。';
                    return;
                }
                rows = [{ type, route_key: this.add.routeKey, auto_children: this.add.routeKey === 'products' }];
            } else if (type === 'group') {
                rows = [{ type, route_key: 'header_pages' }];
            } else {
                if (this.add.selected.length === 0) {
                    this.add.error = `请至少勾选一个${this.typeLabel(type)}。`;
                    return;
                }
                rows = this.add.selected.map((value) => ({ type, target_id: value, auto_children: type === 'category' }));
            }

            if (this.items.length + rows.length > (this.options.maxItems || 200)) {
                this.add.error = `菜单最多 ${this.options.maxItems || 200} 项。`;
                return;
            }

            const parentIndex = this.add.parentKey ? this.indexOf(Number(this.add.parentKey)) : -1;
            const depth = parentIndex === -1 ? 0 : this.items[parentIndex].depth + 1;
            const at = parentIndex === -1 ? this.items.length : this.subtreeEnd(parentIndex);
            const created = rows.map((row) => withKey({
                ...row,
                depth,
                // 新加的一级 Products 用分类大菜单
                dropdown: depth === 0 && row.type === 'route' && row.route_key === 'products' ? 'mega' : 'list',
            }));

            if (parentIndex !== -1) {
                this.items[parentIndex]._collapsed = false;
            }
            this.items.splice(at, 0, ...created);
            this.add.open = false;
            this.flash(created.map((item) => item._key));
            if (created.length) {
                this.previewKey = depth === 0 ? created[0]._key : this.items[this.rootIndex(at)]?._key ?? this.previewKey;
            }
        },
        rootIndex(index) {
            let i = index;
            while (i > 0 && this.items[i].depth > 0) {
                i--;
            }
            return i;
        },
        flash(keys) {
            this.flashKeys = keys;
            this.$nextTick(() => {
                document.querySelector(`[data-menu-key="${keys[0]}"]`)?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            });
            setTimeout(() => {
                if (this.flashKeys === keys) {
                    this.flashKeys = [];
                }
            }, 1600);
        },

        // ── 实时预览：用还没保存的菜单生成前台的样子 ──
        get preview() {
            const nodes = [];
            const hidden = [];
            const stack = [];
            const autos = [];

            this.items.forEach((item) => {
                const depth = item.depth;
                stack.length = depth;
                if (depth > 0 && !stack[depth - 1]) {
                    stack[depth] = null;
                    return;
                }
                const reason = this.reason(item);
                if (reason) {
                    hidden.push({ key: item._key, name: this.name(item), reason });
                    stack[depth] = null;
                    return;
                }
                const siblings = depth === 0 ? nodes : stack[depth - 1].children;
                if (item.type === 'group') {
                    siblings.push(...this.groupNodes(item, depth));
                    stack[depth] = null;
                    return;
                }
                const node = { key: item._key, label: this.name(item), children: [], mega: this.isMega(item), newTab: item.open_new_tab };
                siblings.push(node);
                stack[depth] = node;
                if (item.auto_children && this.supportsAuto(item)) {
                    autos.push([node, item, depth]);
                }
            });

            // 自动分类排在手动添加的子菜单后面（和前台一样）
            autos.forEach(([node, item, depth]) => node.children.push(...this.autoNodes(item, depth + 1)));

            return { nodes, hidden };
        },
        groupNodes(item, depth) {
            if (item.route_key === 'header_pages') {
                return (this.options.headerPages || []).map((title, i) => ({ key: `hp-${i}`, label: title, children: [], mega: false, auto: true }));
            }
            if (item.route_key === 'categories') {
                return this.categoryNodes(this.options.categoryTree || [], depth);
            }
            return [];
        },
        autoNodes(item, depth) {
            if (item.type === 'route') {
                return this.categoryNodes(this.options.categoryTree || [], depth);
            }
            const found = this.findCategory(this.options.categoryTree || [], Number(item.target_id));
            return found ? this.categoryNodes(found.children, depth) : [];
        },
        findCategory(list, id) {
            for (const category of list) {
                if (category.id === id) {
                    return category;
                }
                const found = this.findCategory(category.children, id);
                if (found) {
                    return found;
                }
            }
            return null;
        },
        categoryNodes(list, depth) {
            if (depth > this.maxLevel) {
                return [];
            }
            return list.map((category) => ({ key: `c-${category.id}-${depth}`, label: category.label, children: this.categoryNodes(category.children, depth + 1), mega: false, auto: true }));
        },
        get previewOpen() {
            return this.preview.nodes.find((node) => node.key === this.previewKey) || null;
        },
        showPreview(node) {
            if (this.previewKey !== node.key) {
                this.previewKey = node.key;
                this.previewSub = 0;
            }
        },
    }));
}
