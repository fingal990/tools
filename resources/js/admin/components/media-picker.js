/* 表单里的图片选择字段（components/admin/media-picker.blade.php）。
 * 打开弹窗里的媒体库选择文件；可拖动调整顺序（多选时第一张是主图）。 */
export default function (Alpine) {
    Alpine.data('adminMediaPicker', ({ id, items = [], multiple = false, max = null }) => ({
        id,
        items,
        multiple,
        max,
        open: false,
        dragging: null,

        openPicker() {
            this.open = true;
            this.$nextTick(() => window.dispatchEvent(new CustomEvent('media-picker-open', { detail: this.id })));
        },

        receive(event) {
            if (event.detail.field !== this.id) {
                return;
            }

            const files = event.detail.files.map((f) => ({ path: f.path, url: f.url, name: f.name, is_image: f.is_image, alt: '' }));

            if (!this.multiple) {
                this.items = files.slice(0, 1);
            } else {
                let skipped = 0;

                files.forEach((file) => {
                    if (this.items.some((item) => item.path === file.path)) {
                        return;
                    }

                    if (this.max !== null && this.items.length >= this.max) {
                        skipped++;

                        return;
                    }

                    this.items.push(file);
                });

                if (skipped) {
                    window.adminToast(`最多 ${this.max} 个文件，${skipped} 个没有加入。`, 'warning');
                }
            }

            this.open = false;
            this.$dispatch('media-changed', { field: this.id, items: this.items });
        },

        remove(index) {
            this.items.splice(index, 1);
            this.$dispatch('media-changed', { field: this.id, items: this.items });
        },

        move(from, to) {
            if (to < 0 || to >= this.items.length) {
                return;
            }

            const [item] = this.items.splice(from, 1);
            this.items.splice(to, 0, item);
            this.$dispatch('media-changed', { field: this.id, items: this.items });
        },

        drop(index) {
            if (this.dragging !== null) {
                this.move(this.dragging, index);
            }

            this.dragging = null;
        },
    }));
}
