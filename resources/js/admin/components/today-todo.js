/*
 * 仪表盘「今日待办」的「我的 / 全部」切换（admin/partials/today-todo.blade.php）。两份列表都由服务器渲染好，这里只换显示，不再请求服务器。
 * 选过的范围按管理员记在这个浏览器（localStorage）。显示「全部」时 <html> 带 adm-todo-all：仪表盘 <head> 里的内联脚本在页面显示前就加上，
 * 刷新时不会先闪一下另一份列表；卡片里用 todo-all: 变体切换显示。
 */
export default function (Alpine) {
    Alpine.data('adminTodoScope', (storageKey) => ({
        scope: document.documentElement.classList.contains('adm-todo-all') ? 'all' : 'mine',

        set(scope) {
            this.scope = scope;
            document.documentElement.classList.toggle('adm-todo-all', scope === 'all');
            try {
                localStorage.setItem(storageKey, scope);
            } catch (e) {
                /* 隐私模式下无法保存，只在这次打开的页面里切换 */
            }
        },
    }));
}
