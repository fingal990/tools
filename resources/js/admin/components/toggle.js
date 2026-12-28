/* 列表里直接保存的开关（components/admin/toggle.blade.php）。失败时恢复原状态。 */
export default function (Alpine) {
    Alpine.data('adminToggle', ({ url, field, on }) => ({
        on,
        busy: false,

        async flip() {
            if (this.busy) {
                return;
            }

            const next = !this.on;
            this.on = next;
            this.busy = true;

            try {
                const data = await window.adminFetch(url, { method: 'PATCH', body: { field, value: next } });
                this.on = data.value;
            } catch (e) {
                this.on = !next;
                window.adminToast(e.message, 'error');
            } finally {
                this.busy = false;
            }
        },
    }));
}
