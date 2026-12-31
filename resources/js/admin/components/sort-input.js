/* 排序数字框的「−10」「+10」按钮（components/admin/sort-input.blade.php）。空框按 0 算，不小于 min，有 max 时不大于 max。 */
export default function (Alpine) {
    Alpine.data('adminSortInput', ({ min = 0, max = null } = {}) => ({
        bump(delta) {
            const input = this.$refs.number;
            const next = (parseInt(input.value, 10) || 0) + delta;
            input.value = String(Math.max(min, max === null ? next : Math.min(max, next)));
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        },
    }));
}
