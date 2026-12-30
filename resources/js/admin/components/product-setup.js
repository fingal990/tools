/*
 * 新建商品向导第一步（admin/products/setup.blade.php）：勾选分类时自动选上分类的参数模板（手动选过模板后不再自动改），
 * 换模板会清除数据时提交前确认。
 */
export default function (Alpine) {
    Alpine.data('adminProductSetupStart', ({ categories = [], selected = [], templateId = '', templates = [], current = '' }) => ({
        categories,
        selected: selected.map(String),
        templateId: templateId ? String(templateId) : '',
        templates,
        current: current ? String(current) : '',
        manual: Boolean(current),
        query: '',
        autoNote: '',
        confirmed: false,

        isSelected(id) {
            return this.selected.includes(String(id));
        },
        toggle(category) {
            const id = String(category.id);
            this.selected = this.isSelected(id) ? this.selected.filter((value) => value !== id) : [...this.selected, id];
            this.suggest();
        },
        // 第一个选中的、有模板的分类决定模板
        suggest() {
            if (this.manual) {
                return;
            }
            const first = this.selected.map((id) => this.categories.find((c) => String(c.id) === id)).find((c) => c && c.template_id);
            if (first) {
                this.templateId = String(first.template_id);
                const template = this.templates.find((t) => String(t.id) === this.templateId);
                this.autoNote = template ? `按分类「${first.label}」自动选择了「${template.name}」。` : '';
            }
        },
        chooseTemplate(id) {
            this.templateId = String(id);
            this.manual = true;
            this.autoNote = '';
        },
        visible(category) {
            const q = this.query.trim().toLowerCase();
            return !q || category.label.toLowerCase().includes(q) || this.isSelected(category.id);
        },
        templateName(id) {
            return this.templates.find((t) => String(t.id) === String(id))?.name || '';
        },
        get clears() {
            return this.templates.find((t) => String(t.id) === this.templateId)?.clears || [];
        },
        async submit(event) {
            if (this.confirmed || this.clears.length === 0 || this.templateId === this.current) {
                return;
            }
            event.preventDefault();
            const submitter = event.submitter;
            const ok = await this.$store.confirm.ask({
                title: '更换商品类型',
                message: `换成「${this.templateName(this.templateId)}」会清除：${this.clears.join('、')}。附加参数和参数备注保留。`,
                confirmText: '清除并更换',
                danger: true,
            });
            if (ok) {
                this.confirmed = true;
                event.target.requestSubmit(submitter || undefined);
            }
        },
    }));
}
