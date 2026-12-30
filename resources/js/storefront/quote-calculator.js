/* Online quote calculator (storefront/quote/create.blade.php).
 * Sends the form to /quote/calculate as the customer types and shows the returned result.
 * Without JavaScript the form still works: "Generate quotation" posts it normally. */
export default function (Alpine) {
    Alpine.data('quoteCalculator', ({ url, mode = 'size', unit = 'm' }) => ({
        url,
        mode,
        unit,
        loading: false,
        error: '',
        timer: null,
        requestId: 0,

        init() {
            this.$nextTick(() => this.refresh());
        },

        schedule() {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.refresh(), 350);
        },

        async refresh() {
            const form = this.$refs.form;

            if (!form.checkValidity()) {
                return;
            }

            const id = ++this.requestId;
            this.loading = true;
            this.error = '';

            try {
                const response = await fetch(this.url, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body: new FormData(form),
                });
                const data = await response.json().catch(() => ({}));

                if (id !== this.requestId) {
                    return;
                }

                if (!response.ok) {
                    const errors = data.errors ? Object.values(data.errors).flat() : [];
                    this.error = errors[0] || data.message || 'Could not calculate the quotation. Please check the values.';

                    return;
                }

                this.$refs.result.innerHTML = data.html;
            } catch (e) {
                if (id === this.requestId) {
                    this.error = 'Network error. Please try again.';
                }
            } finally {
                if (id === this.requestId) {
                    this.loading = false;
                }
            }
        },
    }));
}
