@use('App\Models\Finding')
{{--
    Form Edit DTS: seluruh temuan dalam satu DTS (1 KKP = 1 DTS, 1 Judul KKP = 1 temuan) pada satu halaman.
    Tiap temuan berupa kartu yang dapat dibuka / ditutup (findings/partials/form-temuan); temuan yang diklik terbuka.
    Semua perubahan disimpan sekaligus lewat "Simpan Semua" (FindingController::update, input findings[{id}][...]).
--}}
<x-app-layout>
    @php
        $inputClass = 'w-full border-gray-300 rounded-lg shadow-sm text-sm focus:border-citilinkGreen focus:ring-citilinkGreen';
        $sheetInput = 'w-full border-gray-300 rounded-lg shadow-sm text-[13px] leading-snug focus:border-citilinkGreen focus:ring-citilinkGreen resize-y';
        $levelClasses = [
            'CRITICAL' => 'border-red-600 bg-red-100 text-red-800',
            'HIGH' => 'border-orange-400 bg-orange-50 text-orange-700',
            'MEDIUM' => 'border-amber-400 bg-amber-50 text-amber-800',
            'LOW' => 'border-green-500 bg-green-50 text-green-700',
        ];
        $idDate = fn ($date) => $date?->locale('id')->translatedFormat('d M Y');
        $engagement = $finding->engagement;
        $spt = $engagement?->spt;
        $start = $spt?->tanggal_mulai ?? $engagement?->start_date;
        $team = $engagement ? $engagement->auditTeam() : collect();
        $positions = $departments->mapWithKeys(fn ($d) => [$d->id => $d->position]);
        $divisionOptions = $divisions->map(fn ($d) => ['id' => (string) $d->id, 'name' => $d->name.($d->isActive() ? '' : ' — Nonaktif'), 'code' => $d->code])->values();
        $directorateOptions = $directorates->map(fn ($d) => ['id' => (string) $d->id, 'name' => $d->name.($d->isActive() ? '' : ' — Nonaktif'), 'code' => $d->code])->values();
        $analysisFields = [
            'kondisi' => 'Uraian Kondisi',
            'kriteria' => 'Uraian Kriteria (sebutkan referensi SOP / Kebijakan / Peraturan)',
            'sebab' => 'Uraian Sebab',
            'akibat' => 'Uraian Akibat',
        ];
        $riskOptions = Finding::RISK_RATINGS;
        $hints = [
            'kondisi' => 'Fakta yang ditemukan dari hasil pengujian (what is).',
            'kriteria' => 'Ketentuan / SOP / regulasi yang seharusnya (what should be).',
            'sebab' => 'Akar penyebab terjadinya kondisi.',
            'akibat' => 'Dampak / risiko yang timbul.',
            'rekomendasi' => 'Rekomendasi perbaikan kepada Group Divisi.',
        ];
        $documentNumber = $engagement ? Finding::documentNumber($engagement) : $finding->nomor_dts;
    @endphp

    <x-feature-banner
        badge="DAFTAR TEMUAN SEMENTARA (DTS)"
        icon="fa-solid fa-magnifying-glass-chart"
        :title="'Edit '.$documentNumber"
        description="Seluruh temuan dalam DTS ini ({{ $items->count() }} temuan, satu per Judul KKP) dapat dilengkapi sesuai template DTS: Direktorat & Group Divisi, klasifikasi, uraian, risk rating, potensi exposure, rekomendasi, PIC auditi, tanggapan auditee, serta rencana tindak lanjut & target waktu. Klik judul temuan untuk membuka / menutup, lalu Simpan Semua."
    >
        <x-slot name="actions">
            <a href="{{ route('findings.show', $finding) }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
        </x-slot>
    </x-feature-banner>

    @if ($errors->any())
        <div class="mb-6 bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 text-xs">
            <p class="font-bold mb-1"><i class="fa-solid fa-triangle-exclamation mr-1"></i> Terdapat kesalahan pada form:</p>
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <p class="mt-2 text-red-600/80">File lampiran yang belum tersimpan perlu dipilih ulang.</p>
        </div>
    @endif

    @include('findings.partials.form-styles')

    <form method="POST" action="{{ route('findings.update', $finding) }}" enctype="multipart/form-data"
        x-data="dtsForm([], @js($items->pluck('id')->values()))"
        @submit="submit($event)" @pageshow.window="submitting = false; ready = false" class="dts-form space-y-6">
        @csrf
        @method('PUT')

        <!-- I. Informasi Penugasan (satu DTS) -->
        <div class="dts-info bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-4">
            <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2"><i class="fa-solid fa-handshake mr-2"></i> I. Informasi Penugasan</h3>
            <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-3 text-xs" data-dts-assignment>
                <div style="grid-column: 1 / -1"><dt class="text-gray-400">Engagement (Judul Pemeriksaan)</dt><dd class="font-semibold text-gray-800">{{ $engagement?->engagement_code ?? '-' }} — {{ $engagement?->title ?? '-' }}</dd></div>
                <div><dt class="text-gray-400">No. Dokumen DTS</dt><dd class="font-semibold font-mono text-gray-800">{{ $documentNumber }}</dd></div>
                <div><dt class="text-gray-400">No. Surat Tugas</dt><dd class="font-semibold font-mono text-[11px] text-gray-800">{{ $spt?->nomor_surat ?? '-' }}</dd></div>
                <div><dt class="text-gray-400">Periode Audit</dt><dd class="font-semibold text-gray-800">{{ $start ? $idDate($start).' s.d. '.($idDate($spt?->tanggal_selesai ?? $engagement?->end_date) ?? '-') : '-' }}</dd></div>
                <div><dt class="text-gray-400">Ketua Tim Audit</dt><dd class="font-semibold text-gray-800">{{ $spt?->ketuaTim?->name ?? $engagement?->lead?->name ?? '-' }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-gray-400">Anggota Tim Audit</dt><dd class="font-semibold text-gray-800">{{ $spt?->anggotaTim->pluck('name')->implode(', ') ?: '-' }}</dd></div>
            </dl>
        </div>

        <!-- II. Daftar Temuan: seluruh temuan DTS -->
        <h3 class="dts-section-title text-sm font-bold uppercase tracking-wide text-gray-800">II. Daftar Temuan <span class="text-gray-400 font-semibold">({{ $items->count() }} temuan)</span></h3>

        @foreach ($items as $item)
            @include('findings.partials.form-temuan', ['item' => $item, 'number' => $loop->iteration])
        @endforeach

        {{-- Bar aksi melayang: selalu terlihat di bawah layar walau temuan banyak / panjang --}}
        {{-- Latar putih solid & bayangan lewat style: kelas Tailwind baru belum tentu ada di CSS hasil build --}}
        <div class="dts-actionbar sticky bottom-0 z-30 border border-gray-200 px-4 py-3 flex flex-wrap items-center justify-between gap-3" data-dts-actionbar
            style="background-color: #ffffff; border-radius: 0.75rem 0.75rem 0 0; box-shadow: 0 -6px 20px rgba(0, 0, 0, 0.10);">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2 min-w-0">
                <p class="text-xs text-gray-700 whitespace-nowrap">
                    <span class="font-mono font-bold text-citilinkDarkGreen">{{ $documentNumber }}</span>
                    · {{ $items->count() }} temuan · <span x-text="opened.length"></span> terbuka
                </p>
                @if ($errors->any())
                    <span class="px-2 py-0.5 rounded-md bg-red-50 text-red-700 text-[11px] font-bold"><i class="fa-solid fa-triangle-exclamation mr-0.5"></i> Ada kesalahan</span>
                @endif
                {{-- Lompat ke temuan: buka kartunya lalu gulir ke sana --}}
                <div class="flex flex-wrap items-center gap-1" aria-label="Lompat ke temuan">
                    @foreach ($items as $item)
                        <button type="button" @click="jump({{ $item->id }})" title="Temuan No. {{ $loop->iteration }} — {{ $item->title }}" data-dts-jump
                            class="w-7 h-7 rounded-md text-[11px] font-bold border transition"
                            :class="isOpen({{ $item->id }}) ? 'bg-citilinkDarkGreen text-white border-citilinkDarkGreen' : 'bg-white text-gray-600 border-gray-200 hover:border-citilinkGreen'">{{ $loop->iteration }}</button>
                    @endforeach
                </div>
                <span class="flex items-center gap-1.5 text-[11px] font-bold">
                    <button type="button" @click="openAll()" class="px-2 py-1 bg-white border border-gray-200 hover:border-citilinkGreen rounded-md text-gray-700"><i class="fa-solid fa-angles-down mr-1"></i> Buka semua</button>
                    <button type="button" @click="closeAll()" class="px-2 py-1 bg-white border border-gray-200 hover:border-citilinkGreen rounded-md text-gray-700"><i class="fa-solid fa-angles-up mr-1"></i> Tutup semua</button>
                </span>
            </div>
            <div class="flex items-center gap-3 ml-auto shrink-0">
                <a href="{{ route('findings.show', $finding) }}" class="text-center px-5 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-semibold rounded-lg">Batal</a>
                <button type="submit" :disabled="submitting" class="dts-save justify-center px-5 py-2.5 bg-citilinkDarkGreen hover:bg-emerald-800 disabled:opacity-60 disabled:cursor-wait text-white text-sm font-bold rounded-lg shadow-md flex items-center gap-2">
                    <i class="fa-solid" :class="submitting ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i> Simpan Semua
                </button>
            </div>
        </div>
    </form>

    {{-- Editor rich text (TinyMCE, di-host sendiri di public/vendor/tinymce), sama dengan form KKP --}}
    <script src="{{ asset('vendor/tinymce/tinymce.min.js') }}"></script>
    <script>
        // Editor isian DTS: dipasang saat kartu temuan dibuka (textarea[data-dts-editor] yang terlihat)
        window.amsDtsEditors = function (root) {
            if (!window.tinymce) return;
            const dark = document.documentElement.classList.contains('dark');
            const token = document.querySelector('meta[name="csrf-token"]').content;
            root.querySelectorAll('textarea[data-dts-editor]:not([data-mounted])').forEach((el) => {
                if (!el.offsetParent) return; // kartu masih tertutup
                el.dataset.mounted = '1';
                // Gambar / chart yang ditempel diunggah ke server (bukan base64 di isian)
                const upload = (blobInfo) => new Promise((resolve, reject) => {
                    const data = new FormData();
                    data.append('file', blobInfo.blob(), blobInfo.filename());
                    fetch(el.dataset.uploadUrl, {
                        method: 'POST', body: data,
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token },
                    }).then(async (response) => {
                        const json = await response.json().catch(() => ({}));
                        if (!response.ok) throw new Error(json.message || 'Gambar gagal diunggah.');
                        resolve(json.location);
                    }).catch((error) => reject({ message: error.message, remove: true }));
                });
                window.tinymce.init({
                    target: el,
                    base_url: @js(asset('vendor/tinymce')),
                    suffix: '.min',
                    license_key: 'gpl',
                    language: 'id',
                    skin: dark ? 'oxide-dark' : 'oxide',
                    content_css: dark ? 'dark' : 'default',
                    menubar: false,
                    statusbar: false,
                    branding: false,
                    promotion: false,
                    plugins: 'lists advlist table link autolink image searchreplace fullscreen autoresize charmap',
                    toolbar: 'undo redo | blocks fontfamily fontsize | bold italic underline strikethrough | forecolor backcolor | '
                        + 'alignleft aligncenter alignright alignjustify | bullist numlist amsnumbering outdent indent amsruler | table image link charmap | '
                        + 'removeformat searchreplace fullscreen',
                    toolbar_mode: 'sliding',
                    block_formats: 'Paragraf=p; Judul 1=h2; Judul 2=h3; Judul 3=h4',
                    font_size_formats: '8pt 9pt 9.5pt 10pt 11pt 12pt 14pt 16pt 18pt 20pt 24pt',
                    font_family_formats: 'Arial (template)=Arial, Helvetica, sans-serif; Calibri=Calibri, Carlito, sans-serif; Cambria=Cambria, Georgia, serif; '
                        + 'Times New Roman=Times New Roman, Times, serif; Tahoma=Tahoma, Geneva, sans-serif; Verdana=Verdana, Geneva, sans-serif; Courier New=Courier New, Courier, monospace',
                    // Jenis & ukuran huruf pilihan penyusun (teks maupun isi tabel) ditandai kelas ams-fs dan selalu disimpan;
                    // format bawaan tempelan mengikuti template DTS (App\Support\RichText::templateFont)
                    formats: {
                        fontsize: { inline: 'span', classes: 'ams-fs', styles: { fontSize: '%value' }, toggle: false, clear_child_styles: true, remove_similar: true },
                        fontname: { inline: 'span', classes: 'ams-fs', styles: { fontFamily: '%value' }, toggle: false, clear_child_styles: true, remove_similar: true },
                    },
                    indentation: '1cm',
                    indent_use_margin: true,
                    min_height: el.rows > 4 ? 200 : 160,
                    max_height: 640,
                    autoresize_bottom_margin: 12,
                    placeholder: el.getAttribute('placeholder') || '',
                    // Tempel tabel (Word / Excel / web) & chart / gambar: gambar diunggah otomatis
                    paste_data_images: true,
                    automatic_uploads: true,
                    images_upload_handler: upload,
                    image_caption: false,
                    image_dimensions: true,
                    paste_postprocess: (editor, args) => window.amsCleanPaste?.(args.node),
                    contextmenu: 'link image table amsnumbering',
                    invalid_elements: 'script,style,iframe,object,embed,form,input,button,video,audio,svg',
                    convert_urls: false,
                    entity_encoding: 'raw',
                    link_target_list: false,
                    table_default_attributes: { border: '1' },
                    table_default_styles: { 'border-collapse': 'collapse' },
                    // Sama dengan isian dokumen DTS (Arial 9,5pt)
                    content_style: 'body { font-family: Arial, Helvetica, "Liberation Sans", sans-serif; font-size: 9.5pt; line-height: 1.45; color: ' + (dark ? '#e5e7eb' : '#222') + '; margin: 10px 12px; overflow-wrap: break-word; }'
                        + ' p { margin: 0; } ul, ol { margin: 0; padding-left: 1.5em; } table { border-collapse: collapse; max-width: 100%; }'
                        + ' td, th { border: 1px solid ' + (dark ? '#64748b' : '#000') + '; padding: 2px 6px; vertical-align: top; overflow-wrap: break-word; word-break: normal; }'
                        + ' img { max-width: 100%; height: auto; } a { color: #1d4ed8; }',
                    setup(editor) {
                        // Penggaris, penomoran lanjut, tempel chart Office (resources/js/editor-tools.js)
                        window.amsEditorSetup?.(editor);
                        editor.on('change input undo redo SetContent', () => editor.save());
                        editor.on('focus', () => el.closest('.dts-step')?.classList.add('is-editing'));
                        editor.on('blur', () => el.closest('.dts-step')?.classList.remove('is-editing'));
                    },
                });
            });
        };

        // Form Edit DTS: kartu temuan yang terbuka + cegah klik ganda tombol Simpan
        window.dtsForm = function (opened, ids) {
            return {
                submitting: false,
                ready: false,
                opened,
                ids,

                init() {
                    // Editor dipasang pada kartu yang baru dibuka
                    this.$watch('opened', () => this.$nextTick(() => window.amsDtsEditors(this.$root)));
                },

                // Simpan Semua: tunggu gambar / chart yang sedang diunggah, salin isi editor ke form, lalu kirim
                async submit(event) {
                    if (this.ready) return;
                    event.preventDefault();
                    if (this.submitting) return;
                    this.submitting = true;
                    const editors = window.tinymce ? window.tinymce.get() : [];
                    await Promise.allSettled(editors.map((editor) => editor.uploadImages()));
                    window.tinymce?.triggerSave();
                    this.ready = true;
                    this.$root.requestSubmit ? this.$root.requestSubmit() : this.$root.submit();
                },

                isOpen(id) {
                    return this.opened.includes(id);
                },

                toggle(id) {
                    this.opened = this.isOpen(id) ? this.opened.filter(o => o !== id) : [...this.opened, id];
                },

                openAll() {
                    this.opened = [...this.ids];
                },

                closeAll() {
                    this.opened = [];
                },

                // Lompat ke temuan: buka kartunya lalu gulir ke kepala kartu
                jump(id) {
                    if (!this.isOpen(id)) this.opened = [...this.opened, id];
                    this.$nextTick(() => this.$root.querySelector(`[data-temuan-id="${id}"]`)?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
                },
            };
        };

        // Satu temuan: nilai kolom + isi otomatis PIC dari pejabat Group Divisi auditee
        window.findingForm = function (config) {
            return {
                fields: config.fields,
                levelClasses: config.levelClasses,
                auto: {},

                init() {
                    // DTS yang terbentuk otomatis dari KKP: PIC kosong diisi pejabat Group Divisi auditee
                    this.applyDepartment();
                },

                // Isi otomatis hanya jika kolom kosong atau masih berisi nilai otomatis sebelumnya
                prefill(field, value) {
                    if (value === null || value === undefined || value === '') return;
                    const now = this.fields[field];
                    if (!now || now === this.auto[field]) {
                        this.fields[field] = String(value);
                        this.auto[field] = String(value);
                    }
                },

                // PIC auditee default = pejabat unit kerja (Departments)
                applyDepartment() {
                    this.prefill('pic', config.positions[this.fields.department_id]);
                },
            };
        };
    </script>
</x-app-layout>
