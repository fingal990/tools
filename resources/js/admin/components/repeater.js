/* 可增删、可拖动排序的子表单行（components/admin/repeater.blade.php）。
 * 每行的输入框名字是 name[序号][字段]，提交顺序就是保存顺序。 */
let keySeed = 0;

export default function (Alpine) {
    Alpine.data('adminRepeater', ({ name, rows = [], blank = {}, errors = {}, min = 0, max = null }) => ({
        name,
        rows: rows.map((row) => ({ ...row, _key: ++keySeed })),
        blank,
        errors,
        min,
        max,
        dragging: null,
        over: null,

        field(index, key) {
            return `${this.name}[${index}][${key}]`;
        },

        error(index, key) {
            // 错误键是点号形式：spec[extra] → spec.extra.0.label
            const prefix = this.name.replace(/\]/g, '').replace(/\[/g, '.');
            const messages = this.errors[`${prefix}.${index}.${key}`];

            return messages ? messages[0] : '';
        },

        add() {
            if (this.max !== null && this.rows.length >= this.max) {
                return;
            }

            this.rows.push({ ...JSON.parse(JSON.stringify(this.blank)), _key: ++keySeed });
            // 新增行后，旧的错误提示对应的序号不再准确
            this.errors = {};
            this.$nextTick(() => {
                const items = this.$refs.list.querySelectorAll('[data-repeater-row]');
                const input = items[items.length - 1]?.querySelector('input:not([type=hidden]), textarea, select');
                input && input.focus();
            });
        },

        remove(index) {
            if (this.rows.length <= this.min) {
                return;
            }

            this.rows.splice(index, 1);
            this.errors = {};
        },

        move(from, to) {
            if (to < 0 || to >= this.rows.length || from === to) {
                return;
            }

            const [row] = this.rows.splice(from, 1);
            this.rows.splice(to, 0, row);
            this.errors = {};
        },

        dragStart(index, event) {
            this.dragging = index;
            event.dataTransfer.effectAllowed = 'move';
        },

        dragOver(index) {
            if (this.dragging !== null) {
                this.over = index;
            }
        },

        drop(index) {
            if (this.dragging !== null) {
                this.move(this.dragging, index);
            }

            this.dragging = null;
            this.over = null;
        },
    }));
}
