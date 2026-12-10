{{-- Logika review ala Google Docs (draft SPT & tinjauan KKP). Didefinisikan sebelum Alpine start. --}}
<script>
    window.sptReview = function (config) {
        const csrf = () => document.querySelector('meta[name="csrf-token"]').content;
        const NON_TEXT_PARENTS = ['TABLE', 'TBODY', 'THEAD', 'TFOOT', 'TR', 'OL', 'UL'];
        // Elemen dokumen disimpan di luar data reaktif: $refs tidak terbaca dari tombol yang sudah dihapus template
        // (mis. tombol Komentar hilang saat komentar terkirim, lalu highlight komentar baru diaktifkan)
        let docEl = null;

        return {
            threads: config.threads || [],
            canComment: config.canComment,
            canEdit: config.canEdit,
            urls: config.urls,
            showResolved: false,
            active: null,
            selection: null,
            draft: null,
            draftError: '',
            replyDrafts: {},
            missing: {},
            busy: false,
            editing: null,
            editValue: '',
            editError: '',
            saving: false,
            flash: { message: '', type: 'success' },
            flashTimer: null,
            signature: '',
            paperZoom: 1,
            inlineEditing: false,

            init() {
                this.fitPaper();
                // Dokumen dibagi per halaman A4 (resources/js/doc-paginate.js): highlight dipasang ulang
                (docEl = this.docRoot())?.addEventListener('doc-paginated', () => this.renderHighlights());
                // Mode "Edit di Review": sinkron berkala & tombol komentar dijeda agar tidak mengganggu ketikan
                document.addEventListener('inline-edit-start', () => { this.inlineEditing = true; this.selection = null; });
                this.signature = this.signatureOf(this.threads);
                this.$nextTick(() => {
                    this.renderHighlights();
                    this.openFromHash();
                });

                window.addEventListener('hashchange', () => this.openFromHash());
                // Tombol "Tambah komentar" disembunyikan saat halaman di-scroll
                document.addEventListener('scroll', () => { this.selection = null; }, true);

                // Sinkron berkala agar komentar dari pihak lain ikut muncul
                setInterval(() => {
                    if (!document.hidden && !this.busy && !this.draft && !this.editing && !this.selection && !this.inlineEditing) this.refresh();
                }, 30000);
            },

            docRoot() { return this.$refs.doc || docEl; },

            /** Skala kertas A4 agar muat di lebar area yang tersedia (minimal 60%). */
            fitPaper() {
                const wrap = this.$refs.sheetWrap, sheet = this.$refs.sheet;
                if (!wrap || !sheet || !window.ResizeObserver) return;

                // Lebar kertas (format bawaan A4 210 mm; format lain mengikuti ukurannya) + border, dalam px CSS
                const natural = (sheet.querySelector('.fmt-sheet')?.offsetWidth || 210 * 96 / 25.4) + 2;
                const fit = () => {
                    if (!wrap.clientWidth) return;
                    this.paperZoom = Math.max(0.6, Math.min(1, (wrap.clientWidth - 2) / natural));
                };
                fit();
                new ResizeObserver(fit).observe(wrap);
            },

            /* ---------------- Daftar thread ---------------- */
            // Log aktivitas edit (kind = "edit") tampil bersama komentar terbuka, tetapi tidak dihitung sebagai komentar
            get openThreads() { return this.threads.filter(t => !t.resolved && t.kind !== 'edit'); },
            get resolvedThreads() { return this.threads.filter(t => t.resolved && t.kind !== 'edit'); },
            get editLogs() { return this.threads.filter(t => t.kind === 'edit'); },
            get visibleThreads() { return this.showResolved ? this.resolvedThreads : [...this.openThreads, ...this.editLogs]; },

            isDetached(t) { return t.detached || !!this.missing[t.id]; },

            roleClass(role) {
                return {
                    'Penanggungjawab': 'text-purple-700',
                    'Penyelia': 'text-blue-700',
                    'Pembuat SPT': 'text-emerald-700',
                    'Ketua Tim': 'text-amber-700',
                    'Anggota Tim': 'text-emerald-700',
                    'Admin': 'text-gray-700',
                }[role] || 'text-gray-600';
            },

            signatureOf(threads) {
                return JSON.stringify(threads.map(t => [t.id, t.start, t.end, t.resolved, t.replies.length, t.body]));
            },

            setThreads(threads) {
                this.threads = threads;
                this.signature = this.signatureOf(threads);
                this.$nextTick(() => this.renderHighlights());
            },

            /* ---------------- Highlight di dokumen ---------------- */
            sectionEl(section) {
                return this.docRoot().querySelector('[data-section="' + section + '"]');
            },

            // Satu bagian dapat terpecah ke beberapa halaman A4: seluruh potongannya, urut dokumen (teksnya disambung)
            sectionEls(section) {
                return [...this.docRoot().querySelectorAll('[data-section="' + section + '"]')];
            },

            // Posisi awal teks sebuah potongan dalam teks gabungan bagiannya
            pieceBase(el) {
                let base = 0;
                for (const piece of this.sectionEls(el.dataset.section)) {
                    if (piece === el) break;
                    base += piece.textContent.length;
                }
                return base;
            },

            clearMarks() {
                this.docRoot().querySelectorAll('mark.spt-mark').forEach(mark => mark.replaceWith(...mark.childNodes));
                this.docRoot().querySelectorAll('[data-section]').forEach(el => el.normalize());
            },

            // Cari posisi teks; jika offset tidak cocok (teks berubah), cari ulang berdasarkan kutipan
            resolveRange(item) {
                const els = item.section ? this.sectionEls(item.section) : [];
                if (!els.length || !item.quote) return null;

                const text = els.map(el => el.textContent).join('');
                let start = item.start, end = item.end;

                if (start == null || text.slice(start, end) !== item.quote) {
                    const found = text.indexOf(item.quote);
                    if (found < 0) return null;
                    start = found;
                    end = found + item.quote.length;
                }

                return { els, start, end };
            },

            wrapRange(els, start, end, id, extraClass) {
                const targets = [];
                let pos = 0;

                for (const el of [].concat(els)) {
                    const walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
                    while (walker.nextNode()) {
                        const node = walker.currentNode;
                        const len = node.nodeValue.length;
                        const s = Math.max(start, pos), e = Math.min(end, pos + len);

                        if (s < e && !NON_TEXT_PARENTS.includes(node.parentNode.nodeName) && /\S/.test(node.nodeValue.slice(s - pos, e - pos))) {
                            targets.push([node, s - pos, e - pos]);
                        }

                        pos += len;
                        if (pos >= end) break;
                    }
                    if (pos >= end) break;
                }

                targets.forEach(([node, s, e]) => {
                    if (e < node.nodeValue.length) node.splitText(e);
                    const piece = s > 0 ? node.splitText(s) : node;
                    const mark = document.createElement('mark');
                    mark.className = 'spt-mark' + (extraClass ? ' ' + extraClass : '');
                    mark.dataset.commentId = id;
                    piece.parentNode.insertBefore(mark, piece);
                    mark.appendChild(piece);
                });
            },

            renderHighlights() {
                if (!this.docRoot()) return;

                this.clearMarks();
                const missing = {};

                this.openThreads.forEach(t => {
                    if (!t.section || !t.quote) return;
                    const range = this.resolveRange(t);
                    if (!range) { missing[t.id] = true; return; }
                    this.wrapRange(range.els, range.start, range.end, t.id, this.active === t.id ? 'is-active' : '');
                });

                if (this.draft && this.draft.quote) {
                    const range = this.resolveRange(this.draft);
                    if (range) this.wrapRange(range.els, range.start, range.end, 'draft', 'is-draft');
                }

                this.missing = missing;
            },

            activate(id, scrollTarget) {
                this.active = id;
                this.docRoot().querySelectorAll('mark.spt-mark').forEach(mark => {
                    mark.classList.toggle('is-active', mark.dataset.commentId === String(id));
                });

                this.$nextTick(() => {
                    if (scrollTarget === 'doc') {
                        this.docRoot().querySelector('mark[data-comment-id="' + id + '"]')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    } else if (scrollTarget === 'card') {
                        document.getElementById('comment-' + id)?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    }
                });
            },

            onDocClick(event) {
                const mark = event.target.closest('mark.spt-mark');
                if (!mark || mark.dataset.commentId === 'draft') return;

                const id = Number(mark.dataset.commentId);
                const thread = this.threads.find(t => t.id === id);
                if (thread && thread.resolved) this.showResolved = true;
                this.activate(id, 'card');
            },

            openFromHash() {
                const match = location.hash.match(/^#comment-(\d+)$/);
                if (!match) return;

                const id = Number(match[1]);
                const thread = this.threads.find(t => t.id === id);
                if (!thread) return;

                this.showResolved = thread.resolved;
                this.$nextTick(() => this.activate(id, 'doc'));
            },

            /* ---------------- Pilih teks -> komentar baru ---------------- */
            offsetIn(el, node, offset) {
                const range = document.createRange();
                range.selectNodeContents(el);
                range.setEnd(node, offset);
                return range.toString().length;
            },

            captureSelection() {
                setTimeout(() => {
                    this.selection = null;
                    if (!this.canComment || this.editing || this.inlineEditing) return;

                    const sel = window.getSelection();
                    if (!sel || sel.isCollapsed || sel.rangeCount === 0) return;

                    const range = sel.getRangeAt(0);
                    const sectionOf = node => (node.nodeType === 1 ? node : node.parentElement)?.closest('[data-section]');
                    const el = sectionOf(range.startContainer);
                    const endEl = sectionOf(range.endContainer);

                    // Awal & akhir blok harus dalam bagian yang sama (boleh di potongan halaman berbeda)
                    if (!el || !endEl || el.dataset.section !== endEl.dataset.section || !this.docRoot().contains(el)) return;

                    const text = this.sectionEls(el.dataset.section).map(piece => piece.textContent).join('');
                    let start = this.pieceBase(el) + this.offsetIn(el, range.startContainer, range.startOffset);
                    let end = this.pieceBase(endEl) + this.offsetIn(endEl, range.endContainer, range.endOffset);

                    // Abaikan spasi di awal/akhir blok
                    while (start < end && /\s/.test(text[start])) start++;
                    while (end > start && /\s/.test(text[end - 1])) end--;
                    if (end <= start) return;

                    const quote = text.slice(start, end);
                    if (quote.length > 1000) {
                        this.notify('Teks yang dipilih terlalu panjang (maks. 1000 karakter).', 'error');
                        return;
                    }

                    const rect = range.getBoundingClientRect();
                    this.selection = {
                        section: el.dataset.section,
                        quote, start, end,
                        top: Math.min(rect.bottom + 8, window.innerHeight - 48),
                        left: rect.left + rect.width / 2,
                    };
                }, 0);
            },

            openComposer(general = false) {
                if (!this.canComment) return;

                const source = general ? null : this.selection;
                this.draft = {
                    section: source ? source.section : null,
                    quote: source ? source.quote : null,
                    start: source ? source.start : null,
                    end: source ? source.end : null,
                    body: '',
                };
                this.draftError = '';
                this.selection = null;
                this.showResolved = false;
                window.getSelection()?.removeAllRanges();

                this.$nextTick(() => {
                    this.renderHighlights();
                    this.$refs.panel.scrollTop = 0;
                    this.$refs.composer?.focus();
                });
            },

            cancelDraft() {
                this.draft = null;
                this.draftError = '';
                this.$nextTick(() => this.renderHighlights());
            },

            /* ---------------- Aksi ke server ---------------- */
            async request(method, url, body) {
                const res = await fetch(url, {
                    method,
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrf(),
                    },
                    body: body ? JSON.stringify(body) : undefined,
                });

                const data = await res.json().catch(() => ({}));

                if (!res.ok) {
                    const firstError = data.errors ? Object.values(data.errors).flat()[0] : null;
                    const message = firstError || (res.status === 419
                        ? 'Sesi berakhir. Muat ulang halaman lalu coba lagi.'
                        : data.message || 'Terjadi kesalahan. Coba lagi.');
                    throw new Error(message);
                }

                return data;
            },

            notify(message, type = 'success') {
                clearTimeout(this.flashTimer);
                this.flash = { message, type };
                this.flashTimer = setTimeout(() => { this.flash.message = ''; }, 3500);
            },

            async refresh() {
                try {
                    const data = await this.request('GET', this.urls.index);
                    if (this.signatureOf(data.threads) !== this.signature) this.setThreads(data.threads);
                } catch (e) {
                    // Abaikan gangguan jaringan sementara
                }
            },

            async submitDraft() {
                if (!this.draft || !this.draft.body.trim() || this.busy) return;

                this.busy = true;
                this.draftError = '';

                try {
                    const data = await this.request('POST', this.urls.store, {
                        body: this.draft.body,
                        section: this.draft.section,
                        quote: this.draft.quote,
                        start_offset: this.draft.start,
                        end_offset: this.draft.end,
                    });
                    this.draft = null;
                    this.setThreads(data.threads);
                    this.notify(data.message);
                    this.$nextTick(() => this.activate(data.focus, 'card'));
                } catch (e) {
                    this.draftError = e.message;
                } finally {
                    this.busy = false;
                }
            },

            async reply(thread) {
                const body = (this.replyDrafts[thread.id] || '').trim();
                if (!body || this.busy) return;

                this.busy = true;

                try {
                    const data = await this.request('POST', this.urls.store, { body, parent_id: thread.id });
                    this.replyDrafts[thread.id] = '';
                    this.showResolved = false;
                    this.setThreads(data.threads);
                    this.notify(data.message);
                    this.$nextTick(() => this.activate(thread.id, 'card'));
                } catch (e) {
                    this.notify(e.message, 'error');
                } finally {
                    this.busy = false;
                }
            },

            async toggleResolve(thread) {
                if (this.busy) return;
                this.busy = true;

                try {
                    const data = await this.request('PATCH', this.urls.resolve.replace('__ID__', thread.id));
                    this.active = null;
                    this.setThreads(data.threads);
                    this.notify(data.message);
                } catch (e) {
                    this.notify(e.message, 'error');
                } finally {
                    this.busy = false;
                }
            },

            async remove(item) {
                if (this.busy || !(await window.amsConfirm('Hapus komentar ini?' + (item.replies && item.replies.length ? ' Semua balasannya juga akan terhapus.' : '')))) return;
                this.busy = true;

                try {
                    const data = await this.request('DELETE', this.urls.destroy.replace('__ID__', item.id));
                    if (this.active === item.id) this.active = null;
                    this.setThreads(data.threads);
                    this.notify(data.message);
                } catch (e) {
                    this.notify(e.message, 'error');
                } finally {
                    this.busy = false;
                }
            },

            /* ---------------- Perbaikan draft oleh Penyelia ---------------- */
            startEdit(section) {
                this.editing = section;
                const el = this.sectionEl(section);
                this.editValue = el.dataset.raw ?? el.textContent;
                this.editError = '';
                this.selection = null;
                this.$nextTick(() => this.$refs['editor_' + section]?.focus());
            },

            cancelEdit() {
                this.editing = null;
                this.editError = '';
            },

            async saveEdit() {
                if (this.saving) return;
                this.saving = true;
                this.editError = '';

                try {
                    const data = await this.request('PATCH', this.urls.section, { section: this.editing, value: this.editValue });
                    const el = this.sectionEl(data.section);
                    if (data.html !== undefined && el.hasAttribute('data-raw')) {
                        el.innerHTML = data.html;
                    } else {
                        el.textContent = data.value;
                    }
                    el.dataset.raw = data.value;
                    this.editing = null;
                    this.setThreads(data.threads);
                    this.notify(data.message);
                } catch (e) {
                    this.editError = e.message;
                } finally {
                    this.saving = false;
                }
            },

            /** Pesan konfirmasi finalisasi tinjauan KKP bila masih ada komentar terbuka ('' = tanpa konfirmasi). */
            finalizeMessage() {
                const open = this.openThreads.length;
                return open ? 'Masih ada ' + open + ' komentar tinjauan yang belum diselesaikan. Tetap setujui (Reviewed) KKP ini?' : '';
            },

            /** Pesan dialog konfirmasi persetujuan SPT (dipakai :data-confirm pada form Setujui). */
            approveMessage() {
                const open = this.openThreads.length;
                return open
                    ? 'Masih ada ' + open + ' komentar review yang belum diselesaikan. Tetap setujui (Approve) SPT ini?'
                    : 'Apakah Anda yakin ingin menyetujui (Approve) SPT ini?';
            },
        };
    };
</script>
