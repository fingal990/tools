/* ⌘K / Ctrl+K 命令面板：跳转到有权限的页面，输入 2 个字以上时搜索订单、报价单、询盘、商品、顾客。 */
export default function (Alpine) {
    Alpine.data('adminPalette', ({ items = [], searchUrl }) => ({
        items,
        searchUrl,
        open: false,
        q: '',
        results: [],
        loading: false,
        highlighted: 0,

        init() {
            window.addEventListener('keydown', (event) => {
                if ((event.metaKey || event.ctrlKey) && String(event.key).toLowerCase() === 'k') {
                    event.preventDefault();
                    this.show();
                }
            });

            this.$watch('q', () => {
                this.highlighted = 0;
                clearTimeout(this._timer);
                this._timer = setTimeout(() => this.search(), 250);
            });
        },

        show() {
            this.open = true;
            this.$nextTick(() => this.$refs.input && this.$refs.input.focus());
        },

        hide() {
            this.open = false;
            this.q = '';
            this.results = [];
        },

        get pages() {
            const q = this.q.trim().toLowerCase();

            return this.items.filter((item) => !q || `${item.label} ${item.group}`.toLowerCase().includes(q));
        },

        get entries() {
            return [...this.pages.map((item) => ({ ...item, sub: item.group, kind: 'page' })), ...this.results.map((r) => ({ ...r, kind: 'record' }))];
        },

        async search() {
            const q = this.q.trim();

            if (q.length < 2) {
                this.results = [];

                return;
            }

            this.loading = true;
            const current = q;

            try {
                const data = await window.adminFetch(`${this.searchUrl}?q=${encodeURIComponent(q)}`);

                if (current === this.q.trim()) {
                    this.results = data.results;
                }
            } catch (e) {
                this.results = [];
            } finally {
                this.loading = false;
            }
        },

        move(step) {
            const count = this.entries.length;

            if (count === 0) {
                return;
            }

            this.highlighted = (this.highlighted + step + count) % count;
            this.$nextTick(() => {
                const el = this.$refs.list && this.$refs.list.querySelector(`[data-index="${this.highlighted}"]`);
                el && el.scrollIntoView({ block: 'nearest' });
            });
        },

        go(entry) {
            entry = entry || this.entries[this.highlighted];

            if (entry) {
                window.location.href = entry.url;
            }
        },
    }));
}
