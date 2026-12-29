/* 确认弹窗：替代浏览器自带的 confirm()。
 *
 *   const ok = await $store.confirm.ask({ title: '删除商品', message: '删除后无法恢复。', confirmText: '删除', danger: true });
 *
 * 表单上可以直接写：<form method="POST" x-data x-confirm="{ title: '删除商品', danger: true }"> 提交前会先确认。
 * 弹窗本身在 components/admin/confirm-dialog.blade.php（布局里只放一个）。 */
export default function registerConfirm(Alpine) {
    Alpine.store('confirm', {
        open: false,
        title: '',
        message: '',
        confirmText: '确定',
        cancelText: '取消',
        danger: false,
        resolver: null,

        ask(options = {}) {
            this.title = options.title || '确认操作';
            this.message = options.message || '';
            this.confirmText = options.confirmText || (options.danger ? '删除' : '确定');
            this.cancelText = options.cancelText || '取消';
            this.danger = Boolean(options.danger);
            this.open = true;

            return new Promise((resolve) => {
                this.resolver = resolve;
            });
        },

        close(result) {
            this.open = false;

            if (this.resolver) {
                this.resolver(result);
                this.resolver = null;
            }
        },
    });

    Alpine.directive('confirm', (el, { expression }, { evaluate }) => {
        el.addEventListener('submit', async (event) => {
            // 已确认过，或者点的是不需要确认的按钮（例如批量栏里的"通过"）
            if (el.dataset.confirmed === '1' || event.submitter?.hasAttribute('data-skip-confirm')) {
                return;
            }

            event.preventDefault();
            const options = expression ? evaluate(expression) : {};

            if (await Alpine.store('confirm').ask(options)) {
                el.dataset.confirmed = '1';
                el.requestSubmit ? el.requestSubmit(event.submitter || undefined) : el.submit();
                delete el.dataset.confirmed;
            }
        });
    });
}
