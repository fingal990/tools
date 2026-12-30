/*
 * 仪表盘的开店清单（admin/dashboard.blade.php）。「暂时隐藏」只记在这个浏览器（localStorage）。
 * 隐藏时 <html> 带 adm-setup-hidden：仪表盘 <head> 里的内联脚本在页面显示前就加上，刷新时清单不会闪一下；
 * 清单卡片和横幅里的「开店清单 X/N」按钮用 setup-hidden: 变体切换显示。
 */
const STORAGE_KEY = 'adm_setup_hidden';

export default function (Alpine) {
    Alpine.data('adminSetupChecklist', () => ({
        hide() {
            setHidden(true);
            document.getElementById('setup-checklist-show')?.focus();
        },

        show() {
            setHidden(false);
            document.getElementById('setup-checklist')?.focus();
        },
    }));
}

function setHidden(hidden) {
    document.documentElement.classList.toggle('adm-setup-hidden', hidden);

    try {
        localStorage.setItem(STORAGE_KEY, hidden ? '1' : '0');
    } catch (e) {
        /* 隐私模式下无法保存，只在这次打开的页面里隐藏 */
    }
}
