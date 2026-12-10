// Editor format surat (backend Super Admin, resources/views/backend/formats/editor.blade.php): kertas tampil seperti aslinya
// dan diedit langsung dengan TinyMCE. Kertas terdiri dari tiga wilayah yang dapat diedit: kop, isi, dan kaki halaman.
// Kotak data   : <span|div class="fmt-field" data-f="kunci" [data-empty] [data-opt]>
// Pengulangan  : data-repeat="kunci" [data-break="between"] pada baris tabel / tabel / blok
// Syarat tampil: data-if="kunci" / data-unless="kunci"
// Isi yang disimpan dibersihkan lagi di server (App\Support\Formats\Sanitizer).

const ZONES = { header: 'fmt-head', body: 'fmt-body', footer: 'fmt-foot' };
const escapeHtml = (text) => String(text).replace(/[&<>"]/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[char]));

const CONTENT_CSS = `
    html { background: #e5e7eb; }
    body { margin: 0; padding: 18px; background: #e5e7eb; }
    .fmt-sheet { box-shadow: 0 1px 8px rgba(15, 23, 42, .22); }
    .fmt-zone { outline: 1px dashed #cbd5e1; outline-offset: -1px; }
    .fmt-zone:focus { outline-color: #38bdf8; }
    .fmt-head.is-off, .fmt-foot.is-off { opacity: .35; background: repeating-linear-gradient(45deg, #f8fafc 0 6px, #eef2f7 6px 12px); }
    .fmt-field { padding: 0 2px; border-radius: 3px; background: #dbeafe; color: #1e40af; box-shadow: inset 0 0 0 1px #93c5fd; cursor: pointer; white-space: nowrap; }
    div.fmt-field { display: block; white-space: normal; text-indent: 0; }
    .fmt-field[data-mce-selected] { box-shadow: inset 0 0 0 2px #2563eb; outline: 0 !important; }
    [data-repeat] { outline: 1.5px dashed #f59e0b; outline-offset: 1px; }
    tr[data-repeat] > td { box-shadow: inset 0 0 0 999px rgba(251, 191, 36, .1); }
    [data-if], [data-unless] { outline: 1px dotted #9333ea; outline-offset: 1px; }
    .doc-break, .lhp-break { border-top: 1px dashed #94a3b8 !important; }
    td:empty::after { content: ' '; }
    table:not([class]), table:not([class]) td { border: 1px dashed #cbd5e1; }
`;

window.formatEditor = (config) => {
    // Di luar data Alpine: objek editor tidak boleh dijadikan reaktif
    let editor = null;
    let loading = false;
    const contents = { header: config.content.header, footer: config.content.footer, parts: { ...config.content.parts } };

    const chip = (key, empty = null, option = null) => {
        const field = config.fields[key];
        const tag = field.block ? 'div' : 'span';

        return `<${tag} class="fmt-field" data-f="${key}"${empty !== null ? ` data-empty="${escapeHtml(empty)}"` : ''}${option ? ` data-opt="${escapeHtml(option)}"` : ''}>${escapeHtml(field.short || field.label)}</${tag}>`;
    };

    return {
        config,
        parts: config.parts,
        part: Object.keys(config.parts)[0],
        settings: config.settings,
        name: window.fmtDraftMeta?.name || '',
        note: window.fmtDraftMeta?.note || '',
        sides: [['top', 'Atas'], ['right', 'Kanan'], ['bottom', 'Bawah'], ['left', 'Kiri']],
        search: '',
        used: {},
        missing: [],
        dirty: false,
        saving: false,
        importing: false,
        previewUrl: '',
        savedAt: '',

        init() {
            this.settings.parts = this.settings.parts && !Array.isArray(this.settings.parts) ? this.settings.parts : {};
            Object.keys(this.parts).forEach((key) => {
                const own = this.settings.parts[key] || {};
                this.settings.parts[key] = { orientation: '', header: '', footer: '', restart: false, ...own, margin: { top: '', right: '', bottom: '', left: '', ...(own.margin || {}) } };
            });
            window.addEventListener('beforeunload', (event) => { if (this.dirty) { event.preventDefault(); event.returnValue = ''; } });
            this.start();
        },

        get status() {
            if (this.saving) return 'Menyimpan…';
            if (this.dirty) return 'Ada perubahan yang belum disimpan';

            return this.savedAt ? 'Tersimpan ' + this.savedAt : 'Draft';
        },

        partSettings() { return this.settings.parts[this.part]; },

        /* ---------------- Data sistem ---------------- */
        groups() {
            const needle = this.search.trim().toLowerCase();
            const groups = new Map();
            Object.entries(this.config.fields).forEach(([key, field]) => {
                if (needle && !(field.label + ' ' + field.group).toLowerCase().includes(needle)) return;
                if (!groups.has(field.group)) groups.set(field.group, { name: field.group, fields: [] });
                groups.get(field.group).fields.push({ key, ...field });
            });

            return [...groups.values()];
        },

        insertField(key) {
            if (!editor) return;
            editor.focus();
            const node = editor.selection.getNode();
            if (!node.closest?.('.fmt-zone')) {
                window.amsAlert('Klik dahulu tempat data akan disisipkan pada kertas.', { title: 'Pilih posisi', tone: 'info' });

                return;
            }
            const loop = key.includes('.') ? key.split('.')[0] : null;
            if (loop && !node.closest(`[data-repeat="${loop}"]`)) {
                window.amsAlert(`“${this.config.fields[key].label}” hanya terisi di dalam bagian yang diulang untuk ${this.config.loops[loop]?.label}. Letakkan di dalam garis oranye, atau pakai tombol Ulangi pada baris / blok ini.`, { title: 'Data di luar pengulangan', tone: 'warning' });
            }
            editor.undoManager.transact(() => editor.insertContent(chip(key, null, null) + (this.config.fields[key].block ? '' : '&#8203;')));
            this.changed();
        },

        /* ---------------- Editor ---------------- */
        start() {
            const self = this;
            const stacks = Object.entries(config.fonts).map(([name, stack]) => `${name}=${stack.replace(/"/g, "'")}`).join('; ');
            window.tinymce.init({
                target: this.$refs.editor,
                base_url: config.urls.tinymce,
                suffix: '.min',
                license_key: 'gpl',
                language: 'id',
                skin: document.documentElement.classList.contains('dark') ? 'oxide-dark' : 'oxide',
                content_css: false,
                content_style: config.css + CONTENT_CSS,
                body_class: config.rootClass + ' fmt-doc-editor',
                height: '100%',
                resize: false,
                menubar: false,
                statusbar: true,
                elementpath: true,
                branding: false,
                promotion: false,
                plugins: 'lists advlist table link image searchreplace code charmap',
                toolbar: [
                    'undo redo | fontfamily fontsize lineheight | bold italic underline strikethrough forecolor backcolor | alignleft aligncenter alignright alignjustify | removeformat',
                    'bullist numlist outdent indent | table image hr fmtbreak charmap | fmtrepeat fmtcondition | searchreplace code',
                ],
                toolbar_mode: 'wrap',
                font_family_formats: stacks,
                font_size_formats: '7pt 7.5pt 8pt 8.5pt 9pt 9.5pt 10pt 10.5pt 11pt 12pt 13pt 14pt 15pt 16pt 18pt 20pt 24pt 28pt 32pt',
                line_height_formats: '1 1.15 1.2 1.3 1.35 1.5 1.75 2',
                editable_root: false,
                editable_class: 'fmt-zone',
                noneditable_class: 'fmt-field',
                valid_elements: '*[*]',
                extended_valid_elements: 'div[*],span[*],td[*],p[*]',
                verify_html: false,
                entity_encoding: 'raw',
                convert_urls: false,
                indentation: '5mm',
                indent_use_margin: true,
                object_resizing: 'img,table',
                table_use_colgroups: true,
                table_default_attributes: { class: 'fmt-grid' },
                table_default_styles: { 'border-collapse': 'collapse', width: '100%' },
                table_toolbar: 'tableprops tabledelete | tableinsertrowbefore tableinsertrowafter tabledeleterow | tableinsertcolbefore tableinsertcolafter tabledeletecol | tablemergecells tablesplitcells | tablecellprops tablerowprops',
                contextmenu: 'table image',
                automatic_uploads: true,
                paste_data_images: true,
                image_dimensions: true,
                images_upload_handler: (blob) => this.uploadImage(blob.blob(), blob.filename()),
                file_picker_types: 'image',
                file_picker_callback: (callback) => {
                    const input = Object.assign(document.createElement('input'), { type: 'file', accept: '.png,.jpg,.jpeg,.gif,.webp' });
                    input.onchange = () => this.uploadImage(input.files[0], input.files[0].name)
                        .then((url) => callback(url, { alt: input.files[0].name }))
                        .catch((error) => window.amsAlert(error.message || error, { tone: 'warning' }));
                    input.click();
                },
                paste_postprocess: (instance, args) => window.amsCleanPaste?.(args.node),
                setup(instance) {
                    editor = instance;
                    const icon = (name, path) => instance.ui.registry.addIcon(name, `<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${path}</svg>`);
                    icon('fmt-repeat', '<path d="M17 2l4 4-4 4"/><path d="M3 11V9a3 3 0 0 1 3-3h15"/><path d="M7 22l-4-4 4-4"/><path d="M21 13v2a3 3 0 0 1-3 3H3"/>');
                    icon('fmt-condition', '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/>');
                    icon('fmt-break', '<path d="M4 4v5h16V4M4 20v-5h16v5M2 12h3M8 12h3M13 12h3M19 12h3"/>');
                    instance.ui.registry.addButton('fmtrepeat', { icon: 'fmt-repeat', text: 'Ulangi', tooltip: 'Ulangi baris / tabel / blok ini untuk setiap butir data', onAction: () => self.repeatDialog() });
                    instance.ui.registry.addButton('fmtcondition', { icon: 'fmt-condition', text: 'Syarat', tooltip: 'Tampilkan bagian ini hanya bila datanya ada / kosong', onAction: () => self.conditionDialog() });
                    instance.ui.registry.addButton('fmtbreak', { icon: 'fmt-break', tooltip: 'Mulai halaman baru dari paragraf / blok ini', onAction: () => self.toggleBreak() });
                    instance.on('init', () => self.load());
                    instance.on('input change undo redo ExecCommand SetContent', () => self.changed());
                    instance.on('dblclick', (event) => { const field = event.target.closest?.('.fmt-field'); if (field) self.fieldDialog(field); });
                    instance.addShortcut('meta+s', 'Simpan', () => self.save());
                },
            });
        },

        uploadImage(blob, name) {
            const form = new FormData();
            form.append('file', blob, name || 'gambar.png');

            return fetch(config.urls.image, { method: 'POST', body: form, headers: this.headers() })
                .then(async (response) => {
                    const data = await response.json().catch(() => ({}));
                    if (!response.ok) throw new Error(data.errors ? Object.values(data.errors).flat()[0] : data.message || 'Gambar gagal diunggah.');

                    return data.location;
                });
        },

        headers(json = false) {
            return { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, ...(json ? { 'Content-Type': 'application/json' } : {}) };
        },

        // Kertas pada editor: kop, isi bagian yang dibuka, dan kaki
        load() {
            loading = true;
            const zone = (name, html, cls = '') => `<div class="fmt-zone ${ZONES[name]}${cls ? ' ' + cls : ''}" data-zone="${name}">${html || '<p><br></p>'}</div>`;
            editor.setContent(`<section class="fmt-sheet">${zone('header', contents.header)}${zone('body', contents.parts[this.part], config.bodyClasses[this.part])}${zone('footer', contents.footer)}</section>`);
            editor.undoManager.clear();
            this.layout(false);
            this.refreshUsed();
            // Kejadian "change" dari pemuatan isi datang belakangan: belum dihitung sebagai perubahan
            setTimeout(() => { loading = false; }, 300);
        },

        zones() {
            const root = new DOMParser().parseFromString(editor.getContent(), 'text/html');
            const result = {};
            Object.keys(ZONES).forEach((name) => {
                const zone = root.querySelector(`[data-zone="${name}"]`);
                if (!zone) return;
                // Wilayah kosong (satu paragraf kosong) disimpan kosong
                const blank = !zone.textContent.replace(/[\s ​]/g, '') && !zone.querySelector('img, table, hr, .fmt-field');
                result[name] = blank ? '' : zone.innerHTML.replace(/​/g, '').trim();
            });

            return result;
        },

        // Simpan isi kertas yang tampil ke penampung; false bila struktur kertas rusak (mis. lewat Kode HTML)
        pull() {
            const zones = this.zones();
            if (!('header' in zones && 'body' in zones && 'footer' in zones)) return false;
            contents.header = zones.header;
            contents.footer = zones.footer;
            contents.parts[this.part] = zones.body;

            return true;
        },

        async setPart(key) {
            if (key === this.part) return;
            if (!this.pull()) return this.broken();
            this.part = key;
            this.load();
        },

        broken() {
            window.amsAlert('Susunan kertas (kop / isi / kaki) terhapus. Tekan Undo (Ctrl+Z) lalu coba lagi.', { title: 'Susunan kertas rusak', tone: 'warning' });
        },

        changed() {
            if (loading || !editor?.initialized) return;
            this.dirty = true;
            clearTimeout(this.usedTimer);
            this.usedTimer = setTimeout(() => this.refreshUsed(), 400);
        },

        refreshUsed() {
            if (!editor?.initialized) return;
            const used = {};
            const loops = {};
            const scan = (root) => {
                root.querySelectorAll('[data-f]').forEach((el) => { used[el.dataset.f] = true; });
                root.querySelectorAll('[data-repeat]').forEach((el) => { loops[el.dataset.repeat] = true; });
            };
            scan(editor.getBody());
            Object.entries(contents.parts).forEach(([key, html]) => { if (key !== this.part) scan(new DOMParser().parseFromString(html || '', 'text/html')); });
            this.used = used;
            this.missing = [
                ...Object.entries(config.loops).filter(([key, loop]) => loop.required && !loops[key]).map(([, loop]) => 'Pengulangan: ' + loop.label),
                ...Object.entries(config.fields).filter(([key, field]) => field.required && !used[key]).map(([, field]) => field.group + ' · ' + field.label),
            ];
        },

        /* ---------------- Pengaturan halaman ---------------- */
        page() {
            const own = this.settings.parts[this.part] || {};
            const margin = Object.fromEntries(this.sides.map(([side]) => [side, own.margin?.[side] === '' || own.margin?.[side] == null ? this.settings.margin[side] : own.margin[side]]));

            return { ...this.settings, orientation: own.orientation || this.settings.orientation, header: own.header || this.settings.header, footer: own.footer || this.settings.footer, margin };
        },

        layout(mark = true) {
            if (mark) this.dirty = true;
            const sheet = editor?.getBody()?.querySelector('.fmt-sheet');
            if (!sheet) return;
            const page = this.page();
            const [short, long] = config.papers[page.paper] || config.papers.A4;
            const [width, height] = page.orientation === 'landscape' ? [long, short] : [short, long];
            const set = (name, value) => sheet.style.setProperty('--fmt-' + name, value);
            set('w', width + 'mm');
            set('h', height + 'mm');
            Object.entries({ mt: 'top', mr: 'right', mb: 'bottom', ml: 'left' }).forEach(([name, side]) => set(name, (Number(page.margin[side]) || 0) + 'mm'));
            set('ht', (Number(page.header_top) || 0) + 'mm');
            set('fb', (Number(page.footer_bottom) || 0) + 'mm');
            set('font', config.fonts[page.font] || config.fonts.Arial);
            set('size', (Number(page.size) || 11) + 'pt');
            set('line', String(Number(page.line) || 1.15));
            sheet.querySelector('.fmt-head')?.classList.toggle('is-off', page.header === 'none');
            sheet.querySelector('.fmt-foot')?.classList.toggle('is-off', page.footer === 'none');
        },

        /* ---------------- Dialog ---------------- */
        fieldDialog(element) {
            const key = element.dataset.f;
            const field = config.fields[key];
            if (!field) return;
            editor.windowManager.open({
                title: field.label,
                body: { type: 'panel', items: [
                    { type: 'htmlpanel', html: `<p style="margin-bottom:8px;font-size:13px">Data sistem: <b>${escapeHtml(field.group)} · ${escapeHtml(field.label)}</b></p>` },
                    { type: 'input', name: 'empty', label: 'Teks bila datanya kosong (boleh dikosongkan)' },
                    ...(field.option ? [{ type: 'input', name: 'option', label: field.option }] : []),
                ] },
                initialData: { empty: element.dataset.empty ?? field.empty ?? '', ...(field.option ? { option: element.dataset.opt || '' } : {}) },
                buttons: [{ type: 'cancel', text: 'Batal' }, { type: 'submit', text: 'Simpan', buttonType: 'primary' }],
                onSubmit: (dialog) => {
                    const data = dialog.getData();
                    editor.undoManager.transact(() => {
                        if (data.empty === (field.empty ?? '')) element.removeAttribute('data-empty'); else element.setAttribute('data-empty', data.empty);
                        if (field.option) { if (data.option) element.setAttribute('data-opt', data.option); else element.removeAttribute('data-opt'); }
                    });
                    this.changed();
                    dialog.close();
                },
            });
        },

        // Elemen yang dapat diulang / diberi syarat dari posisi kursor
        targets() {
            const node = editor.selection.getNode();
            const zone = node.closest('.fmt-zone');
            if (!zone || node === zone) return [];
            const list = [];
            const add = (value, text, el) => { if (el && zone.contains(el) && el !== zone) list.push({ value, text, el }); };
            add('row', 'Baris tabel ini', node.closest('tr'));
            add('table', 'Tabel ini', node.closest('table'));
            let block = node.closest('p, div, h1, h2, h3, h4, li, blockquote');
            while (block && (block.classList.contains('fmt-field') || block.closest('.fmt-field'))) block = block.parentElement.closest('p, div, h1, h2, h3, h4, li, blockquote');
            add('block', 'Paragraf / blok ini', block);
            const outer = block?.parentElement?.closest('div');
            add('outer', 'Blok pembungkusnya', outer);
            const current = node.closest('[data-repeat], [data-if], [data-unless]');
            add('current', 'Bagian bergaris di sekitar kursor', current);

            return list;
        },

        targetDialog(title, items, initial, apply) {
            const targets = this.targets();
            if (!targets.length) {
                window.amsAlert('Letakkan kursor pada baris tabel atau paragraf yang dimaksud.', { title: 'Pilih bagian', tone: 'info' });

                return;
            }
            const current = targets.find((target) => target.value === 'current');
            editor.windowManager.open({
                title,
                body: { type: 'panel', items: [{ type: 'listbox', name: 'target', label: 'Bagian', items: targets.map(({ value, text }) => ({ value, text })) }, ...items] },
                initialData: { target: current ? 'current' : targets[0].value, ...initial(current?.el) },
                buttons: [{ type: 'cancel', text: 'Batal' }, { type: 'submit', text: 'Terapkan', buttonType: 'primary' }],
                onSubmit: (dialog) => {
                    const data = dialog.getData();
                    editor.undoManager.transact(() => apply(targets.find((target) => target.value === data.target).el, data));
                    this.changed();
                    dialog.close();
                },
            });
        },

        repeatDialog() {
            if (!Object.keys(config.loops).length) {
                window.amsAlert('Jenis surat ini tidak memiliki data yang diulang.', { tone: 'info' });

                return;
            }
            this.targetDialog('Ulangi untuk setiap butir data', [
                { type: 'listbox', name: 'loop', label: 'Diulang untuk setiap', items: [...Object.entries(config.loops).map(([value, loop]) => ({ value, text: loop.label })), { value: '', text: '(jangan diulang)' }] },
                { type: 'checkbox', name: 'break', label: 'Butir berikutnya mulai di halaman baru' },
            ], (el) => ({ loop: el?.dataset.repeat || Object.keys(config.loops)[0], break: el?.dataset.break === 'between' }), (el, data) => {
                if (data.loop) el.setAttribute('data-repeat', data.loop); else el.removeAttribute('data-repeat');
                if (data.loop && data.break) el.setAttribute('data-break', 'between'); else el.removeAttribute('data-break');
            });
        },

        conditionDialog() {
            const options = [
                ...Object.entries(config.loops).map(([value, loop]) => ({ value, text: 'Daftar: ' + loop.label })),
                ...Object.entries(config.fields).map(([value, field]) => ({ value, text: field.group + ' · ' + field.label })),
            ];
            this.targetDialog('Syarat tampil', [
                { type: 'listbox', name: 'mode', label: 'Tampilkan', items: [{ value: 'always', text: 'Selalu' }, { value: 'if', text: 'Bila data ada isinya' }, { value: 'unless', text: 'Bila data kosong' }] },
                { type: 'listbox', name: 'key', label: 'Data', items: options },
            ], (el) => ({ mode: el?.dataset.if ? 'if' : el?.dataset.unless ? 'unless' : 'if', key: el?.dataset.if || el?.dataset.unless || options[0].value }), (el, data) => {
                el.removeAttribute('data-if');
                el.removeAttribute('data-unless');
                if (data.mode !== 'always') el.setAttribute('data-' + data.mode, data.key);
            });
        },

        toggleBreak() {
            const block = this.targets().find((target) => target.value === 'table' || target.value === 'block')?.el;
            if (!block) return;
            editor.undoManager.transact(() => editor.dom.toggleClass(block, 'doc-break'));
            this.changed();
        },

        /* ---------------- Simpan, pratinjau, aktifkan, import ---------------- */
        payload() {
            const settings = JSON.parse(JSON.stringify(this.settings));
            Object.values(settings.parts).forEach((part) => {
                ['orientation', 'header', 'footer'].forEach((key) => { if (!part[key]) delete part[key]; });
                Object.keys(part.margin).forEach((side) => { if (part.margin[side] === '' || part.margin[side] == null) delete part.margin[side]; });
                if (!part.restart) delete part.restart;
            });

            return { name: this.name.trim(), note: this.note, settings, content: contents };
        },

        async save() {
            if (this.saving || !editor?.initialized) return false;
            if (!this.pull()) { this.broken(); return false; }
            this.saving = true;
            try {
                const response = await fetch(config.urls.save, { method: 'PUT', headers: this.headers(true), body: JSON.stringify(this.payload()) });
                const data = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(response.status === 419 ? 'Sesi berakhir. Muat ulang halaman lalu coba lagi.' : data.errors ? Object.values(data.errors).flat()[0] : data.message || 'Gagal menyimpan.');
                this.dirty = false;
                this.savedAt = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
                this.refreshUsed();

                return true;
            } catch (error) {
                window.amsAlert(error.message, { title: 'Belum tersimpan', tone: 'warning' });

                return false;
            } finally {
                this.saving = false;
            }
        },

        async preview() {
            if (await this.save()) this.previewUrl = config.urls.preview + '?t=' + Date.now();
        },

        async publish() {
            if (!(await this.save())) return;
            if (this.missing.length) {
                window.amsAlert('Masih ada data wajib yang belum dipasang pada dokumen:\n\n' + this.missing.map((item) => '• ' + item).join('\n'), { title: 'Belum dapat diaktifkan', tone: 'warning' });

                return;
            }
            const ok = await window.amsConfirm('Aktifkan format ini? Seluruh dokumen yang belum disetujui langsung memakai format baru. Dokumen yang sudah disetujui tidak berubah.', { title: 'Aktifkan format', okLabel: 'Ya, Aktifkan', tone: 'warning' });
            if (ok) this.$refs.publishForm.submit();
        },

        async importWord(event) {
            const file = event.target.files[0];
            event.target.value = '';
            if (!file) return;
            const many = Object.keys(this.parts).length > 1;
            const ok = await window.amsConfirm(`Isi ${many ? `bagian “${this.parts[this.part]}”` : 'kertas'} pada editor akan diganti dengan isi “${file.name}”. Draft yang tersimpan baru berubah setelah Simpan Draft.`, { title: 'Import Word', okLabel: 'Ya, Import', tone: 'warning' });
            if (!ok) return;
            this.importing = true;
            try {
                const form = new FormData();
                form.append('file', file);
                const response = await fetch(config.urls.import, { method: 'POST', headers: this.headers(), body: form });
                const data = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(data.errors ? Object.values(data.errors).flat()[0] : data.message || 'Berkas Word tidak dapat dibaca.');
                this.pull();
                contents.parts[this.part] = data.body;
                const keepParts = this.settings.parts;
                if (many) {
                    // Laporan: hanya bagian yang dibuka; kop & kaki diganti bila file Word memilikinya
                    const own = keepParts[this.part];
                    Object.assign(own, { orientation: data.settings.orientation });
                    this.sides.forEach(([side]) => { own.margin[side] = data.settings.margin[side]; });
                    if (data.header) contents.header = data.header;
                    if (data.footer) contents.footer = data.footer;
                } else {
                    contents.header = data.header;
                    contents.footer = data.footer;
                    Object.assign(this.settings, data.settings, { parts: keepParts });
                }
                this.load();
                this.dirty = true;
                window.amsAlert(`Isi Word sudah dimuat dengan ${data.fields} kotak data terpasang otomatis. Periksa hasilnya, pasang data lain dari panel kiri, dan tandai bagian yang diulang dengan tombol Ulangi.`, { title: 'Import selesai', tone: 'info' });
            } catch (error) {
                window.amsAlert(error.message, { title: 'Import gagal', tone: 'warning' });
            } finally {
                this.importing = false;
            }
        },
    };
};
