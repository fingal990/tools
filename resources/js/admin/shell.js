/* 后台外壳：侧栏折叠（桌面端存 localStorage，按 [ 键切换）、手机端抽屉、全屏。 */
const STORAGE_KEY = 'adm_sidebar_collapsed';

export function isTyping(event) {
    const tag = (event.target && event.target.tagName) || '';

    return ['INPUT', 'TEXTAREA', 'SELECT'].includes(tag) || Boolean(event.target && event.target.isContentEditable);
}

window.adminIsTyping = isTyping;

export default function registerShell(Alpine) {
    Alpine.data('adminShell', () => ({
        sidebarOpen: false,
        fullscreen: false,
        fullscreenSupported: Boolean(document.documentElement.requestFullscreen),

        init() {
            document.addEventListener('fullscreenchange', () => {
                this.fullscreen = Boolean(document.fullscreenElement);
            });

            window.addEventListener('keydown', (event) => {
                if (event.key === '[' && !isTyping(event) && !event.metaKey && !event.ctrlKey && !event.altKey) {
                    this.toggleSidebar();
                }

                if (event.key === 'Escape') {
                    this.sidebarOpen = false;
                }
            });
        },

        toggleSidebar() {
            const collapsed = document.documentElement.classList.toggle('adm-collapsed');

            try {
                localStorage.setItem(STORAGE_KEY, collapsed ? '1' : '0');
            } catch (e) {
                /* 隐私模式下无法保存，忽略 */
            }
        },

        toggleFullscreen() {
            if (document.fullscreenElement) {
                document.exitFullscreen();
            } else {
                document.documentElement.requestFullscreen().catch(() => {});
            }
        },
    }));

    // 侧栏里可折叠的菜单分组（高级设置）。展开状态存 localStorage；分组里有当前页时总是展开。
    Alpine.data('adminNavGroup', (key, active) => ({
        open: active || readFlag(`adm_nav_open_${key}`),

        toggle() {
            this.open = !this.open;
            writeFlag(`adm_nav_open_${key}`, this.open);
        },
    }));
}

function readFlag(name) {
    try {
        return localStorage.getItem(name) === '1';
    } catch (e) {
        return false;
    }
}

function writeFlag(name, value) {
    try {
        localStorage.setItem(name, value ? '1' : '0');
    } catch (e) {
        /* 隐私模式下无法保存，忽略 */
    }
}
