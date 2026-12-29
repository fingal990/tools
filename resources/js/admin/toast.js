/* 右上角消息提示：window.adminToast('已保存', 'success')。type: success | error | warning | info */
const COLORS = {
    success: 'bg-emerald-600',
    error: 'bg-rose-600',
    warning: 'bg-amber-500',
    info: 'bg-slate-900',
};

const ICONS = { success: '✓', error: '!', warning: '!', info: 'i' };

export function toast(message, type = 'info', ms = 3600) {
    const box = document.getElementById('adm-toasts');

    if (!box || !message) {
        return;
    }

    const el = document.createElement('div');
    el.className = `pointer-events-auto flex max-w-sm items-start gap-3 whitespace-pre-line rounded-xl px-4 py-3 text-[13px] font-semibold text-white shadow-2xl transition-all duration-300 ${COLORS[type] || COLORS.info}`;
    el.style.opacity = '0';
    el.style.transform = 'translateX(16px)';
    el.setAttribute('role', type === 'error' ? 'alert' : 'status');

    const icon = document.createElement('span');
    icon.className = 'flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-white/25 text-[11px] font-extrabold';
    icon.textContent = ICONS[type] || ICONS.info;

    const text = document.createElement('span');
    text.textContent = message;

    el.append(icon, text);
    box.appendChild(el);

    requestAnimationFrame(() => {
        el.style.opacity = '1';
        el.style.transform = 'none';
    });

    // 警告和错误多停留一会儿，方便看清楚内容
    const duration = type === 'error' || type === 'warning' ? Math.max(ms, 7000) : ms;

    setTimeout(() => {
        el.style.opacity = '0';
        el.style.transform = 'translateX(16px)';
        setTimeout(() => el.remove(), 300);
    }, duration);
}

window.adminToast = toast;

// 服务端 session 提示（layouts/admin 里输出到 window.__admFlash）
document.addEventListener('DOMContentLoaded', () => {
    (window.__admFlash || []).forEach(([type, message]) => toast(message, type));
});
