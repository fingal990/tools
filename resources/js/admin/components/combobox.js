/* 可搜索的下拉框（components/admin/combobox.blade.php）。选项多（国家、分类、品牌）时用它代替原生 select。 */
export default function (Alpine) {
    Alpine.data('adminCombobox', ({ options = [], selected = [], multiple = false, max = null }) => ({
        options,
        selected: (Array.isArray(selected) ? selected : [selected]).filter((v) => v !== null && v !== '').map(String),
        multiple,
        max,
        open: false,
        query: '',
        highlighted: 0,

        get filtered() {
            const q = this.query.trim().toLowerCase();
            const list = q ? this.options.filter((o) => `${o.label} ${o.value}`.toLowerCase().includes(q)) : this.options;

            return list.slice(0, 200);
        },

        get selectedOptions() {
            return this.selected.map((v) => this.options.find((o) => String(o.value) === v) || { value: v, label: v });
        },

        get summary() {
            return this.selectedOptions.map((o) => o.label).join('、');
        },

        isSelected(value) {
            return this.selected.includes(String(value));
        },

        toggle(option) {
            const value = String(option.value);

            if (!this.multiple) {
                this.selected = [value];
                this.close();
                this.$dispatch('combobox-change', { value });

                return;
            }

            if (this.isSelected(value)) {
                this.selected = this.selected.filter((v) => v !== value);
            } else if (this.max === null || this.selected.length < this.max) {
                this.selected.push(value);
            }

            this.$dispatch('combobox-change', { value: this.selected });
        },

        remove(value) {
            this.selected = this.selected.filter((v) => v !== String(value));
            this.$dispatch('combobox-change', { value: this.multiple ? this.selected : null });
        },

        clear() {
            this.selected = [];
            this.$dispatch('combobox-change', { value: this.multiple ? [] : null });
        },

        openList() {
            this.open = true;
            this.highlighted = 0;
            this.$nextTick(() => this.$refs.search && this.$refs.search.focus());
        },

        close() {
            this.open = false;
            this.query = '';
        },

        move(step) {
            const count = this.filtered.length;

            if (count === 0) {
                return;
            }

            this.highlighted = (this.highlighted + step + count) % count;
            this.$nextTick(() => {
                const el = this.$refs.list && this.$refs.list.querySelector(`[data-index="${this.highlighted}"]`);
                el && el.scrollIntoView({ block: 'nearest' });
            });
        },

        choose() {
            const option = this.filtered[this.highlighted];
            option && this.toggle(option);
        },
    }));
}
