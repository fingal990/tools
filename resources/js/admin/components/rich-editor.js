/* 富文本编辑器（TipTap），components/admin/rich-editor.blade.php。
 * 内容同步到隐藏的 textarea，表单正常提交。粘贴或拖入的图片上传到文件管理器的 "Editor uploads" 文件夹；
 * 也可以从文件管理器里选图插入。前台显示前会再过滤一次 HTML。 */
// TipTap 体积较大，只在页面上有编辑器时才加载
const loadTipTap = () => Promise.all([
    import('@tiptap/core'),
    import('@tiptap/starter-kit'),
    import('@tiptap/extension-image'),
    import('@tiptap/extension-placeholder'),
]);

const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif'];

export default function (Alpine) {
    Alpine.data('adminRichEditor', ({ uploadUrl, pickerId, placeholder = '', canUpload = true }) => {
        // 编辑器实例不放进 Alpine 的响应式数据里（Proxy 会破坏 ProseMirror）
        let editor = null;

        return {
            pickerId,
            open: false,
            source: false,
            // 放在 disabled 的 fieldset 里（只读编辑页）时不能编辑
            readonly: false,
            uploading: 0,
            state: {},
            html: '',

            async init() {
                const textarea = this.$refs.input;
                this.html = textarea.value;
                this.readonly = Boolean(this.$el.closest('fieldset:disabled'));

                const [{ Editor }, { default: StarterKit }, { default: Image }, { default: Placeholder }] = await loadTipTap();

                editor = new Editor({
                    element: this.$refs.editor,
                    content: textarea.value,
                    editable: !this.readonly,
                    extensions: [
                        StarterKit.configure({
                            heading: { levels: [2, 3, 4] },
                            link: { openOnClick: false, autolink: true, HTMLAttributes: { rel: 'noopener noreferrer', target: null } },
                        }),
                        Image.configure({ inline: false }),
                        Placeholder.configure({ placeholder }),
                    ],
                    editorProps: {
                        attributes: { class: 'adm-prose' },
                        handlePaste: (view, event) => this.handleFiles(event.clipboardData?.files),
                        handleDrop: (view, event) => this.handleFiles(event.dataTransfer?.files),
                    },
                    onUpdate: ({ editor: e }) => this.sync(e.isEmpty ? '' : e.getHTML()),
                    onTransaction: () => this.refreshState(),
                });

                this.refreshState();
            },

            destroy() {
                editor && editor.destroy();
            },

            sync(html) {
                this.html = html;
                this.$refs.input.value = html;
                this.$refs.input.dispatchEvent(new Event('input', { bubbles: true }));
            },

            refreshState() {
                if (!editor) {
                    return;
                }

                this.state = {
                    bold: editor.isActive('bold'),
                    italic: editor.isActive('italic'),
                    underline: editor.isActive('underline'),
                    strike: editor.isActive('strike'),
                    h2: editor.isActive('heading', { level: 2 }),
                    h3: editor.isActive('heading', { level: 3 }),
                    bulletList: editor.isActive('bulletList'),
                    orderedList: editor.isActive('orderedList'),
                    blockquote: editor.isActive('blockquote'),
                    link: editor.isActive('link'),
                    image: editor.isActive('image'),
                    canUndo: editor.can().undo(),
                    canRedo: editor.can().redo(),
                };
            },

            run(command, ...args) {
                if (!editor) {
                    return;
                }

                const chain = editor.chain().focus();
                chain[command](...args).run();
            },

            setLink() {
                const previous = editor.getAttributes('link').href || '';
                const url = window.prompt('链接地址（留空取消链接）', previous);

                if (url === null) {
                    return;
                }

                if (url.trim() === '') {
                    editor.chain().focus().extendMarkRange('link').unsetLink().run();

                    return;
                }

                if (!/^(https?:\/\/|mailto:|\/|#)/i.test(url.trim())) {
                    window.adminToast('请输入以 http://、https://、mailto: 或 / 开头的链接。', 'warning');

                    return;
                }

                editor.chain().focus().extendMarkRange('link').setLink({ href: url.trim() }).run();
            },

            editAlt() {
                const current = editor.getAttributes('image').alt || '';
                const alt = window.prompt('图片说明（alt，给搜索引擎和读屏软件看）', current);

                if (alt !== null) {
                    editor.chain().focus().updateAttributes('image', { alt: alt.trim() }).run();
                }
            },

            toggleSource() {
                if (this.source) {
                    // 从 HTML 源码切回可视化编辑
                    editor.commands.setContent(this.html, { emitUpdate: true });
                    this.sync(editor.isEmpty ? '' : editor.getHTML());
                }

                this.source = !this.source;
            },

            insertImages(files) {
                const nodes = files
                    .filter((f) => f.is_image)
                    .map((f) => ({ type: 'image', attrs: { src: f.url, alt: f.name.replace(/\.[^.]+$/, '') } }));

                if (nodes.length) {
                    editor.chain().focus().insertContent(nodes).run();
                }
            },

            receive(event) {
                if (event.detail.field !== this.pickerId) {
                    return;
                }

                this.open = false;
                this.insertImages(event.detail.files);
            },

            openLibrary() {
                this.open = true;
                this.$nextTick(() => window.dispatchEvent(new CustomEvent('media-picker-open', { detail: this.pickerId })));
            },

            /* 粘贴、拖入或点"上传图片"选择的文件 */
            handleFiles(fileList) {
                const files = Array.from(fileList || []).filter((f) => IMAGE_TYPES.includes(f.type));

                if (files.length && (!canUpload || this.readonly)) {
                    window.adminToast('你的角色没有上传文件的权限。', 'warning');

                    return true;
                }

                if (files.length === 0) {
                    return false;
                }

                files.forEach((file) => this.upload(file));

                return true;
            },

            async upload(file) {
                const form = new FormData();
                form.append('file', file);
                this.uploading++;

                try {
                    const data = await window.adminFetch(uploadUrl, { method: 'POST', body: form });
                    this.insertImages([data.file]);
                } catch (e) {
                    window.adminToast(`${file.name}：${e.message}`, 'error');
                } finally {
                    this.uploading--;
                }
            },
        };
    });
}
