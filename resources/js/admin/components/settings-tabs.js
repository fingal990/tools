/*
 * 店铺设置的标签页（admin/settings/edit.blade.php）。所有标签在同一个表单里，切换只是显示/隐藏；
 * 当前标签写进网址 ?tab=，刷新或保存后回到同一个标签。左右方向键在标签之间切换。
 */
export default function (Alpine) {
    Alpine.data('adminSettingsTabs', ({ tab, tabs }) => ({
        tab,
        tabs,
        select(key, focus = false) {
            this.tab = key;
            const url = new URL(window.location.href);
            url.searchParams.set('tab', key);
            window.history.replaceState(null, '', url);
            if (focus) {
                this.$nextTick(() => document.getElementById(`settings-tab-${key}`)?.focus());
            }
        },
        move(step) {
            const index = this.tabs.indexOf(this.tab);
            const next = this.tabs[(index + step + this.tabs.length) % this.tabs.length];
            this.select(next, true);
        },
    }));
}
