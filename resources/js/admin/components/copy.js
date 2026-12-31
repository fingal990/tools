/* 复制到剪贴板：@click="$copy('ISR-P4.81', '已复制 SKU')"。Clipboard API 不可用或被拒绝时（非 HTTPS、浏览器权限）用隐藏输入框兜底。
 * 别的组件可以 import { copyText } from './copy'（返回是否复制成功，不弹提示）。 */
function legacyCopy(text) {
    const input = document.createElement('textarea');
    input.value = text;
    input.setAttribute('readonly', '');
    input.style.position = 'fixed';
    input.style.top = '0';
    input.style.opacity = '0';
    document.body.appendChild(input);
    input.select();
    let ok = false;
    try {
        ok = document.execCommand('copy');
    } finally {
        input.remove();
    }
    return ok;
}

export async function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) {
        try {
            await navigator.clipboard.writeText(text);
            return true;
        } catch (e) {
            // 继续用兜底方式
        }
    }
    return legacyCopy(text);
}

export default function (Alpine) {
    Alpine.magic('copy', () => async (text, message = '已复制') => {
        const value = String(text);
        if (await copyText(value)) {
            window.adminToast?.(`${message}：${value}`);
        } else {
            window.adminToast?.('复制失败，请手动选中复制。', 'error');
        }
    });
}
