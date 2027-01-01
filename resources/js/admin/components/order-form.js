/* 后台开单的表单（admin/orders/form.blade.php）：<form x-data="adminOrderForm('order-form-state')">。
 * 初始内容是页面里 #order-form-state 的 JSON（App\Services\Orders\OrderDraft）：客户、收货地址、商品行、
 * 报价单的可选项目、运费和费用、订金，以及服务器返回的行错误（items.N.字段）和两个搜索接口。
 *
 * - 金额在输入框里是元，计算时换成分，避免小数误差；侧栏的合计、订金、尾款跟着输入实时变。保存时服务器重新算，这里只是显示。
 * - 订金：最后改的是比例就按比例重算金额，最后改的是金额就只重算比例（deposit_mode）。
 * - 加行、删行、选商品、选客户不会触发输入事件，所以手动发 combobox-change，让离开页面提醒（unsaved-guard.js）知道表单改过。 */
let keySeed = 0;

const cents = (value) => {
    const number = Number(String(value ?? '').replace(/,/g, '').trim());
    return Number.isFinite(number) ? Math.round(number * 100) : 0;
};

const dollars = (amount) => (amount / 100).toFixed(2);

const trimNumber = (text) => (text.includes('.') ? text.replace(/0+$/, '').replace(/\.$/, '') : text);

const line = (data) => ({
    product_id: null,
    product_variant_id: null,
    name: '',
    sku: '',
    variant_name: null,
    unit_price: '0.00',
    quantity: 1,
    note: '',
    tracks_stock: null,
    stock: null,
    ...data,
    _key: ++keySeed,
});

export default function (Alpine) {
    Alpine.data('adminOrderForm', (stateId) => {
        const element = document.getElementById(stateId);
        const state = element ? JSON.parse(element.textContent || '{}') : {};
        // 和后台其他地方的 Money::format 一样按中文格式显示（US$1,234.00）。不放进 Alpine 的数据里（会被包成 Proxy）
        const formatter = new Intl.NumberFormat('zh-CN', { style: 'currency', currency: state.currency || 'USD' });

        return {
            customer: state.customer || { email: '', name: '', company: '', phone: '' },
            address: state.address || {},
            items: (state.items || []).map(line),
            optional: (state.optional || []).map((option) => ({ ...option, added: false, _key: ++keySeed })),
            shipping_method_name: state.shipping_method_name || '',
            shipping_total: state.shipping_total ?? '0.00',
            discount_total: state.discount_total ?? '0.00',
            tax_total: state.tax_total ?? '0.00',
            deposit_percent: state.deposit_percent ?? '30',
            deposit_amount: state.deposit_amount ?? '',
            deposit_mode: state.deposit_mode || 'percent',
            payment_terms: state.payment_terms || '',
            errors: state.errors || {},
            urls: state.urls || {},
            productQuery: '',
            productResults: [],
            productLoading: false,
            productOpen: false,
            customerQuery: '',
            customerResults: [],
            customerLoading: false,
            customerOpen: false,
            pickedCustomer: null,

            init() {
                this.$watch('productQuery', () => this.debounce('product', () => this.searchProducts()));
                this.$watch('customerQuery', () => this.debounce('customer', () => this.searchCustomers()));
                this.$watch('total', () => this.syncDeposit());
                if (this.deposit_mode === 'percent') {
                    this.syncDeposit();
                }
            },

            field(index, key) {
                return `items[${index}][${key}]`;
            },
            error(index, key) {
                return this.errors[`items.${index}.${key}`] || '';
            },

            lineTotal(row) {
                return cents(row.unit_price) * (parseInt(row.quantity, 10) || 0);
            },
            get subtotal() {
                return this.items.reduce((sum, row) => sum + this.lineTotal(row), 0);
            },
            get shipping() {
                return cents(this.shipping_total);
            },
            get discount() {
                return cents(this.discount_total);
            },
            get tax() {
                return cents(this.tax_total);
            },
            get total() {
                return this.subtotal - this.discount + this.shipping + this.tax;
            },
            get deposit() {
                return cents(this.deposit_amount);
            },
            // 订金为 0 或不小于总额时一次付清，和服务器的规则一样（AdminOrderData::depositAmount）
            get hasDeposit() {
                return this.deposit > 0 && this.deposit < this.total;
            },
            get percentLabel() {
                return `${trimNumber((this.total > 0 ? (this.deposit / this.total) * 100 : 0).toFixed(1))}%`;
            },

            setPercent(value) {
                this.deposit_percent = value;
                this.deposit_mode = 'percent';
                this.syncDeposit();
            },
            setAmount(value) {
                this.deposit_amount = value;
                this.deposit_mode = 'amount';
                this.syncDeposit();
            },
            syncDeposit() {
                if (this.deposit_mode === 'percent') {
                    const percent = Number(this.deposit_percent) || 0;
                    this.deposit_amount = dollars(Math.round((Math.max(this.total, 0) * percent) / 100));
                } else {
                    this.deposit_percent = this.total > 0 ? trimNumber(((this.deposit / this.total) * 100).toFixed(2)) : '0';
                }
            },

            format(amount) {
                return (amount < 0 ? '−' : '') + formatter.format(Math.abs(amount) / 100);
            },
            stockText(row) {
                if (!row.product_id) {
                    return '自定义行，不扣库存';
                }
                if (!row.tracks_stock) {
                    return '按订单生产，不扣库存';
                }
                return this.overStock(row) ? `库存只有 ${row.stock} 件` : `现货，库存 ${row.stock} 件`;
            },
            // 同一个商品（规格）分在几行时，合起来和库存比
            overStock(row) {
                if (!row.product_id || !row.tracks_stock || row.stock === null) {
                    return false;
                }
                const same = this.items.filter((other) => other.product_id === row.product_id && (other.product_variant_id || null) === (row.product_variant_id || null));
                return same.reduce((sum, other) => sum + (parseInt(other.quantity, 10) || 0), 0) > row.stock;
            },

            addProduct(result) {
                this.items.push(line({
                    product_id: result.product_id,
                    product_variant_id: result.product_variant_id,
                    name: result.name,
                    sku: result.sku,
                    variant_name: result.variant_name,
                    unit_price: result.unit_price,
                    tracks_stock: result.tracks_stock,
                    stock: result.stock,
                }));
                this.productQuery = '';
                this.productResults = [];
                this.productOpen = false;
                this.changed();
                this.focusLast('quantity');
            },
            addCustom() {
                this.items.push(line({}));
                this.changed();
                this.focusLast('name');
            },
            addOptional(option) {
                this.items.push(line({ name: option.name, sku: option.sku || '', unit_price: option.unit_price || '0.00', quantity: option.quantity || 1, note: option.note || '' }));
                option.added = true;
                this.changed();
                this.focusLast('unit_price');
            },
            removeLine(index) {
                this.items.splice(index, 1);
                this.changed();
            },

            pickCustomer(result) {
                this.customer = { email: result.email, name: result.name, company: result.company || '', phone: result.phone || '' };
                const empty = !this.address.line1 && !this.address.city;
                if (result.address && empty) {
                    this.address = { ...this.address, ...result.address };
                } else {
                    const [first, ...rest] = String(result.name || '').trim().split(/\s+/);
                    this.address.first_name ||= first || '';
                    this.address.last_name ||= rest.join(' ');
                    this.address.company ||= result.company || '';
                    this.address.phone ||= result.phone || '';
                    this.address.country_code ||= result.country_code || '';
                }
                this.pickedCustomer = result;
                this.customerQuery = '';
                this.customerResults = [];
                this.customerOpen = false;
                this.changed();
            },

            async searchProducts() {
                this.productResults = await this.search(this.urls.products, 'productQuery', 'productLoading', this.productResults);
            },
            async searchCustomers() {
                this.customerResults = await this.search(this.urls.customers, 'customerQuery', 'customerLoading', this.customerResults);
            },
            async search(url, queryKey, loadingKey, current) {
                const q = this[queryKey].trim();
                if (q.length < 2 || !url) {
                    return [];
                }
                this[loadingKey] = true;
                try {
                    const data = await window.adminFetch(`${url}?q=${encodeURIComponent(q)}`);
                    // 结果回来时搜索词已经变了：保留当前结果，等新的请求
                    return q === this[queryKey].trim() ? data.results : current;
                } catch (e) {
                    window.adminToast?.(e.message, 'error');
                    return [];
                } finally {
                    this[loadingKey] = false;
                }
            },
            debounce(name, callback) {
                this._timers = this._timers || {};
                clearTimeout(this._timers[name]);
                this._timers[name] = setTimeout(callback, 250);
            },

            // 行的序号变了，服务器返回的行错误对不上了；同时告诉离开页面提醒表单改过
            changed() {
                this.errors = {};
                this.$root.dispatchEvent(new CustomEvent('combobox-change', { bubbles: true }));
            },
            // $root 先取出来：点的是搜索结果时，那一项在 $nextTick 之前已经从页面上移除，之后再取会是 undefined
            focusLast(key) {
                const root = this.$root;
                this.$nextTick(() => {
                    const rows = root.querySelectorAll('[data-order-line]');
                    const input = rows[rows.length - 1]?.querySelector(`[name$="[${key}]"]`);
                    input && input.focus();
                });
            },
        };
    });
}
