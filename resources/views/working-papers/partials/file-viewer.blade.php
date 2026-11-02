{{--
    Popup pratinjau lampiran KKP. Dibuka lewat window.kkpOpenFile({name, url, download, kind, size})
    atau klik elemen ber-atribut data-kkp-file (JSON yang sama), mis. mention lampiran pada dokumen.
    Gambar, PDF, dan teks ditampilkan langsung; Excel/CSV dan Word (.docx) dibaca di browser;
    jenis lain hanya dapat diunduh. Tombol Download selalu tersedia di popup.
--}}
@once
    <style>
        /* Mention lampiran pada isian rich text */
        .kkp-mention { display: inline; padding: 0 .3em; border-radius: .3em; background: #ecfdf5; color: #065f46; font-weight: 600; text-decoration: none; cursor: pointer; }
        a.kkp-mention:hover { background: #d1fae5; text-decoration: underline; }
        .kkp-mention.is-missing { background: #f3f4f6; color: #6b7280; text-decoration: line-through; cursor: default; }
        @media print { .kkp-mention { background: none; padding: 0; color: inherit; font-weight: inherit; } }
        .kkp-viewer-sheet td { border: 1px solid #d1d5db; padding: 2px 8px; white-space: pre-wrap; vertical-align: top; max-width: 28rem; }
        .kkp-viewer-sheet tr:first-child td { background: #f3f4f6; font-weight: 600; }
        .kkp-viewer-docx .docx-wrapper { background: #e5e7eb; padding: 16px; }
        .kkp-viewer-docx .docx-wrapper > section.docx { box-shadow: 0 1px 6px rgba(0,0,0,.2); margin-bottom: 16px; }
    </style>

    <div x-data="kkpFileViewer()" x-show="file" x-cloak @kkp-file-open.window="open($event.detail)" @keydown.escape.window="close()"
        class="fixed inset-0 flex items-center justify-center p-3 sm:p-6" style="z-index: 2000" role="dialog" aria-modal="true" data-kkp-file-viewer>{{-- di atas toolbar melayang editor --}}
        <div class="absolute inset-0 bg-gray-900/70" @click="close()"></div>

        <div class="relative flex flex-col w-full max-w-6xl h-[92vh] bg-white rounded-xl shadow-2xl overflow-hidden">
            <!-- Judul + aksi -->
            <div class="flex items-center gap-3 px-4 py-3 border-b border-gray-200">
                <i class="fa-regular text-lg text-citilinkDarkGreen" :class="icon"></i>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-bold text-gray-900 truncate" x-text="file?.name"></p>
                    <p class="text-[11px] text-gray-500" x-text="sizeLabel"></p>
                </div>
                <a :href="file?.download" :download="file?.name" class="px-3 py-1.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg inline-flex items-center gap-1.5 whitespace-nowrap">
                    <i class="fa-solid fa-download"></i> Download
                </a>
                <button type="button" @click="close()" class="w-8 h-8 rounded-lg text-gray-500 hover:bg-gray-100" aria-label="Tutup pratinjau">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <!-- Isi pratinjau -->
            <div class="theme-light relative flex-1 min-h-0 bg-gray-100 overflow-auto">
                <div x-show="state === 'loading'" class="absolute inset-0 flex items-center justify-center text-sm text-gray-500">
                    <i class="fa-solid fa-spinner fa-spin mr-2"></i> Memuat pratinjau…
                </div>

                <template x-if="state === 'ready' && file.kind === 'image'">
                    <div class="min-h-full flex items-center justify-center p-4">
                        <img :src="file.url" :alt="file.name" class="max-w-full h-auto shadow-lg bg-white">
                    </div>
                </template>

                <template x-if="state === 'ready' && file.kind === 'pdf'">
                    <iframe :src="file.url" :title="'Pratinjau ' + file.name" class="w-full h-full bg-white"></iframe>
                </template>

                <template x-if="state === 'ready' && file.kind === 'text'">
                    <pre class="m-4 p-4 bg-white rounded-lg shadow text-xs text-gray-800 whitespace-pre-wrap break-words" x-text="text"></pre>
                </template>

                <template x-if="state === 'ready' && file.kind === 'sheet'">
                    <div class="p-4">
                        <div class="flex flex-wrap gap-1 mb-3" x-show="sheets.length > 1">
                            <template x-for="(s, i) in sheets" :key="i">
                                <button type="button" @click="sheet = i" class="px-3 py-1 rounded-md border text-xs font-semibold"
                                    :class="sheet === i ? 'bg-citilinkDarkGreen border-citilinkDarkGreen text-white' : 'bg-white border-gray-300 text-gray-700 hover:border-citilinkGreen'" x-text="s.name"></button>
                            </template>
                        </div>
                        <p class="mb-2 text-[11px] text-amber-700" x-show="sheets[sheet]?.truncated">
                            <i class="fa-solid fa-circle-info mr-1"></i> Pratinjau dibatasi <span x-text="maxRows"></span> baris × <span x-text="maxCols"></span> kolom pertama. Download file untuk melihat seluruh isinya.
                        </p>
                        <div class="overflow-auto bg-white rounded-lg shadow">
                            <table class="kkp-viewer-sheet text-xs text-gray-800 border-collapse">
                                <template x-for="(row, r) in (sheets[sheet]?.rows || [])" :key="r">
                                    <tr><template x-for="(cell, c) in row" :key="c"><td x-text="cell"></td></template></tr>
                                </template>
                            </table>
                            <p class="p-4 text-xs text-gray-500" x-show="!(sheets[sheet]?.rows || []).length">Sheet ini kosong.</p>
                        </div>
                    </div>
                </template>

                <!-- Word (.docx): dirender oleh docx-preview -->
                <div x-show="state === 'ready' && file?.kind === 'word'" x-ref="docx" class="kkp-viewer-docx"></div>

                <div x-show="state === 'unsupported' || state === 'error'" class="absolute inset-0 flex flex-col items-center justify-center text-center p-6">
                    <i class="fa-regular fa-file text-4xl text-gray-300 mb-3"></i>
                    <p class="text-sm font-bold text-gray-700" x-text="state === 'error' ? 'Pratinjau tidak dapat ditampilkan' : 'Pratinjau tidak tersedia untuk jenis file ini'"></p>
                    <p class="text-xs text-gray-500 mt-1" x-text="state === 'error' ? error : 'Gunakan tombol Download untuk membuka file dengan aplikasinya.'"></p>
                    <a :href="file?.download" :download="file?.name" class="mt-4 px-4 py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg inline-flex items-center gap-1.5">
                        <i class="fa-solid fa-download"></i> Download <span x-text="file?.name" class="max-w-[16rem] truncate"></span>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script>
        window.kkpOpenFile = file => window.dispatchEvent(new CustomEvent('kkp-file-open', { detail: file }));

        // Klik mention / tautan lampiran (data-kkp-file) membuka popup, bukan mengunduh
        document.addEventListener('click', event => {
            const el = event.target.closest?.('[data-kkp-file]');
            if (!el) return;
            event.preventDefault();
            try { window.kkpOpenFile(JSON.parse(el.dataset.kkpFile)); } catch (e) { /* data tidak valid: abaikan */ }
        });

        window.kkpFileViewer = function () {
            return {
                file: null,
                ticket: 0,
                state: 'idle',
                error: '',
                text: '',
                sheets: [],
                sheet: 0,
                maxRows: 500,
                maxCols: 50,

                get icon() {
                    return { image: 'fa-file-image', pdf: 'fa-file-pdf', sheet: 'fa-file-excel', word: 'fa-file-word', text: 'fa-file-lines' }[this.file?.kind] || 'fa-file';
                },

                get sizeLabel() {
                    const size = this.file?.size || 0;
                    if (!size) return '';
                    return size >= 1048576 ? (size / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(size / 1024)) + ' KB';
                },

                async open(file) {
                    // Nomor permintaan: hasil muat yang terlambat (popup sudah ditutup / berganti file) diabaikan
                    const ticket = ++this.ticket;
                    this.file = file;
                    this.error = '';
                    this.text = '';
                    this.sheets = [];
                    this.sheet = 0;
                    this.$refs.docx.replaceChildren();

                    if (['image', 'pdf'].includes(file.kind)) { this.state = 'ready'; return; }
                    if (!['sheet', 'word', 'text'].includes(file.kind)) { this.state = 'unsupported'; return; }

                    this.state = 'loading';
                    try {
                        const response = await fetch(file.url, { credentials: 'same-origin' });
                        if (!response.ok) throw new Error('File tidak dapat dimuat dari server.');
                        const buffer = await response.arrayBuffer();
                        if (ticket !== this.ticket) return;

                        if (file.kind === 'text') {
                            this.text = new TextDecoder().decode(buffer).slice(0, 500000);
                        } else if (file.kind === 'sheet') {
                            const XLSX = await window.amsLazy.xlsx();
                            const book = XLSX.read(buffer, { type: 'array', sheetRows: this.maxRows + 1 });
                            this.sheets = book.SheetNames.map(name => {
                                const all = XLSX.utils.sheet_to_json(book.Sheets[name], { header: 1, raw: false, defval: '', blankrows: false });
                                const width = Math.min(this.maxCols, all.reduce((max, row) => Math.max(max, row.length), 0));
                                return {
                                    name,
                                    truncated: all.length > this.maxRows || all.some(row => row.length > this.maxCols),
                                    rows: all.slice(0, this.maxRows).map(row => Array.from({ length: width }, (_, i) => String(row[i] ?? ''))),
                                };
                            });
                        } else {
                            const docx = await window.amsLazy.docx();
                            if (ticket !== this.ticket) return;
                            await docx.renderAsync(buffer, this.$refs.docx, null, { inWrapper: true, ignoreLastRenderedPageBreak: true });
                            // Tautan di dalam dokumen: hanya http(s)/mailto, dibuka di tab baru
                            this.$refs.docx.querySelectorAll('a[href]').forEach(a => {
                                if (/^(https?:|mailto:)/i.test(a.getAttribute('href'))) { a.target = '_blank'; a.rel = 'noopener noreferrer'; } else { a.removeAttribute('href'); }
                            });
                        }
                        if (ticket === this.ticket) this.state = 'ready';
                    } catch (e) {
                        if (ticket !== this.ticket) return;
                        this.state = 'error';
                        this.error = e?.message || 'File rusak atau formatnya tidak dikenali.';
                    }
                },

                close() {
                    this.ticket++;
                    this.file = null;
                    this.state = 'idle';
                    this.sheets = [];
                    this.$refs.docx.replaceChildren();
                },
            };
        };
    </script>
@endonce
