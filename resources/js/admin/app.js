/* 后台脚本入口：Alpine + 通用工具（Toast、带 CSRF 的 fetch、侧栏折叠、确认弹窗）。 */
import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import sort from '@alpinejs/sort';

import './toast';
import './http';
import registerShell from './shell';
import registerConfirm from './confirm';

Alpine.plugin(collapse);
Alpine.plugin(sort);

registerShell(Alpine);
registerConfirm(Alpine);

// 各页面的 Alpine 组件在这里注册（文件里调用 Alpine.data）。
const modules = import.meta.glob('./components/*.js', { eager: true });
Object.values(modules).forEach((mod) => {
    if (typeof mod.default === 'function') {
        mod.default(Alpine);
    }
});

window.Alpine = Alpine;
Alpine.start();
