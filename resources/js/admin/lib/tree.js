/*
 * 可拖动的树（分类列表用）：树在内部是按显示顺序排列的扁平列表 this.items，每项有 depth（0 起）和 _key。
 * 一项的上级是它前面最近的、depth 小一级的项；一项连同它下面 depth 更大的项组成「子树」，移动按子树进行。
 *
 * 用法：Alpine.data('xxx', () => ({ items, maxLevel, readonly, ...treeMethods(), ... }))
 * 组件可以提供：
 *   maxLevel             最深的 depth（默认不限）
 *   readonly             只读时不能拖动
 *   dragLocked()         返回 true 时暂时不能拖动（例如正在搜索）
 *   canHaveChildren(item) 这一项能不能有子项（默认都能）
 *   afterMove(block)     移动完成后调用（block 是移动的子树）
 *   indentRem / baseRem  插入线的缩进（和行的 padding-left 一致）
 *
 * 注意：返回的是普通方法（没有 getter），可以直接展开到 Alpine 组件里。
 */
export function treeMethods() {
    return {
        drag: { from: null, over: null, pos: null },

        // ── 子树、兄弟项、上级（按序号） ──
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
            return index < this.items.length - 1 && this.items[index + 1].depth > this.items[index].depth;
        },
        childCount(index) {
            const depth = this.items[index].depth;
            return this.items.slice(index + 1, this.subtreeEnd(index)).filter((item) => item.depth === depth + 1).length;
        },
        descendantCount(index) {
            return this.subtreeEnd(index) - index - 1;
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
        ancestorIndexes(index) {
            const result = [];
            for (let parent = this.parentIndex(index); parent !== -1; parent = this.parentIndex(parent)) {
                result.push(parent);
            }
            return result;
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
        isCollapsedAway(index) {
            return this.ancestorIndexes(index).some((parent) => this.items[parent]._collapsed);
        },
        treeMaxLevel() {
            return Number.isFinite(this.maxLevel) ? this.maxLevel : Infinity;
        },
        nestable(item) {
            return typeof this.canHaveChildren === 'function' ? this.canHaveChildren(item) : true;
        },

        // ── 移动一棵子树：before / after（同级）、inside（最后一个子项）、first（第一个子项）、end（顶级最后） ──
        canDrop(fromIndex, targetKey, pos) {
            if (fromIndex === null || fromIndex < 0 || fromIndex >= this.items.length) {
                return false;
            }
            const end = this.subtreeEnd(fromIndex);
            let depth = 0;
            if (pos === 'end') {
                // 已经是最后一个顶级项
                if (this.items[fromIndex].depth === 0 && end === this.items.length) {
                    return false;
                }
            } else {
                const targetIndex = this.indexOf(targetKey);
                if (targetIndex === -1 || (targetIndex >= fromIndex && targetIndex < end)) {
                    return false;
                }
                const target = this.items[targetIndex];
                const nesting = pos === 'inside' || pos === 'first';
                depth = nesting ? target.depth + 1 : target.depth;
                if (nesting && !this.nestable(target)) {
                    return false;
                }
                // 放回原来的位置不算移动
                const sameDepth = depth === this.items[fromIndex].depth;
                if (pos === 'after' && sameDepth && this.subtreeEnd(targetIndex) === fromIndex) {
                    return false;
                }
                if (pos === 'before' && sameDepth && targetIndex === end) {
                    return false;
                }
            }
            return depth + this.subtreeDepth(fromIndex) <= this.treeMaxLevel();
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
            });
            this.items.splice(at, 0, ...block);
            if (typeof this.afterMove === 'function') {
                this.afterMove(block);
            }
            return true;
        },

        // ── 按钮移动（键盘、触屏用） ──
        moveUp(key) {
            const index = this.indexOf(key);
            const previous = this.previousSibling(index);
            return previous !== -1 && this.moveBlock(index, this.items[previous]._key, 'before');
        },
        moveDown(key) {
            const index = this.indexOf(key);
            const next = this.nextSibling(index);
            return next !== -1 && this.moveBlock(index, this.items[next]._key, 'after');
        },
        canIndent(key) {
            const index = this.indexOf(key);
            const previous = this.previousSibling(index);
            return previous !== -1 && this.canDrop(index, this.items[previous]._key, 'inside');
        },
        indent(key) {
            const index = this.indexOf(key);
            const previous = this.previousSibling(index);
            return previous !== -1 && this.moveBlock(index, this.items[previous]._key, 'inside');
        },
        outdent(key) {
            const index = this.indexOf(key);
            const parent = this.parentIndex(index);
            return parent !== -1 && this.moveBlock(index, this.items[parent]._key, 'after');
        },
        // 「移到…」：可以作为上级的项（不包括自己的子树和现在的上级）
        moveTargets(key) {
            const index = this.indexOf(key);
            if (index === -1) {
                return [];
            }
            const own = this.items.slice(index, this.subtreeEnd(index)).map((item) => item._key);
            const parent = this.parentIndex(index);
            return this.items
                .filter((item) => !own.includes(item._key) && (parent === -1 || item._key !== this.items[parent]._key))
                .filter((item) => this.canDrop(index, item._key, 'inside'));
        },
        moveInto(key, parentKey) {
            return this.moveBlock(this.indexOf(key), parentKey, parentKey ? 'inside' : 'end');
        },

        // ── 拖动 ──
        dragAllowed() {
            return !this.readonly && !(typeof this.dragLocked === 'function' && this.dragLocked());
        },
        dragStart(index, event) {
            if (!this.dragAllowed()) {
                event.preventDefault();
                return;
            }
            this.drag = { from: index, over: null, pos: null };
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
            // 展开的上级的下半部分：变成它的第一个子项（插入线画在它和第一个子项之间）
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
        // 插入线：top = 画在这一行上边，indent = 左边缩进
        dropLine(item) {
            if (this.drag.over !== item._key || this.drag.pos === 'inside') {
                return null;
            }
            const depth = this.drag.pos === 'first' ? item.depth + 1 : item.depth;
            const base = this.baseRem ?? 1;
            const step = this.indentRem ?? 2.25;
            return { top: this.drag.pos === 'before', indent: `${base + depth * step}rem` };
        },
    };
}
