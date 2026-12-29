/*
 * 访问统计：页面打开并且在前台显示时，每分钟告诉服务器「访客还在」（只更新在线状态，不算浏览量）。
 * 最多 30 分钟；页面在后台标签页时不发送，切回来时补发一次。
 * 地址和 CSRF 令牌在 <body data-stats-ping data-stats-token>。
 */
const INTERVAL = 60 * 1000;
const MAX_DURATION = 30 * 60 * 1000;

export default function () {
    const { statsPing: url, statsToken: token } = document.body?.dataset ?? {};

    if (!url || !token || typeof fetch !== 'function') {
        return;
    }

    const started = Date.now();
    let last = started;
    let timer = null;

    const ping = () => {
        if (document.visibilityState !== 'visible') {
            return;
        }
        if (Date.now() - started > MAX_DURATION) {
            clearInterval(timer);
            return;
        }
        last = Date.now();
        fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            keepalive: true,
            headers: { 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
        }).catch(() => {});
    };

    timer = setInterval(ping, INTERVAL);

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible' && Date.now() - last >= INTERVAL) {
            ping();
        }
    });
}
