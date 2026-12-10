// Editor Word & Excel lengkap (ONLYOFFICE / Euro-Office, AGPL-3.0) untuk .docx, .xlsx, .xls, .csv. Berjalan penuh di
// browser: berkas mesin dari server AMS sendiri (App\Support\OfficeEngine), konversi di x2t-worker.js, dan "server"
// ONLYOFFICE ditirukan di sini. Isi file hanya dikirim ke server AMS saat disimpan. Pasang: php artisan office:install.
import { csvSeparator, csvToXlsx, repairXlsx, xlsxToCsv } from './office-fix';
import { attachShortcuts } from './office-shortcuts';

const READY_TIMEOUT = 120000;

// Disembunyikan: fitur yang butuh server ONLYOFFICE (bandingkan, gabung, surat massal, data dari teks, kata sandi file,
// tanda tangan), dan status simpan milik mesin — status yang benar ada di bilah atas AMS
const HIDDEN = ['#label-action', '#slot-btn-compare', '#slot-btn-combine', '#slot-btn-text-from-file', '#slot-btn-mailrecepients', '#id-right-menu-mail-merge',
    '#slot-btn-data-from-text', '#slot-btn-signature', '#slot-btn-add-password', '#slot-btn-macros', '#slot-btn-plugins'].join(',') + '{display:none!important}';

/* ---------------- Konversi (worker) ---------------- */

let worker = null;
let serial = 0;
const waiting = new Map();

function dropWorker(message) {
    worker?.terminate();
    worker = null;
    waiting.forEach(({ reject }) => reject(new Error(message)));
    waiting.clear();
}

function convert(job) {
    if (!worker) {
        worker = new Worker(new URL('./x2t-worker.js', import.meta.url));
        worker.onmessage = ({ data }) => {
            const entry = waiting.get(data.id);
            waiting.delete(data.id);
            if (!data.error) { entry?.resolve(data.result); return; }
            entry?.reject(Object.assign(new Error(data.error), { code: data.code }));
            dropWorker(data.error); // memori wasm tidak dapat dipercaya setelah gagal: mulai dari pekerja baru
        };
        worker.onerror = (event) => dropWorker(event.message || 'Mesin konversi berhenti.');
    }

    return new Promise((resolve, reject) => {
        const id = ++serial;
        waiting.set(id, { resolve, reject });
        worker.postMessage({ id, job });
    });
}

function loadScript(src) {
    if (window.DocsAPI) return Promise.resolve();

    return new Promise((resolve, reject) => {
        document.head.append(Object.assign(document.createElement('script'), { src, onload: resolve, onerror: () => reject(new Error('Mesin editor tidak dapat dimuat.')) }));
    });
}

/* ---------------- Gambar ---------------- */

const pickFiles = (accept) => new Promise((resolve) => {
    const input = Object.assign(document.createElement('input'), { type: 'file', accept });
    input.addEventListener('change', () => resolve([...input.files]));
    input.addEventListener('cancel', () => resolve([]));
    input.click();
});
const IMAGES = { 'image/png': 'png', 'image/jpeg': 'jpg', 'image/gif': 'gif', 'image/bmp': 'bmp' };

/** Hanya format yang dikenal Word/Excel; webp, svg, dan lainnya diubah ke PNG. */
async function normalizeImage(blob) {
    if (IMAGES[blob.type]) return blob;
    const url = URL.createObjectURL(blob);
    try {
        const image = Object.assign(new Image(), { src: url });
        await image.decode();
        const canvas = Object.assign(document.createElement('canvas'), { width: image.naturalWidth || 600, height: image.naturalHeight || 400 });
        canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);

        return await new Promise((resolve) => canvas.toBlob(resolve, 'image/png'));
    } finally { URL.revokeObjectURL(url); }
}

export async function mount({ el, bytes, extension, title, author, userId, canEdit, engine: base, onDirty, onSave, note, outline }) {
    const isSheet = ['xlsx', 'xls', 'csv'].includes(extension);
    const original = extension === 'xlsx' ? bytes.slice(0) : null;
    const separator = extension === 'csv' ? csvSeparator(bytes) : null;

    const [opened] = await Promise.all([
        (async () => convert({ base, data: extension === 'csv' ? await csvToXlsx(bytes) : bytes, from: extension === 'csv' ? 'xlsx' : extension, to: 'bin' }))(),
        loadScript(base + 'web-apps/apps/api/documents/api.js'),
    ]);

    let editor = null;
    let ready = false;
    const frame = () => editor.getIframe()?.contentWindow;
    const api = () => frame()?.editor || frame()?.editorCell;

    const media = {}; // nama berkas gambar -> isi
    const urls = {}; // nama berkas gambar -> alamat blob
    const put = (name, data) => { media[name] = data; urls[name] = URL.createObjectURL(new Blob([data])); return urls[name]; };
    Object.entries(opened.media).forEach(([name, data]) => put(name, data));
    let counter = 0;
    const addBlob = async (source) => {
        const blob = await normalizeImage(source);
        const name = `ams-${Date.now()}-${++counter}.${IMAGES[blob.type] || 'png'}`;
        const url = put(name, await blob.arrayBuffer());
        frame().AscCommon.g_oDocumentUrls.addImageUrl(name, url);

        return { name, url };
    };
    const collectMedia = async () => {
        for (const [path, url] of Object.entries(frame().AscCommon.g_oDocumentUrls.getUrls() || {})) {
            const name = path.replace(/^media\//, '');
            if (media[name] || name.includes('/') || !/^(blob:|data:)/.test(url)) continue;
            try { media[name] = await (await fetch(url)).arrayBuffer(); } catch (e) { /* alamat sudah tidak berlaku */ }
        }

        return media;
    };
    const usedFonts = async () => {
        const { fontInfos, fontFiles } = api().FontLoader;
        const out = {};
        const jobs = fontInfos.filter((font) => font.NeedStyles).flatMap((font) => [['indexR', ''], ['indexB', '_Bold'], ['indexI', '_Italic'], ['indexBI', '_Bold_Italic']].map(async ([key, suffix]) => {
            const file = font[key] >= 0 ? fontFiles[font[key]] : null;
            if (!file) return;
            const response = await fetch(base + 'fonts/' + String(file.Id).replace(/^\//, ''));
            if (response.ok) out[font.Name + suffix + '.ttf'] = await response.arrayBuffer();
        }));
        await Promise.allSettled(jobs);

        return out;
    };

    /* ---------------- Antarmuka yang dipanggil mesin (window.parent.APP) ---------------- */
    let pdfRequest = null;
    window.APP = {
        urlArgs: '',
        AddImage: async (done) => { const [file] = await pickFiles('image/*'); if (file) done(await addBlob(file)); },
        UploadImageFiles: async (files, id, user, jwt, done) => {
            const out = [];
            for (const file of files) { try { out.push((await addBlob(file)).url); } catch (e) { console.error(e); } }
            done(out.length ? null : -4, out);
        },
        getImageURL: (name, done) => done(urls[name] || ''),
        printPdf: async (container, done) => {
            const request = pdfRequest;
            pdfRequest = null;
            try {
                const { data } = await convert({ base, data: api().asc_nativeGetFile(), pdf: container.data, from: 'bin', to: 'pdf', media: await collectMedia(), fonts: await usedFonts() });
                if (request) { done(null); request.resolve(data); return; }
                done({ type: 'save', status: 'ok', data: URL.createObjectURL(new Blob([data], { type: 'application/pdf' })), filetype: 'pdf' });
            } catch (error) {
                console.error(error);
                done(null);
                if (request) request.reject(error); else window.amsAlert?.('Dokumen tidak dapat dicetak: ' + error.message);
            }
        },
        onFastChange() {}, remoteTheme() {}, changeTheme() {},
        openURL: (url) => { if (/^(https?|mailto):/i.test(url)) window.open(url, '_blank', 'noopener'); },
    };

    /* ---------------- "Server" tiruan: satu pengguna, satu berkas ---------------- */
    let batch = 0;
    let flushed = null;
    const id = String(userId || 1);
    const me = { id: id + '1', idOriginal: id, username: author, indexUser: 1, connectionId: 'ams', isCloseCoAuthoring: false, view: !canEdit };
    const send = (message) => editor.sendMessageToOO(message);
    const settle = () => setTimeout(() => flushed?.(), 40);
    const images = async (list) => Promise.all([].concat(list || []).map(async (item) => {
        try {
            if (/^(data:image|blob:)/.test(item)) { const { name, url } = await addBlob(await (await fetch(item)).blob()); return { path: 'media/' + name, url }; }
            if (urls[item]) return { path: 'media/' + item, url: urls[item] };
        } catch (e) { /* gambar tidak terbaca */ }

        return { path: '', url: 'error' };
    }));
    const onMessage = async (message) => {
        if (message.type === 'isSaveLock') send({ type: 'saveLock', saveLock: false });
        else if (message.type === 'saveChanges') {
            if (ready && canEdit) onDirty();
            send({ type: 'unSaveLock', index: ++batch, time: Date.now() });
            settle();
        } else if (message.type === 'unLockDocument') {
            if (message.isSave) { send({ type: 'unSaveLock', time: -1, index: -1 }); settle(); }
            if (message.releaseLocks) send({ type: 'releaseLock', locks: {} });
        } else if (message.type === 'getLock') {
            const locks = {};
            (message.block || []).forEach((block) => { locks[typeof block === 'string' ? block : block.guid || JSON.stringify(block)] = { time: Date.now(), user: me.id, block }; });
            send({ type: 'getLock', locks });
        } else if (message.type === 'getMessages') send({ type: 'message' });
        else if (message.type === 'forceSaveStart') { // tombol Simpan / Ctrl+S di dalam editor
            const time = Date.now();
            send({ type: 'forceSaveStart', messages: { code: 0, time } });
            const success = await onSave() !== false;
            send({ type: 'forceSave', messages: { type: 1, time, start: false, success } });
        } else if (message.type === 'openDocument') { // gambar dari papan klip / alamat; perintah server lain tidak tersedia
            const command = message.message || {};
            send({ type: 'documentOpen', data: command.c === 'imgurls' ? { type: 'imgurls', status: 'ok', data: { urls: await images(command.data), error: 0 } } : { type: command.c, status: 'err', data: '-1' } });
        }
    };

    /* ---------------- Editor ---------------- */
    const holder = Object.assign(document.createElement('div'), { id: 'ams-office' });
    el.replaceChildren(holder);
    const dark = document.documentElement.classList.contains('dark');
    // Nama rumus tetap bahasa Inggris seperti Excel di kantor (SUM, DAYS, …), bukan terjemahan
    try { localStorage.setItem('sse-settings-func-locale', 'en'); } catch (e) { /* penyimpanan browser dimatikan */ }
    await new Promise((resolve, reject) => {
        const timer = setTimeout(() => reject(new Error('Editor tidak merespons.')), READY_TIMEOUT);
        editor = new window.DocsAPI.DocEditor(holder.id, {
            width: '100%', height: '100%', type: 'desktop', documentType: isSheet ? 'cell' : 'word',
            document: {
                fileType: isSheet ? 'xlsx' : 'docx', key: 'ams' + Date.now(), title, url: URL.createObjectURL(new Blob([opened.data])),
                permissions: { edit: canEdit, download: false, print: true, copy: true, comment: canEdit, review: canEdit, chat: false, protect: true },
            },
            editorConfig: {
                lang: 'id', region: 'id-ID', mode: canEdit ? 'edit' : 'view', user: { id, name: author }, coEditing: { mode: 'fast', change: false },
                customization: {
                    forcesave: true, autosave: true, chat: false, plugins: false, macros: false, macrosMode: 'disable', feedback: false, help: false, about: true,
                    compactHeader: true, toolbarHideFileName: true, hideRightMenu: true, unit: 'cm', uiTheme: dark ? 'theme-night' : 'theme-white',
                    features: { featuresTips: false },
                },
            },
            events: {
                onDocumentReady: () => { clearTimeout(timer); resolve(); },
                onError: ({ data }) => {
                    console.error('ONLYOFFICE', JSON.stringify(data));
                    if (!ready) { clearTimeout(timer); reject(new Error(data?.errorDescription || 'Editor gagal membuka file.')); }
                },
                onDocumentStateChange: ({ data }) => { if (data && ready && canEdit) onDirty(); },
            },
        });
        editor.connectMockServer({ getParticipants: () => ({ index: 1, list: [me] }), getInitialChanges: () => [], getImageURL: async (name) => urls[name] || '', onMessage });
    });
    ready = true;
    const inner = editor.getIframe();
    inner.title = title;
    editor.injectCSS(HIDDEN);
    outline?.replaceChildren();
    note('');
    // Papan ketik ke dokumen, kecuali pengguna sedang mengetik di kolom lain (mis. nama file)
    const focus = () => {
        if (document.activeElement?.matches('input, textarea, select, [contenteditable="true"]')) return;
        frame().focus();
        api().asc_enableKeyEvents?.(true);
    };
    focus();
    attachShortcuts(frame(), api(), isSheet, onSave);

    /** Perubahan yang masih di penyangga mesin dikirim dulu, supaya hasil simpan = yang tampil di layar. */
    async function flush() {
        if (isSheet) { try { api().asc_closeCellEditor(); } catch (e) { /* tidak sedang mengetik di sel */ } }
        if (!api().asc_isDocumentCanSave?.()) return;
        await new Promise((resolve) => {
            const timer = setTimeout(() => { flushed = null; resolve(); }, 2500);
            flushed = () => { clearTimeout(timer); flushed = null; resolve(); };
            api().asc_Save(true);
        });
    }

    return {
        async getBytes(onSnapshot) {
            if (canEdit) await flush();
            const data = api().asc_nativeGetFile();
            onSnapshot?.();
            if (!data) throw new Error('Isi dokumen tidak dapat dibaca.');
            const result = await convert({ base, data, from: 'bin', to: isSheet ? 'xlsx' : 'docx', media: await collectMedia() });
            if (!isSheet) return result.data;
            const fixed = await repairXlsx(result.data, original);

            return extension === 'csv' ? xlsxToCsv(fixed, separator) : fixed;
        },
        getPdf: () => new Promise((resolve, reject) => {
            const { Asc } = frame();
            pdfRequest = { resolve, reject };
            api().asc_DownloadAs(new Asc.asc_CDownloadOptions(Asc.c_oAscFileType.PDF));
        }),
        focus, api, frame, editor,
    };
}
