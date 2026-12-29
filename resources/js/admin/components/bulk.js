/* 列表批量选择（components/admin/bulk-bar.blade.php）。行里的复选框用 x-model="selected" :value="id"。 */
export default function (Alpine) {
    Alpine.data('adminBulk', (ids = []) => ({
        ids: ids.map(Number),
        selected: [],

        get allSelected() {
            return this.ids.length > 0 && this.selected.length === this.ids.length;
        },

        toggleAll() {
            this.selected = this.allSelected ? [] : [...this.ids];
        },
    }));
}
