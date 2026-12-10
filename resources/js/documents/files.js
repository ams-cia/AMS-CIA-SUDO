// Daftar file menu Documents (resources/views/documents/index.blade.php): folder, tab, pilih, urut, cari, unggah, dan aksi file.
// Dokumen modul (SPT, KKP, DTS, ...) tampil sebagai item baca di folder kategorinya; file unggahan dapat dikelola.
const TYPE = { word: 'Word', sheet: 'Spreadsheet', pdf: 'PDF', image: 'Gambar', slide: 'Presentasi', file: 'File' };
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des'];

async function call(method, url, body) {
    const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'X-Requested-With': 'XMLHttpRequest' };
    if (body && !(body instanceof FormData)) { headers['Content-Type'] = 'application/json'; body = JSON.stringify(body); }
    const response = await fetch(url, { method, headers, body, credentials: 'same-origin' });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        const first = data.errors ? Object.values(data.errors).flat()[0] : null;
        throw new Error(response.status === 419 || response.status === 401 ? 'Sesi login berakhir. Muat ulang halaman.' : response.status === 413 ? 'Ukuran unggahan terlalu besar (maks. 40 MB sekali unggah).' : first || data.message || `Gagal (HTTP ${response.status}).`);
    }

    return data;
}

window.documentFiles = (config) => ({
    docs: config.docs.map((doc) => ({ ...doc, type: doc.kind === 'module' ? doc.source : TYPE[doc.kind] || 'File', tip: [doc.code, doc.kind === 'module' ? 'otomatis dari ' + doc.source : doc.file + ' · ' + doc.category, doc.related !== '-' ? doc.related : ''].filter(Boolean).join(' · ') })),
    trashed: config.trash.map((doc) => ({ ...doc, type: TYPE[doc.kind] || 'File', tip: doc.code })),
    folders: config.folders,
    categories: config.categories,
    isAdmin: config.isAdmin,
    urls: config.urls,
    view: 'all',
    place: { type: 'root', id: null },
    search: '',
    selected: [],
    menu: null,
    dialog: null,
    busy: false,
    dragging: false,
    dragDepth: null,
    progress: '',
    flash: { text: '', tone: '' },
    flashTimer: null,
    sortKey: 'modified',
    sortDir: -1,
    pager: window.amsPager(),

    init() {
        const saved = sessionStorage.getItem('ams-documents');
        if (config.folder && this.folders.some((folder) => folder.id === config.folder)) this.place = { type: 'folder', id: config.folder };
        else if (config.category && this.categories.some((category) => category.name === config.category)) this.place = { type: 'category', id: config.category };
        else if (saved) {
            try { const { view, place } = JSON.parse(saved); if (place.type !== 'folder' || this.folders.some((folder) => folder.id === place.id)) { this.view = view; this.place = place; } } catch (e) { /* data lama: abaikan */ }
        }
        this.resetSort();
        ['view', 'place', 'search'].forEach((key) => this.$watch(key, () => { this.selected = []; this.pager.page = 1; this.remember(); }));
    },
    remember() { try { sessionStorage.setItem('ams-documents', JSON.stringify({ view: this.view, place: this.place })); } catch (e) { /* mode privat */ } },

    /* ---------------- Folder ---------------- */
    get folderTree() {
        const walk = (parent, depth) => this.folders.filter((folder) => (folder.parent ?? null) === parent).flatMap((folder) => [{ ...folder, depth }, ...walk(folder.id, depth + 1)]);

        return walk(null, 0);
    },
    isPlace(type, id = null) { return this.place.type === type && this.place.id === id; },
    go(type, id = null) { this.search = ''; this.place = { type, id }; this.resetSort(); },
    setView(view) { this.view = view; this.search = ''; this.resetSort(); },
    resetSort() { this.sortKey = 'modified'; this.sortDir = -1; },
    get crumbs() {
        const list = [{ type: 'root', id: null, name: 'Files' }];
        if (this.place.type === 'category') list.push({ type: 'category', id: this.place.id, name: this.place.id });
        if (this.place.type === 'folder') {
            const path = [];
            let folder = this.folders.find((item) => item.id === this.place.id);
            while (folder) { path.unshift({ type: 'folder', id: folder.id, name: folder.name }); const { parent } = folder; folder = this.folders.find((item) => item.id === parent); }
            list.push(...path);
        }

        return list;
    },
    get folderId() { return this.view === 'all' && this.place.type === 'folder' ? this.place.id : null; },
    get createUrl() { return this.urls.create + (this.view === 'all' && this.place.type === 'category' ? '?category=' + encodeURIComponent(this.place.id) : ''); },
    folderItem(folder) {
        return { key: 'folder-' + folder.id, folderId: folder.id, kind: 'folder', title: folder.name, type: 'Folder', by: folder.by, modified: folder.modified, modified_by: '', can: folder.can, tip: folder.name, url: null };
    },

    /* ---------------- Daftar ---------------- */
    get items() {
        if (this.view === 'trash') return this.trashed;
        if (this.view === 'recent') return this.docs.filter((doc) => doc.opened);
        if (this.view === 'starred') return this.docs.filter((doc) => doc.starred);
        if (this.search.trim()) return [...this.folders.map((folder) => this.folderItem(folder)), ...this.docs];
        const { type, id } = this.place;
        if (type === 'category') return this.docs.filter((doc) => doc.category === id);
        const children = this.folders.filter((folder) => (folder.parent ?? null) === id).map((folder) => this.folderItem(folder));
        if (type === 'folder') return [...children, ...this.docs.filter((doc) => doc.folder === id)];
        const groups = this.categories.map((category) => {
            const docs = this.docs.filter((doc) => doc.category === category.name);

            return { key: 'category-' + category.name, category: category.name, kind: 'category', title: category.name, type: category.count + ' dokumen', by: 'AMS (otomatis)', modified: docs.map((doc) => doc.modified || '').sort().pop() || null, modified_by: '', tip: category.hint, url: null, can: false };
        });

        return [...children, ...this.docs.filter((doc) => !doc.folder && doc.category === config.general), ...groups];
    },
    get filtered() {
        const words = this.search.trim().toLowerCase().split(/\s+/).filter(Boolean);
        const list = this.items.filter((item) => words.every((word) => [item.title, item.code, item.type, item.by, item.category, item.related, item.status, item.file].some((value) => (value || '').toLowerCase().includes(word))));
        const key = this.sortKey;
        const value = (item) => {
            if (key === 'name') return (item.title || '').toLowerCase();
            if (key === 'type') return (item.type || '').toLowerCase();
            if (key === 'by') return (item.by || '').toLowerCase();

            return (this.view === 'recent' ? item.opened : item.modified) ? new Date(this.view === 'recent' ? item.opened : item.modified).getTime() : 0;
        };
        // Folder & file dahulu, folder kategori otomatis di bawah
        const group = (item) => (item.kind === 'category' ? 1 : 0);

        return list.sort((a, b) => group(a) - group(b) || (key === 'modified' && group(a) === 1 ? a.title.localeCompare(b.title) : 0)
            || (typeof value(a) === 'number' ? value(a) - value(b) : value(a).localeCompare(value(b), 'id', { numeric: true })) * this.sortDir || a.title.localeCompare(b.title));
    },
    sortBy(key) { if (this.sortKey === key) this.sortDir *= -1; else { this.sortKey = key; this.sortDir = key === 'modified' ? -1 : 1; } },
    when(item) {
        const iso = this.view === 'recent' ? item.opened : item.modified;
        if (!iso) return '-';
        const dateOnly = /^\d{4}-\d{2}-\d{2}$/.test(iso);
        const date = new Date(dateOnly ? iso + 'T00:00:00' : iso.replace(' ', 'T'));
        const day = `${date.getDate()} ${MONTHS[date.getMonth()]}` + (date.getFullYear() === new Date().getFullYear() ? '' : ' ' + date.getFullYear());

        return dateOnly ? day : day + ', ' + String(date.getHours()).padStart(2, '0') + '.' + String(date.getMinutes()).padStart(2, '0');
    },
    iconOf(item) {
        return { folder: ['fa-folder', 'folder'], category: ['fa-folder', 'category'], word: ['fa-file-word', 'word'], sheet: ['fa-file-excel', 'sheet'], pdf: ['fa-file-pdf', 'pdf'], image: ['fa-file-image', 'image'], slide: ['fa-file-powerpoint', 'slide'], module: ['fa-file-shield', 'module'] }[item.kind] || ['fa-file', 'file'];
    },
    get emptyText() {
        if (this.search.trim()) return 'Tidak ada dokumen yang cocok dengan pencarian.';

        return { trash: 'Trash kosong.', recent: 'Belum ada file yang dibuka.', starred: 'Belum ada file berbintang.' }[this.view] || 'Folder ini kosong. Klik Create atau Upload, atau seret file ke sini.';
    },

    /* ---------------- Pilih ---------------- */
    get selectedItems() { return this.items.filter((item) => this.selected.includes(item.key)); },
    get selectedIds() { return this.selectedItems.filter((item) => item.id).map((item) => item.id); },
    get canManageSelected() { return this.selectedItems.length > 0 && this.selectedItems.every((item) => item.id && item.can); },
    get manageHint() { return this.selectedItems.length && !this.canManageSelected ? 'Hanya pengunggah (selama belum Final) atau Administrator; dokumen modul dikelola dari modulnya' : ''; },
    get canCompare() { const list = this.selectedItems; return list.length === 2 && list.every((item) => item.id) && list[0].kind === list[1].kind && ['word', 'sheet'].includes(list[0].kind) && list.every((item) => item.file !== 'DOC'); },
    toggle(key) { this.selected = this.selected.includes(key) ? this.selected.filter((item) => item !== key) : [...this.selected, key]; },
    get pageKeys() { return this.pager.slice(this.filtered).filter((item) => !['folder', 'category'].includes(item.kind)).map((item) => item.key); },
    get allChecked() { return this.pageKeys.length > 0 && this.pageKeys.every((key) => this.selected.includes(key)); },
    toggleAll(checked) { this.selected = checked ? [...new Set([...this.selected, ...this.pageKeys])] : this.selected.filter((key) => !this.pageKeys.includes(key)); },
    closeMenus() { this.menu = null; },

    /* ---------------- Buka & tanda ---------------- */
    open(item) {
        if (!item) return;
        this.menu = null;
        if (item.kind === 'folder') { this.view = 'all'; this.go('folder', item.folderId); return; }
        if (item.kind === 'category') { this.view = 'all'; this.go('category', item.category); return; }
        if (!item.url) return;
        this.markOpened(item);
        window.location.href = item.url;
    },
    clickName(event, item) {
        if (item.url && (event.ctrlKey || event.metaKey || event.shiftKey)) { this.markOpened(item); return; }
        event.preventDefault();
        this.open(item);
    },
    markOpened(item) {
        if (item.id) return; // dicatat server saat editor dibuka
        fetch(this.urls.opened, { method: 'POST', keepalive: true, credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: JSON.stringify({ key: item.key }) }).catch(() => {});
    },
    async star(item) {
        item.starred = !item.starred;
        try { await call('POST', this.urls.star, { key: item.key, starred: item.starred }); } catch (error) { item.starred = !item.starred; this.say(error.message, 'bad'); }
    },
    compare() {
        const [a, b] = this.selectedItems;
        window.location.href = `${this.urls.compare}?a=${a.id}&b=${b.id}`;
    },

    /* ---------------- Aksi ---------------- */
    say(text, tone = '') {
        clearTimeout(this.flashTimer);
        this.flash = { text, tone };
        this.flashTimer = setTimeout(() => { this.flash.text = ''; }, tone === 'bad' ? 8000 : 4000);
    },
    async run(method, url, body) {
        if (this.busy) return false;
        this.busy = true;
        this.menu = null;
        try {
            await call(method, url, body);
            this.remember();
            window.location.reload();

            return true;
        } catch (error) {
            this.busy = false;
            if (this.dialog) this.dialog.error = error.message; else this.say(error.message, 'bad');

            return false;
        }
    },
    async trash(ids) {
        this.menu = null;
        if (await window.amsConfirm(`Pindahkan ${ids.length} file ke Trash? File dapat dikembalikan dari tab Trash.`, { title: 'Buang ke Trash?', okLabel: 'Ya, Buang', tone: 'danger' })) this.run('POST', this.urls.trash, { ids });
    },
    restore(ids) { this.run('POST', this.urls.restore, { ids }); },
    async purge(ids) {
        this.menu = null;
        if (await window.amsConfirm(`Hapus permanen ${ids.length} file beserta seluruh riwayatnya? Tindakan ini tidak dapat dibatalkan.`, { title: 'Hapus permanen?', okLabel: 'Hapus Permanen', tone: 'danger' })) this.run('POST', this.urls.purge, { ids });
    },
    async removeFolder(item) {
        this.menu = null;
        if (await window.amsConfirm(`Hapus folder "${item.title}"? Folder harus kosong.`, { title: 'Hapus folder?', okLabel: 'Ya, Hapus', tone: 'danger' })) this.run('DELETE', this.urls.folder.replace('__ID__', item.folderId));
    },

    /* ---------------- Dialog ---------------- */
    askNew(type) {
        this.menu = null;
        const base = type === 'docx' ? 'Dokumen tanpa judul' : 'Spreadsheet tanpa judul';
        const taken = new Set(this.docs.map((doc) => doc.title));
        let value = base;
        for (let n = 2; taken.has(value); n++) value = `${base} (${n})`;
        this.dialog = { kind: 'new', native: this.urls.new, type, folder: this.folderId, title: type === 'docx' ? 'Dokumen Word baru' : 'Spreadsheet baru', label: 'Nama file', value, ok: 'Buat & buka', error: '' };
        this.focusDialog();
    },
    askFolder() { this.menu = null; this.dialog = { kind: 'folder', title: 'Folder baru', label: 'Nama folder', value: '', ok: 'Buat folder', error: '' }; this.focusDialog(); },
    askRename(item) { this.menu = null; this.dialog = { kind: 'rename', item, title: item.kind === 'folder' ? 'Ganti nama folder' : 'Ganti nama file', label: 'Nama baru', value: item.title, ok: 'Simpan', error: '' }; this.focusDialog(); },
    askMove(ids) { this.menu = null; this.dialog = { kind: 'move', ids, title: `Pindahkan ${ids.length} file`, target: '', ok: 'Pindahkan', error: '' }; },
    focusDialog() { setTimeout(() => { const input = document.getElementById('df-name'); input?.focus(); input?.select(); }, 60); },
    submitDialog(event) {
        const { dialog } = this;
        if (dialog.native) { this.remember(); this.busy = true; return; } // form biasa: server mengarahkan ke editor
        event.preventDefault();
        if (dialog.kind === 'folder') this.run('POST', this.urls.folders, { name: dialog.value, parent_id: this.folderId });
        if (dialog.kind === 'rename' && dialog.item.kind === 'folder') this.run('PATCH', this.urls.folder.replace('__ID__', dialog.item.folderId), { name: dialog.value });
        if (dialog.kind === 'rename' && dialog.item.id) this.run('PATCH', this.urls.rename.replace('__ID__', dialog.item.id), { title: dialog.value });
        if (dialog.kind === 'move') this.run('POST', this.urls.move, { ids: dialog.ids, folder_id: dialog.target || null });
    },

    /* ---------------- Unggah ---------------- */
    get dropText() { return this.uploadBlocked ? 'Folder kategori: gunakan Create → Upload Document dengan detail audit' : 'Lepaskan file untuk mengunggah' + (this.place.type === 'folder' && this.view === 'all' ? ' ke folder ' + this.crumbs[this.crumbs.length - 1].name : ''); },
    // Folder kategori berisi dokumen audit: unggahan harus ditautkan ke audit lewat form lengkap
    get uploadBlocked() { return this.view === 'all' && this.place.type === 'category' && !this.search.trim(); },
    dragOver(event) { if ([...(event.dataTransfer?.types || [])].includes('Files')) this.dragging = true; },
    dragLeave(event) { if (!event.relatedTarget || !this.$el.contains(event.relatedTarget)) this.dragging = false; },
    drop(event) { this.dragging = false; if (event.dataTransfer?.files?.length) this.upload(event.dataTransfer.files); },
    async upload(fileList) {
        const files = [...fileList];
        if (!files.length || this.busy) return;
        if (this.uploadBlocked) { window.location.href = this.createUrl; return; }
        const wrong = files.find((file) => !config.fileTypes.includes(file.name.split('.').pop().toLowerCase()));
        if (wrong) { this.say(`${wrong.name}: format tidak didukung (${config.fileTypes.join(', ').toUpperCase()}).`, 'bad'); return; }
        const large = files.find((file) => file.size > 20 * 1024 * 1024);
        if (large) { this.say(`${large.name}: ukuran melebihi 20 MB.`, 'bad'); return; }
        this.busy = true;
        let done = 0;
        try {
            // Satu per satu agar total ukuran tidak melewati batas unggah server
            for (const file of files) {
                this.progress = `Mengunggah ${file.name} (${done + 1}/${files.length})…`;
                const form = new FormData();
                form.append('files[]', file);
                if (this.folderId) form.append('folder_id', this.folderId);
                await call('POST', this.urls.upload, form);
                done++;
            }
            this.remember();
            window.location.reload();
        } catch (error) {
            this.busy = false;
            this.progress = '';
            this.say((done ? done + ' file terunggah. ' : '') + error.message, 'bad');
            if (done) setTimeout(() => window.location.reload(), 4000);
        }
    },
});
