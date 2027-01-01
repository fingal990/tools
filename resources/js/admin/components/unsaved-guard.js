/* 离开页面提醒：<form x-unsaved-guard="false">。表单改过、还没保存时，关闭标签页、刷新或离开这一页之前，
 * 浏览器先弹出它自带的确认框（后台的菜单链接和 ⌘K 都是整页跳转，所以不用另外拦截链接）。
 * x-admin.edit-page 和店铺设置的表单带着它；商品编辑页（studio.js）、分类树、导航菜单有自己的提醒。
 *
 * - 只算这个表单自己的字段：event.target.form 是它（放在表单里，或者用 form="…" 关联到它），并且有 name。
 *   表单里用 form= 关联到别的表单的输入框（测试邮件的收件人）、下拉框里的搜索框不算。
 * - 下拉框（combobox）和图片选择器改了值不触发 input，所以也听它们的 combobox-change / media-changed。
 * - 提交这个表单不提醒；点表单里用 form= 关联到其他表单的按钮（删除、发送测试邮件）也不提醒。
 * - 表达式为 true 时页面打开就算改过：保存失败回到这一页时，表单里是还没保存的内容。
 * - 只读页面不要加。 */
export default function (Alpine) {
    Alpine.directive('unsaved-guard', (form, { expression }, { evaluate, cleanup }) => {
        let dirty = expression ? Boolean(evaluate(expression)) : false;

        const onEdit = (event) => {
            if (event.target?.form === form && event.target.name) {
                dirty = true;
            }
        };
        const onWidgetChange = () => {
            dirty = true;
        };
        // 听 document：表单自己的 submit 监听（x-confirm 先拦住、确认后再提交）已经执行完，取消了的提交不算
        const onSubmit = (event) => {
            if (!event.defaultPrevented && (event.target === form || form.contains(event.submitter))) {
                dirty = false;
            }
        };
        const onBeforeUnload = (event) => {
            if (dirty) {
                event.preventDefault();
                event.returnValue = '';
            }
        };

        // 捕获阶段：用 form= 关联、放在表单外面的字段，事件不经过表单
        document.addEventListener('input', onEdit, true);
        document.addEventListener('change', onEdit, true);
        form.addEventListener('combobox-change', onWidgetChange);
        form.addEventListener('media-changed', onWidgetChange);
        document.addEventListener('submit', onSubmit);
        window.addEventListener('beforeunload', onBeforeUnload);

        cleanup(() => {
            document.removeEventListener('input', onEdit, true);
            document.removeEventListener('change', onEdit, true);
            form.removeEventListener('combobox-change', onWidgetChange);
            form.removeEventListener('media-changed', onWidgetChange);
            document.removeEventListener('submit', onSubmit);
            window.removeEventListener('beforeunload', onBeforeUnload);
        });
    });
}
