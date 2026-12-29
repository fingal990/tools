/* 调后台 JSON 接口：自动带 CSRF 令牌和 Accept 头，失败时抛出带中文提示的 Error。
 *
 *   const data = await adminFetch('/admin/products/1/toggle', { method: 'PATCH', body: { field: 'is_active', value: true } });
 *
 * body 是普通对象时按 JSON 发送；是 FormData 时原样发送（上传文件）。 */
function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

export async function adminFetch(url, options = {}) {
    const { body, headers = {}, ...rest } = options;
    const init = {
        credentials: 'same-origin',
        ...rest,
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
            ...headers,
        },
    };

    if (body instanceof FormData) {
        init.body = body;
    } else if (body !== undefined) {
        init.body = JSON.stringify(body);
        init.headers['Content-Type'] = 'application/json';
    }

    let response;

    try {
        response = await fetch(url, init);
    } catch (e) {
        throw new Error('网络异常，请检查网络后重试。');
    }

    const data = await response.json().catch(() => ({}));

    if (!response.ok) {
        const firstError = data.errors ? Object.values(data.errors).flat()[0] : null;
        const fallback = {
            403: '没有权限执行这个操作。',
            404: '内容不存在或已被删除。',
            419: '页面已过期，请刷新后重试。',
            413: '文件太大，无法上传。',
            429: '操作太频繁，请稍后再试。',
        }[response.status];
        const error = new Error(firstError || data.message || fallback || '操作失败，请稍后重试。');
        error.status = response.status;
        error.data = data;
        throw error;
    }

    return data;
}

window.adminFetch = adminFetch;
