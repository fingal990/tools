/* 询盘和报价单详情页的「回复客户」（components/admin/customer-reply.blade.php）。
 *
 * - 选模板：主题和正文换成模板的内容（服务器已经换好占位符）。正文是自己写的（不是刚才选的模板）时先确认。
 * - 「发送」：模板里方括号的待填内容（例如「[unit price and total]」）还原样留在主题或正文里时先确认，免得原样发给客户。
 * - 发信服务器没配好时：「复制内容」复制正文（复制不了就选中正文，让管理员按 ⌘C）；「用我的邮箱打开」是 mailto 链接，
 *   整个链接超过 MAILTO_LIMIT 个字符时截短正文（有的邮件程序打不开太长的链接），页面上提示先复制完整正文；
 *   「我已回复」确认后用 channel=external 提交同一个表单（只记录，不发邮件）。 */
import { copyText } from './copy';

const MAILTO_LIMIT = 1800;

const encode = (text) => encodeURIComponent(text.replace(/\r?\n/g, '\r\n'));

export default function (Alpine) {
    Alpine.data('adminCustomerReply', ({ templates, subject, body, email }) => ({
        templates,
        templateId: '',
        subject,
        body,
        email,
        // 最近一次从模板填进来的正文：没改过就可以直接换成别的模板
        templateBody: '',
        submitting: false,
        // 待填内容已确认过照样发送（send() 再次提交表单时不再问）
        blanksConfirmed: false,

        async pick() {
            const template = this.templates.find((item) => String(item.id) === this.templateId);
            if (!template) {
                return;
            }
            const typed = this.body.trim() !== '' && this.body !== this.templateBody;
            if (typed && !(await this.$store.confirm.ask({
                title: '换成模板',
                message: `正文会换成「${template.name}」的内容，刚才写的正文不保留。`,
                confirmText: '换成模板',
            }))) {
                const current = this.templates.find((item) => item.body === this.templateBody);
                this.templateId = current ? String(current.id) : '';
                return;
            }
            this.subject = template.subject;
            this.body = template.body;
            this.templateBody = template.body;
        },

        mailtoParts() {
            const head = `mailto:${this.email}?subject=${encode(this.subject)}&body=`;
            const full = encode(this.body);
            if (head.length + full.length <= MAILTO_LIMIT) {
                return { href: head + full, truncated: false };
            }
            // 按字（不是按 UTF-16 单元）截，表情符号不会被截成半个
            const chars = Array.from(this.body);
            let low = 0;
            let high = chars.length;
            while (low < high) {
                const mid = Math.ceil((low + high) / 2);
                if (head.length + encode(chars.slice(0, mid).join('') + ' …').length <= MAILTO_LIMIT) {
                    low = mid;
                } else {
                    high = mid - 1;
                }
            }
            return { href: head + encode(chars.slice(0, low).join('') + ' …'), truncated: true };
        },

        // 所选模板里、还原样留在主题或正文里的方括号待填内容
        unfilledBlanks() {
            const template = this.templates.find((item) => String(item.id) === this.templateId);
            const blanks = `${template?.subject ?? ''}\n${template?.body ?? ''}`.match(/\[[^\]\n]+\]/g) ?? [];
            return [...new Set(blanks)].filter((blank) => `${this.subject}\n${this.body}`.includes(blank));
        },

        async send(event) {
            const blanks = this.$refs.channel.value === 'email' ? this.unfilledBlanks() : [];
            if (blanks.length > 0 && !this.blanksConfirmed) {
                event.preventDefault();
                const ok = await this.$store.confirm.ask({
                    title: '还有内容没填',
                    message: `主题或正文里还有模板的待填内容没改：${blanks.slice(0, 3).join('、')}${blanks.length > 3 ? ` 等 ${blanks.length} 处` : ''}。客户会原样看到方括号里的字，确定就这样发送吗？`,
                    confirmText: '照样发送',
                });
                if (ok) {
                    this.blanksConfirmed = true;
                    this.$refs.form.requestSubmit();
                }
                return;
            }
            this.submitting = true;
        },

        get mailto() {
            return this.mailtoParts().href;
        },

        get truncated() {
            return this.mailtoParts().truncated;
        },

        async copy() {
            if (this.body.trim() === '') {
                window.adminToast?.('正文还是空的。', 'error');
                return;
            }
            if (await copyText(this.body)) {
                window.adminToast?.('已复制正文，可以粘贴到你的邮件里。');
                return;
            }
            const field = this.$refs.body;
            field.focus();
            field.select();
            window.adminToast?.('浏览器不让自动复制。正文已经选中，请按 ⌘C（Windows 按 Ctrl+C）复制。', 'error');
        },

        async markReplied() {
            const form = this.$refs.form;
            if (!form.reportValidity()) {
                return;
            }
            const ok = await this.$store.confirm.ask({
                title: '我已回复',
                message: `确定已经在系统外（自己的邮箱、电话或 WhatsApp）回复 ${this.email} 了吗？上面的主题和正文会作为回复内容记在跟进记录里，不能撤销。`,
                confirmText: '我已回复',
            });
            if (!ok) {
                return;
            }
            this.$refs.channel.value = 'external';
            form.requestSubmit();
        },
    }));
}
