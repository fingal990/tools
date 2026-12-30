/* 全屏 Studio 编辑页（components/admin/studio.blade.php）：章节导航与滚动高亮、完成度清单、
 * 未保存提示、⌘S 保存、Esc 关闭。
 *
 * checks: [{ label, section, fields: ['name_zh', 'images[]'], all?: true }] —— 任一字段有值即算完成（all 时要全部有值）。 */
import { isTyping } from '../shell';

export default function (Alpine) {
    Alpine.data('adminStudio', ({ sections = [], checks = [], closeUrl, formId, readonly = false }) => ({
        sections,
        checks,
        closeUrl,
        formId,
        readonly,
        active: sections[0]?.id ?? null,
        dirty: false,
        saving: false,
        done: {},

        init() {
            const form = this.form();

            if (!form) {
                return;
            }

            const markDirty = () => {
                if (this.readonly) {
                    return;
                }

                this.dirty = true;
                this.$nextTick(() => this.evaluate());
            };

            form.addEventListener('input', markDirty);
            form.addEventListener('change', markDirty);
            // 下拉框、图片选择器、规格行这些 Alpine 组件不一定触发 input 事件
            ['combobox-change', 'media-changed'].forEach((name) => form.addEventListener(name, () => setTimeout(markDirty, 0)));
            form.addEventListener('submit', () => {
                this.dirty = false;
                this.saving = true;
            });

            window.addEventListener('beforeunload', (event) => {
                if (this.dirty) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            });

            window.addEventListener('keydown', (event) => {
                if ((event.metaKey || event.ctrlKey) && String(event.key).toLowerCase() === 's') {
                    event.preventDefault();
                    this.save();
                }

                if (event.key === 'Escape' && !isTyping(event) && !document.querySelector('[role=dialog]:not([style*="display: none"])')) {
                    this.close();
                }
            });

            // 富文本编辑器加载完、选择器初始化后再算一次
            setTimeout(() => this.evaluate(), 300);
            this.evaluate();
        },

        form() {
            return document.getElementById(this.formId);
        },

        values(name) {
            const form = this.form();

            if (!form) {
                return [];
            }

            // "variants[*][quantity]" 匹配每一行的同名字段
            const [prefix, suffix] = name.split('*');
            const selector = name.includes('*') ? `[name^="${prefix}"][name$="${suffix}"]` : `[name="${name}"]`;

            return Array.from(form.querySelectorAll(selector)).filter((el) => !el.disabled && (el.type !== 'checkbox' || el.checked));
        },

        filled(name) {
            return this.values(name).some((el) => String(el.value ?? '').replace(/<[^>]*>/g, '').trim() !== '' && el.value !== '0');
        },

        evaluate() {
            const done = {};

            this.checks.forEach((check, index) => {
                // all: true 时每个字段都要有值（例如点间距和箱体宽高）
                done[index] = check.all ? check.fields.every((name) => this.filled(name)) : check.fields.some((name) => this.filled(name));
            });

            this.done = done;
        },

        get progress() {
            if (this.checks.length === 0) {
                return 100;
            }

            const passed = Object.values(this.done).filter(Boolean).length;

            return Math.round((passed / this.checks.length) * 100);
        },

        sectionDone(id) {
            const related = this.checks.map((c, i) => [c, i]).filter(([c]) => c.section === id);

            return related.length > 0 && related.every(([, i]) => this.done[i]);
        },

        scrollTo(id) {
            const el = document.getElementById(id);
            el && el.scrollIntoView({ behavior: 'smooth', block: 'start' });
            this.active = id;
        },

        onScroll(event) {
            const container = event.target;
            const position = container.scrollTop + 120;

            for (let i = this.sections.length - 1; i >= 0; i--) {
                const el = document.getElementById(this.sections[i].id);

                if (el && el.offsetTop <= position) {
                    this.active = this.sections[i].id;

                    return;
                }
            }
        },

        save() {
            const form = this.form();

            if (form && !this.saving && !this.readonly) {
                form.requestSubmit();
            }
        },

        async close() {
            if (this.dirty) {
                const leave = await Alpine.store('confirm').ask({
                    title: '有未保存的修改',
                    message: '离开后这些修改会丢失。',
                    confirmText: '不保存，离开',
                    danger: true,
                });

                if (!leave) {
                    return;
                }

                this.dirty = false;
            }

            window.location.href = this.closeUrl;
        },
    }));
}
