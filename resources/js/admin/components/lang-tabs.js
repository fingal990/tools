/*
 * 编辑页内容卡片右上角的「English | 中文」切换（components/admin/form-section.blade.php 的 langs，前台开启中文时才有）。
 * 卡片的 data-lang-tab 决定显示哪个 x-admin.lang-pane（admin.css 隐藏另一个）。初始语言由服务器算好：
 * 有服务器返回的错误的语言先打开，都没有时打开 English。
 * 浏览器校验拦下提交（例如必填项没填）时，第一个出错的输入框如果在隐藏的语言里，就切过去，浏览器才能定位到它并显示提示。
 */
export default function (Alpine) {
    Alpine.data('adminLangTabs', (tab = 'en') => ({
        tab,
        // invalid 事件不冒泡：卡片上用 x-on:invalid.capture 监听。表单里每个出错的输入框都会触发一次，只处理第一个（浏览器定位的那个）。
        onInvalid(event) {
            const pane = event.target.closest('[data-lang-pane]');
            const first = event.target.form?.querySelector('input:invalid, select:invalid, textarea:invalid');

            if (pane && first === event.target) {
                this.tab = pane.dataset.langPane;
            }
        },
    }));
}
