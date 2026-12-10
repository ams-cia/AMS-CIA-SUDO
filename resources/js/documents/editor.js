// Halaman editor file menu Documents (resources/views/documents/editor.blade.php): membuka file sesuai formatnya,
// memegang kunci edit, menyimpan (tombol, Ctrl+S, otomatis), dan menampilkan riwayat revisi.
// Editor dimuat hanya saat dibutuhkan: ONLYOFFICE (office-editor.js), atau editor ringkas sheet-editor.js / word-editor.js
// bila mesinnya belum dipasang, file berisi bagian yang tidak didukungnya, atau file gagal dibuka di sana.
const HEARTBEAT = 30000;
const AUTOSAVE = 60000;

const root = document.querySelector('[data-doc-editor]');
const config = root ? JSON.parse(root.dataset.config) : null;
const $ = (selector) => root.querySelector(selector);
const csrf = () => document.querySelector('meta[name="csrf-token"]').content;

const state = { editor: null, canEdit: false, dirty: false, saving: false, revision: config?.revision, version: 0, beat: null, lost: false };

async function request(method, url, body) {
    const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' };
    if (body && !(body instanceof FormData)) { headers['Content-Type'] = 'application/json'; body = JSON.stringify(body); }
    let response;
    try { response = await fetch(url, { method, headers, body, credentials: 'same-origin' }); } catch (e) { throw Object.assign(new Error('Tidak dapat terhubung ke server.'), { status: 0 }); }
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        const first = data.errors ? Object.values(data.errors).flat()[0] : null;
        const message = response.status === 419 || response.status === 401 ? 'Sesi login berakhir. Login kembali di tab lain, lalu simpan lagi.' : first || data.message || `Gagal (HTTP ${response.status}).`;
        throw Object.assign(new Error(message), { status: response.status, data });
    }

    return data;
}

/* ---------------- Status & pesan ---------------- */

function status(text, tone = '') {
    const el = $('[data-status]');
    el.textContent = text;
    el.dataset.tone = tone;
}
function banner(text, tone = 'info') {
    const el = $('[data-banner]');
    el.hidden = !text;
    el.dataset.tone = tone;
    el.querySelector('span').textContent = text || '';
}
function note(text) {
    const el = $('[data-note]');
    el.hidden = !text;
    el.querySelector('span').textContent = text || '';
}
function refreshControls() {
    const save = $('[data-save]');
    if (save) { save.hidden = !state.canEdit; save.disabled = state.saving || !state.dirty; }
    document.title = (state.dirty ? '• ' : '') + config.title + ' — Documents';
}
function setDirty() {
    if (!state.canEdit) return;
    state.version++;
    if (!state.dirty) { state.dirty = true; status('Belum disimpan', 'wait'); }
    refreshControls();
}

/* ---------------- Kunci edit ---------------- */

async function acquire() {
    try {
        const data = await request('POST', config.urls.lock, { token: config.token, take: sessionStorage.getItem('ams-doc-take') === config.urls.lock });
        sessionStorage.removeItem('ams-doc-take');
        state.revision = data.revision;

        return true;
    } catch (error) {
        $('[data-take]').hidden = !error.data?.own;
        banner(error.status === 423 ? error.message + ' Anda membukanya dalam mode baca; isi terbaru tampil setelah halaman dimuat ulang.' : error.message, 'wait');

        return false;
    }
}
function startHeartbeat() {
    state.beat = setInterval(async () => {
        try {
            await request('POST', config.urls.lock, { token: config.token });
            if (state.lost) { state.lost = false; banner(''); }
        } catch (error) {
            state.lost = true;
            banner(error.status === 423 ? error.message + ' Perubahan Anda tidak dapat disimpan; unduh salinannya lewat tombol Unduh salinan.' : error.message + ' Perubahan belum tersimpan di server.', 'bad');
        }
    }, HEARTBEAT);
}
function release() {
    if (!state.canEdit) return;
    const form = new FormData();
    form.append('_token', csrf());
    form.append('token', config.token);
    navigator.sendBeacon(config.urls.unlock, form);
}

/* ---------------- Simpan ---------------- */

/** true = tersimpan (atau penyimpanan lain sedang berjalan). */
async function save() {
    if (!state.canEdit || !state.editor) return false;
    if (state.saving) return true;
    let done = true;
    state.saving = true;
    let version = state.version;
    status('Menyimpan…');
    refreshControls();
    try {
        // Isi diambil saat fungsi ini dipanggil editor; suntingan sesudahnya tetap dianggap belum disimpan
        const bytes = await state.editor.getBytes(() => { version = state.version; });
        const form = new FormData();
        form.append('file', new Blob([bytes]), 'isi.' + (config.extension === 'xls' ? 'xlsx' : config.extension));
        form.append('token', config.token);
        form.append('revision', state.revision);
        const data = await request('POST', config.urls.save, form);
        state.revision = data.revision;
        if (state.version === version) state.dirty = false;
        if (config.extension === 'xls') { config.extension = 'xlsx'; note('File .xls disimpan sebagai .xlsx. File .xls aslinya tetap ada di Riwayat.'); }
        status('Tersimpan ' + new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }), 'done');
        if (!$('[data-panel="history"]').hidden) loadHistory();
    } catch (error) {
        done = false;
        status('Gagal menyimpan', 'bad');
        banner(error.message, 'bad');
    } finally {
        state.saving = false;
        refreshControls();
    }

    return done;
}

/* ---------------- Riwayat ---------------- */

async function loadHistory() {
    const list = $('[data-history]');
    try {
        const data = await request('GET', config.urls.revisions);
        const row = (item, current) => {
            const li = document.createElement('li');
            if (current) li.className = 'is-current';
            const title = document.createElement('p');
            title.className = 'dw-rev-title';
            title.textContent = 'Revisi ' + item.revision + (current ? ' (saat ini)' : '');
            const meta = document.createElement('p');
            meta.className = 'dw-rev-meta';
            meta.textContent = item.by + ' · ' + item.at + (item.size ? ' · ' + item.size : '');
            li.append(title, meta);
            if (!current) {
                const actions = document.createElement('div');
                actions.className = 'dw-rev-actions';
                const download = Object.assign(document.createElement('a'), { href: item.download, textContent: 'Unduh' });
                actions.append(download);
                if (item.restore && state.canEdit) {
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.action = item.restore;
                    form.dataset.confirm = `Pulihkan revisi ${item.revision}? Isi saat ini tetap disimpan di riwayat.` + (state.dirty ? ' Perubahan yang belum disimpan akan hilang.' : '');
                    const token = Object.assign(document.createElement('input'), { type: 'hidden', name: '_token', value: csrf() });
                    const button = Object.assign(document.createElement('button'), { type: 'submit', textContent: 'Pulihkan' });
                    form.append(token, button);
                    form.addEventListener('submit', () => { state.dirty = false; });
                    actions.append(form);
                }
                li.append(actions);
            }

            return li;
        };
        list.replaceChildren(row(data.current, true), ...data.items.map((item) => row(item, false)));
    } catch (error) {
        list.replaceChildren(Object.assign(document.createElement('li'), { textContent: error.message }));
    }
}
function togglePanel(name) {
    root.querySelectorAll('[data-panel]').forEach((panel) => { panel.hidden = panel.dataset.panel !== name || !panel.hidden; });
    root.querySelectorAll('[data-panel-btn]').forEach((button) => button.classList.toggle('is-active', !$(`[data-panel="${button.dataset.panelBtn}"]`).hidden));
    if (!$('[data-panel="history"]').hidden) loadHistory();
}

/* ---------------- Mulai ---------------- */

async function rename(input) {
    const title = input.value.trim();
    if (!title || title === config.title) { input.value = config.title; return; }
    try {
        await request('PATCH', config.urls.rename, { title });
        config.title = title;
        refreshControls();
    } catch (error) {
        input.value = config.title;
        banner(error.message, 'bad');
    }
}

/** Editor lengkap (ONLYOFFICE) bila mungkin; kalau tidak, editor ringkas. */
async function openEditor(mountPoint, bytes) {
    const options = {
        el: mountPoint, bytes, extension: config.extension, title: config.title, author: config.author, userId: config.userId, canEdit: state.canEdit, engine: config.engine,
        onDirty: setDirty, onSave: save, note, outline: $('[data-outline]'),
    };
    const wanted = new URLSearchParams(window.location.search).get('editor');
    let reason = '';
    if (config.engine && wanted !== 'ringkas') {
        let risks = [];
        try { risks = await (await import('./office-fix')).inspect(bytes.slice(0), config.extension); } catch (e) { throw new Error('File tidak dapat dibuka (rusak atau memakai kata sandi). Unduh untuk membukanya dengan aplikasinya.'); }
        if (!risks.length || wanted === 'lengkap') {
            try {
                const editor = await (await import('./office-editor')).mount({ ...options, bytes: bytes.slice(0) });
                root.dataset.engine = 'office';
                if (risks.length && state.canEdit) banner(`File ini berisi ${risks.join(', ')} yang akan hilang bila disimpan dari editor lengkap. Isi sebelumnya tetap ada di Riwayat.`, 'wait');

                return editor;
            } catch (error) {
                console.error(error);
                mountPoint.replaceChildren();
                reason = 'File ini tidak dapat dibuka dengan editor lengkap, jadi dibuka dengan editor ringkas.';
            }
        } else reason = `File ini berisi ${risks.join(', ')} yang tidak didukung editor lengkap. Agar tidak hilang saat disimpan, file dibuka dengan editor ringkas.`;
    }
    root.dataset.engine = 'simple';
    const editor = await (config.kind === 'sheet' ? await import('./sheet-editor') : await import('./word-editor')).mount(options);
    if (reason) note([reason, $('[data-note]').hidden ? '' : $('[data-note] span').textContent].filter(Boolean).join(' '));

    return editor;
}

async function start() {
    const loading = $('[data-loading]');
    if (!['sheet', 'word'].includes(config.kind)) return;
    try {
        state.canEdit = config.canEdit && await acquire();
        if (state.canEdit) startHeartbeat(); // membuka file besar butuh waktu: kunci dijaga sejak awal
        const response = await fetch(config.urls.content, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        if (!response.ok) throw new Error(response.status === 404 ? 'File tidak ditemukan di penyimpanan server.' : `File tidak dapat dimuat (HTTP ${response.status}).`);
        state.editor = await openEditor($('[data-mount]'), await response.arrayBuffer());
        loading.hidden = true;
        const pdf = $('[data-pdf]');
        if (pdf) pdf.hidden = !state.editor.getPdf;
        if (state.canEdit) setInterval(() => { if (state.dirty && !state.lost) save(); }, AUTOSAVE);
        status(state.canEdit ? 'Siap diedit' : 'Mode baca', state.canEdit ? 'done' : '');
        root.dataset.ready = '1';
    } catch (error) {
        console.error(error);
        loading.hidden = true;
        clearInterval(state.beat);
        release();
        state.canEdit = false;
        const box = $('[data-failed]');
        box.hidden = false;
        box.querySelector('p').textContent = error.message || 'File tidak dapat dibuka.';
    }
    refreshControls();
}

if (root) {
    window.amsDocument = state;
    $('[data-save]')?.addEventListener('click', save);
    $('[data-copy]')?.addEventListener('click', async () => {
        if (!state.editor) return;
        const url = URL.createObjectURL(new Blob([await state.editor.getBytes()]));
        const link = Object.assign(document.createElement('a'), { href: url, download: config.title + '.' + (config.extension === 'xls' ? 'xlsx' : config.extension) });
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 10000);
    });
    $('[data-pdf]')?.addEventListener('click', async (event) => {
        const button = event.currentTarget;
        button.disabled = true;
        try {
            const url = URL.createObjectURL(new Blob([await state.editor.getPdf()], { type: 'application/pdf' }));
            Object.assign(document.createElement('a'), { href: url, download: config.title + '.pdf' }).click();
            setTimeout(() => URL.revokeObjectURL(url), 10000);
        } catch (error) { banner('PDF tidak dapat dibuat: ' + error.message, 'bad'); } finally { button.disabled = false; state.editor.focus?.(); }
    });
    root.querySelectorAll('[data-panel-btn]').forEach((button) => button.addEventListener('click', () => togglePanel(button.dataset.panelBtn)));
    // Setelah menekan tombol di bilah atas, papan ketik kembali ke dokumen agar shortcut langsung berfungsi
    $('.dw-top').addEventListener('click', (event) => { if (!event.target.closest('input, a')) setTimeout(() => state.editor?.focus?.(), 60); });
    $('[data-full]')?.addEventListener('click', () => { root.classList.toggle('is-full'); window.dispatchEvent(new Event('resize')); });
    $('[data-outline-toggle]')?.addEventListener('click', () => { root.classList.toggle('no-outline'); window.dispatchEvent(new Event('resize')); });
    $('[data-banner] [data-close]')?.addEventListener('click', () => banner(''));
    $('[data-take]')?.addEventListener('click', () => { sessionStorage.setItem('ams-doc-take', config.urls.lock); window.location.reload(); });
    $('[data-note] button')?.addEventListener('click', () => note(''));
    const title = $('[data-title]');
    if (title?.tagName === 'INPUT') {
        title.addEventListener('change', () => rename(title));
        title.addEventListener('keydown', (event) => { event.stopPropagation(); if (event.key === 'Enter') title.blur(); });
    }
    document.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && !event.altKey && event.key.toLowerCase() === 's') { event.preventDefault(); event.stopPropagation(); save(); }
    }, true);
    window.addEventListener('beforeunload', (event) => {
        if (!state.dirty) return;
        event.preventDefault();
        event.returnValue = '';
    });
    window.addEventListener('pagehide', release);
    start();
}
