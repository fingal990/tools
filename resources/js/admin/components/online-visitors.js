/*
 * 访问统计：在线访客每 30 秒刷新一次（页面在后台时不刷新）。
 * <div x-data="adminOnlineVisitors({ url, count, visitors })">
 */
export default function (Alpine) {
    Alpine.data('adminOnlineVisitors', ({ url, count = 0, visitors = [] }) => {
        let timer = null;

        return {
            count,
            visitors,
            loading: false,
            init() {
                timer = setInterval(() => this.refresh(), 30000);
            },
            async refresh() {
                if (document.hidden || this.loading) {
                    return;
                }
                this.loading = true;
                try {
                    const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    if (response.ok) {
                        const data = await response.json();
                        this.count = data.count;
                        this.visitors = data.visitors;
                    }
                } catch {
                    // 网络中断时保留上一次的数字
                } finally {
                    this.loading = false;
                }
            },
            destroy() {
                clearInterval(timer);
            },
        };
    });
}
