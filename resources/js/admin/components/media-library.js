/* 媒体库（components/admin/media-library.blade.php）：文件管理器页面和图片选择器弹窗共用。
 *
 * mode = 'manager'：浏览、上传、重命名、移动、删除。
 * mode = 'picker'：点选文件后点「使用所选」，向 window 派发 media-picked 事件 { field, files }；
 *   点「取消」派发 media-picker-close（detail 是 field），由 media-modal 关闭弹窗。
 *   弹窗被 teleport 到 body，所以都用 window 事件，普通 DOM 事件冒泡不到外面的组件。 */
const toast = (message, type) => window.adminToast(message, type);

export default function (Alpine) {
    Alpine.data('adminMediaLibrary', (config) => ({
        urls: config.urls,
        mode: config.mode || 'manager',
        field: config.field || null,
        multiple: config.multiple ?? true,
        imagesOnly: config.imagesOnly ?? false,
        max: config.max ?? null,
        canUpload: config.canUpload ?? true,

        folders: [],
        stats: {},
        expanded: {},
        scope: 'all',
        folderId: null,
        q: '',
        type: config.imagesOnly ? 'image' : 'all',
        sort: 'latest',
        view: 'grid',

        files: [],
        page: 0,
        lastPage: 1,
        total: 0,
        loading: false,
        loaded: false,

        selected: [],
        picked: [],
        detail: null,
        detailName: '',
        detailUsages: [],
        uploading: 0,
        dragOver: false,

        prompt: { open: false, title: '', label: '', value: '', action: null },
        moveDialog: { open: false, ids: [], target: '' },

        init() {
            if (this.mode === 'manager') {
                const params = new URLSearchParams(window.location.search);
                const folder = parseInt(params.get('folder'), 10);

                if (folder) {
                    this.scope = 'folder';
                    this.folderId = folder;
                }

                this.boot();
            }

            this.$watch('q', () => this.debouncedReload());
        },

        /* 弹窗形式（picker）在第一次打开时才加载 */
        boot() {
            if (this.loaded) {
                return;
            }

            this.loaded = true;
            this.loadFolders();
            this.reload();
        },

        // ---------- 数据 ----------
        async loadFolders() {
            try {
                const data = await window.adminFetch(this.urls.folders);
                this.folders = data.folders;
                this.stats = data.stats;
            } catch (e) {
                toast(e.message, 'error');
            }
        },

        reload() {
            this.page = 0;
            this.files = [];
            this.selected = [];

            return this.loadMore();
        },

        debouncedReload() {
            clearTimeout(this._timer);
            this._timer = setTimeout(() => this.reload(), 300);
        },

        async loadMore() {
            if (this.loading || (this.page >= this.lastPage && this.page > 0)) {
                return;
            }

            this.loading = true;
            const params = new URLSearchParams({ scope: this.scope, type: this.type, sort: this.sort, page: String(this.page + 1) });

            if (this.folderId) {
                params.set('folder', this.folderId);
            }

            if (this.q.trim()) {
                params.set('q', this.q.trim());
            }

            try {
                const data = await window.adminFetch(`${this.urls.files}?${params}`);
                this.files = this.files.concat(data.data);
                this.page = data.meta.current_page;
                this.lastPage = data.meta.last_page;
                this.total = data.meta.total;
            } catch (e) {
                toast(e.message, 'error');
            } finally {
                this.loading = false;
            }
        },

        get hasMore() {
            return this.page < this.lastPage;
        },

        // ---------- 文件夹树 ----------
        get tree() {
            const byParent = {};
            this.folders.forEach((f) => {
                (byParent[f.parent_id ?? 0] ||= []).push(f);
            });
            const rows = [];
            const walk = (parentId, depth) => {
                (byParent[parentId] || []).forEach((f) => {
                    const hasChildren = Boolean(byParent[f.id]);
                    rows.push({ ...f, depth, hasChildren });

                    if (hasChildren && this.expanded[f.id] !== false) {
                        walk(f.id, depth + 1);
                    }
                });
            };
            walk(0, 0);

            return rows;
        },

        get currentFolder() {
            return this.folders.find((f) => f.id === this.folderId) || null;
        },

        get breadcrumb() {
            const trail = [];
            let folder = this.currentFolder;
            const seen = new Set();

            while (folder && !seen.has(folder.id)) {
                trail.unshift(folder);
                seen.add(folder.id);
                folder = this.folders.find((f) => f.id === folder.parent_id);
            }

            return trail;
        },

        get folderOptions() {
            return this.tree.map((f) => ({ id: f.id, label: `${'　'.repeat(f.depth)}${f.name}` }));
        },

        open(scope, folderId = null) {
            this.scope = scope;
            this.folderId = folderId;
            this.q = '';

            if (this.mode === 'manager') {
                const url = new URL(window.location.href);
                folderId ? url.searchParams.set('folder', folderId) : url.searchParams.delete('folder');
                window.history.replaceState({}, '', url);
            }

            this.reload();
        },

        toggleExpand(folder) {
            this.expanded[folder.id] = this.expanded[folder.id] === false;
        },

        // ---------- 选择 ----------
        isSelected(file) {
            return this.selected.includes(file.id);
        },

        toggleSelect(file) {
            this.selected = this.isSelected(file) ? this.selected.filter((id) => id !== file.id) : [...this.selected, file.id];
        },

        get allSelected() {
            return this.files.length > 0 && this.files.every((f) => this.selected.includes(f.id));
        },

        toggleAll() {
            this.selected = this.allSelected ? [] : this.files.map((f) => f.id);
        },

        isPicked(file) {
            return this.picked.some((p) => p.id === file.id);
        },

        pick(file) {
            if (this.imagesOnly && !file.is_image) {
                toast('这里只能选择图片。', 'warning');

                return;
            }

            if (!this.multiple) {
                this.picked = [file];

                return;
            }

            if (this.isPicked(file)) {
                this.picked = this.picked.filter((p) => p.id !== file.id);
            } else if (this.max !== null && this.picked.length >= this.max) {
                toast(`最多选择 ${this.max} 个文件。`, 'warning');
            } else {
                this.picked.push(file);
            }
        },

        confirmPick() {
            window.dispatchEvent(new CustomEvent('media-picked', { detail: { field: this.field, files: this.picked } }));
            this.picked = [];
        },

        cancelPick() {
            this.picked = [];
            window.dispatchEvent(new CustomEvent('media-picker-close', { detail: this.field }));
        },

        unpick(file) {
            this.picked = this.picked.filter((p) => p.id !== file.id);
        },

        /* 多选时角标显示第几个选中的（媒体字段里第一张是主图） */
        pickedNumber(file) {
            return this.picked.findIndex((p) => p.id === file.id) + 1;
        },

        /* 单选时双击直接使用这个文件 */
        quickPick(file) {
            if (this.multiple || (this.imagesOnly && !file.is_image)) {
                return;
            }

            this.picked = [file];
            this.confirmPick();
        },

        clickFile(file) {
            this.mode === 'picker' ? this.pick(file) : this.openDetail(file);
        },

        // ---------- 上传 ----------
        targetFolderId() {
            return this.scope === 'folder' ? this.folderId : null;
        },

        async upload(fileList) {
            const files = Array.from(fileList || []);

            if (files.length === 0) {
                return;
            }

            for (let i = 0; i < files.length; i += 50) {
                const form = new FormData();
                files.slice(i, i + 50).forEach((f) => form.append('files[]', f));

                if (this.targetFolderId()) {
                    form.append('folder_id', this.targetFolderId());
                }

                if (this.imagesOnly) {
                    form.append('images_only', '1');
                }

                this.uploading += Math.min(50, files.length - i);

                try {
                    const data = await window.adminFetch(this.urls.upload, { method: 'POST', body: form });
                    this.handleUploaded(data);
                } catch (e) {
                    if (e.data && e.data.failed) {
                        this.handleUploaded(e.data);
                    } else {
                        toast(e.message, 'error');
                    }
                } finally {
                    this.uploading = Math.max(0, this.uploading - Math.min(50, files.length - i));
                }
            }

            this.loadFolders();
        },

        handleUploaded(data) {
            const uploaded = data.uploaded || [];
            const failed = data.failed || [];

            if (uploaded.length) {
                this.files = uploaded.concat(this.files);
                this.total += uploaded.length;
                toast(`已上传 ${uploaded.length} 个文件。`, 'success');

                // 选择器里刚上传的文件直接选中
                if (this.mode === 'picker') {
                    uploaded.forEach((f) => !this.isPicked(f) && this.pick(f));
                }
            }

            if (failed.length) {
                toast(`以下文件上传失败：\n${failed.map((f) => `${f.name}：${f.message}`).join('\n')}`, 'warning');
            }
        },

        drop(event) {
            this.dragOver = false;

            if (!this.canUpload) {
                toast('你的角色没有上传文件的权限。', 'warning');

                return;
            }
            this.upload(event.dataTransfer.files);
        },

        // ---------- 文件操作 ----------
        url(template, id) {
            return template.replace('__ID__', id);
        },

        async openDetail(file) {
            this.detail = file;
            this.detailName = file.name.replace(/\.[^.]+$/, '');
            this.detailUsages = null;

            try {
                const data = await window.adminFetch(this.url(this.urls.file, file.id));
                this.detail = data.file;
                this.detailUsages = data.usages;
            } catch (e) {
                toast(e.message, 'error');
            }
        },

        async renameDetail() {
            try {
                const data = await window.adminFetch(this.url(this.urls.file, this.detail.id), { method: 'PATCH', body: { name: this.detailName } });
                this.replaceFile(data.file);
                this.detail = data.file;
                toast('文件已重命名。', 'success');
            } catch (e) {
                toast(e.message, 'error');
            }
        },

        replaceFile(file) {
            this.files = this.files.map((f) => (f.id === file.id ? file : f));
        },

        copyUrl(file) {
            navigator.clipboard?.writeText(file.url).then(() => toast('链接已复制。', 'success'));
        },

        askMove(ids) {
            this.moveDialog = { open: true, ids, target: this.scope === 'folder' && this.folderId ? String(this.folderId) : '' };
        },

        async doMove() {
            try {
                const data = await window.adminFetch(this.urls.move, {
                    method: 'POST',
                    body: { ids: this.moveDialog.ids, folder_id: this.moveDialog.target ? Number(this.moveDialog.target) : null },
                });
                toast(data.message, 'success');
                this.moveDialog.open = false;
                this.detail = null;
                this.loadFolders();
                this.reload();
            } catch (e) {
                toast(e.message, 'error');
            }
        },

        async askDelete(ids) {
            const ok = await Alpine.store('confirm').ask({
                title: ids.length > 1 ? `删除 ${ids.length} 个文件` : '删除文件',
                message: '删除后无法恢复。商品、分类、品牌、页面、首页轮播图、博客、工程案例、店铺设置或报价单里正在用的文件会自动保留。',
                danger: true,
            });

            if (!ok) {
                return;
            }

            try {
                const data = await window.adminFetch(this.urls.destroy, { method: 'POST', body: { ids } });
                const kept = data.kept || [];
                toast(
                    kept.length ? `${data.message}\n${kept.map((k) => `${k.name}：${k.usages.join('，')}`).join('\n')}` : data.message,
                    kept.length ? 'warning' : 'success',
                );

                if (this.detail && ids.includes(this.detail.id) && !kept.some((k) => k.name === this.detail.name)) {
                    this.detail = null;
                }

                this.loadFolders();
                this.reload();
            } catch (e) {
                toast(e.message, 'error');
            }
        },

        // ---------- 文件夹操作 ----------
        askFolderName(title, value, action) {
            this.prompt = { open: true, title, label: '文件夹名称', value, action };
            this.$nextTick(() => this.$refs.promptInput && this.$refs.promptInput.focus());
        },

        async submitPrompt() {
            const { action, value } = this.prompt;

            try {
                await action(value);
                this.prompt.open = false;
            } catch (e) {
                toast(e.message, 'error');
            }
        },

        createFolder() {
            const parentId = this.scope === 'folder' ? this.folderId : null;

            this.askFolderName(parentId ? `在「${this.currentFolder?.name}」里新建文件夹` : '新建文件夹', '', async (name) => {
                const data = await window.adminFetch(this.urls.folderStore, { method: 'POST', body: { name, parent_id: parentId } });
                this.folders.push(data.folder);
                toast('文件夹已创建。', 'success');
                this.loadFolders();
            });
        },

        renameFolder(folder) {
            this.askFolderName('重命名文件夹', folder.name, async (name) => {
                const data = await window.adminFetch(this.url(this.urls.folder, folder.id), { method: 'PATCH', body: { name } });
                folder.name = data.folder.name;
                this.folders = this.folders.map((f) => (f.id === folder.id ? { ...f, name: data.folder.name } : f));
                toast('文件夹已重命名。', 'success');
            });
        },

        async deleteFolder(folder) {
            const ok = await Alpine.store('confirm').ask({ title: `删除文件夹「${folder.name}」`, message: '只能删除空文件夹。', danger: true });

            if (!ok) {
                return;
            }

            try {
                const data = await window.adminFetch(this.url(this.urls.folder, folder.id), { method: 'DELETE' });
                toast(data.message, 'success');

                if (this.folderId === folder.id) {
                    this.open('all');
                }

                this.loadFolders();
            } catch (e) {
                toast(e.message, 'error');
            }
        },
    }));
}
