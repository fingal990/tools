/* 权限表（components/admin/permission-matrix.blade.php）：按模块勾选增删改查和特殊操作。
 *
 * 依赖：勾选同一模块的任何权限时自动带上「查看」；取消「查看」时清空这个模块的其他权限。
 * grantable：当前管理员能授予的权限（null 表示全部），其余的勾选框禁用，但已有的值保持不变。 */
export default function (Alpine) {
    Alpine.data('adminPermissionMatrix', ({ selected = [], modules = [], grantable = null, readonly = false, presets = {} }) => ({
        selected: [...selected],
        modules,
        grantable,
        readonly,
        presets,
        copyFrom: '',

        get all() {
            return this.modules.flatMap((m) => m.values);
        },

        get count() {
            return this.selected.length;
        },

        has(value) {
            return this.selected.includes(value);
        },

        canChange(value) {
            return !this.readonly && (this.grantable === null || this.grantable.includes(value));
        },

        module(key) {
            return this.modules.find((m) => m.key === key);
        },

        moduleOf(value) {
            return value.split('.')[0];
        },

        viewOf(moduleKey) {
            const view = `${moduleKey}.view`;

            return this.all.includes(view) ? view : null;
        },

        add(value) {
            if (!this.has(value)) {
                this.selected.push(value);
            }

            const view = this.viewOf(this.moduleOf(value));

            if (view && !this.has(view)) {
                this.selected.push(view);
            }
        },

        remove(value) {
            const moduleKey = this.moduleOf(value);

            if (value === this.viewOf(moduleKey)) {
                // 取消查看：同一模块里能改的权限一起取消
                const values = this.module(moduleKey).values.filter((v) => this.canChange(v));
                this.selected = this.selected.filter((v) => !values.includes(v));

                return;
            }

            this.selected = this.selected.filter((v) => v !== value);
        },

        toggle(value) {
            if (!this.canChange(value)) {
                return;
            }

            this.has(value) ? this.remove(value) : this.add(value);
        },

        // ---------- 整行 ----------
        rowChangeable(moduleKey) {
            return this.module(moduleKey).values.filter((v) => this.canChange(v));
        },

        rowFull(moduleKey) {
            const values = this.module(moduleKey).values;

            return values.length > 0 && values.every((v) => this.has(v));
        },

        rowPartial(moduleKey) {
            const values = this.module(moduleKey).values;

            return values.some((v) => this.has(v)) && !this.rowFull(moduleKey);
        },

        toggleRow(moduleKey) {
            const values = this.rowChangeable(moduleKey);

            if (this.rowFull(moduleKey)) {
                this.selected = this.selected.filter((v) => !values.includes(v));
            } else {
                values.forEach((v) => this.add(v));
            }
        },

        // ---------- 整列（查看 / 新增 / 编辑 / 删除） ----------
        columnValues(action) {
            return this.modules.map((m) => m.crud[action]).filter(Boolean);
        },

        columnFull(action) {
            const values = this.columnValues(action);

            return values.length > 0 && values.every((v) => this.has(v));
        },

        toggleColumn(action) {
            const values = this.columnValues(action).filter((v) => this.canChange(v));

            if (this.columnFull(action)) {
                values.forEach((v) => this.remove(v));
            } else {
                values.forEach((v) => this.add(v));
            }
        },

        // ---------- 全部 ----------
        selectAll() {
            this.all.filter((v) => this.canChange(v)).forEach((v) => this.add(v));
        },

        clearAll() {
            this.selected = this.selected.filter((v) => !this.canChange(v));
        },

        applyPreset() {
            const values = this.presets[this.copyFrom];

            if (!values) {
                return;
            }

            // 保留自己不能改的值，其余换成所选角色的权限
            this.selected = this.selected.filter((v) => !this.canChange(v));
            values.filter((v) => this.canChange(v)).forEach((v) => this.add(v));
            this.copyFrom = '';
            this.$dispatch('input');
        },
    }));
}
