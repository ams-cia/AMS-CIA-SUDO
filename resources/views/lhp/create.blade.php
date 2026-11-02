{{--
    Form Draft LHP format resmi (Penyelia SPT). Urutan isian mengikuti dokumen LHP:
    sampul & surat pengantar → I. Kesimpulan dan Rekomendasi → II.A Pendahuluan → II.B Uraian Hasil Pemeriksaan → II.C Lampiran.
    $lhp selalu dikirim controller (baru: berisi hasil sinkron SPT / Audit Program / DTS).
--}}
@php
    use App\Models\Lhp;
    use App\Support\RichText;

    $editing = $lhp->exists;
    $input = 'w-full border-gray-300 rounded-lg shadow-sm focus:border-citilinkGreen focus:ring-citilinkGreen text-sm';
    $label = 'block text-xs font-semibold text-gray-700 mb-1';
    $card = 'bg-white rounded-xl shadow-sm border border-gray-200 p-6 space-y-5';
    $heading = 'text-[11px] font-black tracking-wider text-citilinkDarkGreen uppercase border-b border-gray-100 pb-2';
    $richHints = [
        'pembuka' => 'Paragraf pembuka surat: dasar SPT, periode, dan lingkup pemeriksaan.',
        'kesimpulan' => 'Poin-poin kesimpulan hasil pemeriksaan.',
        'rekomendasi' => 'Rekomendasi per Group Divisi (kode Group Divisi dicetak tebal).',
        'uraian_hasil' => 'Uraian per pokok pemeriksaan. Pakai "Judul 2" untuk sub-judul (masuk Daftar Isi); tabel dan gambar dapat disisipkan atau ditempel langsung.',
    ];
    $rich = function (string $field, int $height = 180) use ($lhp, $label, $richHints) {
        return '<div><label for="'.$field.'" class="'.$label.'">'.e(Lhp::RICH_FIELDS[$field]).'</label>'
            .'<textarea id="'.$field.'" name="'.$field.'" data-lhp-rich data-height="'.$height.'" rows="6" class="w-full border-gray-300 rounded-lg text-xs">'
            .e(RichText::forEditor(old($field, $lhp->{$field}), true)).'</textarea>'
            .(isset($richHints[$field]) ? '<p class="mt-1 text-[10px] text-gray-400">'.e($richHints[$field]).'</p>' : '').'</div>';
    };
@endphp
<x-app-layout>
    <x-feature-banner
        badge="FORMULIR LAPORAN LHP"
        :title="$editing ? 'Ubah Laporan Hasil Pemeriksaan — '.$lhp->nomor_lhp : 'Draft Laporan Hasil Pemeriksaan (LHP)'"
        icon="fa-solid fa-file-contract"
        description="Draft LHP format resmi: surat pengantar, Kesimpulan dan Rekomendasi, Hasil Pemeriksaan, serta Lampiran (SPT, Surat Kuasa, Matriks Tindak Lanjut). Isi awal disinkronkan dari SPT, Audit Program, dan DTS."
    >
        <x-slot name="actions">
            @if ($editing)
                <a href="{{ route('lhps.edit', [$lhp, 'sync' => 1]) }}" onclick="return confirm('Muat ulang isi dari SPT, Audit Program, dan DTS? Isian yang punya sumber data akan diganti (baru tersimpan setelah Anda menekan Simpan).')"
                    class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                    <i class="fa-solid fa-rotate"></i> Sinkronkan Ulang
                </a>
            @endif
            <a href="{{ $editing ? route('lhps.show', $lhp) : route('lhps.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
        </x-slot>
    </x-feature-banner>

    <div class="max-w-5xl mx-auto space-y-6">
        @if ($errors->any())
            <div class="bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 text-xs">
                <p class="font-bold mb-1"><i class="fa-solid fa-triangle-exclamation mr-1"></i> Terdapat kesalahan pada form:</p>
                <ul class="list-disc pl-4 space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($synced)
            <div class="bg-emerald-50 text-emerald-800 p-4 rounded-lg border border-emerald-200 text-xs flex items-start gap-2" data-lhp-synced>
                <i class="fa-solid fa-rotate mt-0.5"></i>
                <span>Isian di bawah sudah diisi otomatis dari <strong>SPT</strong> (nomor, tanggal, perihal, latar belakang), <strong>Audit Program</strong> (tujuan, ruang lingkup, metodologi), dan <strong>DTS</strong> (kesimpulan, rekomendasi, uraian hasil). Periksa dan lengkapi sebelum disimpan.</span>
            </div>
        @endif

        <form action="{{ $editing ? route('lhps.update', $lhp) : route('lhps.store') }}" method="POST" enctype="multipart/form-data" class="space-y-6">
            @csrf
            @if ($editing)
                @method('PUT')
            @endif

            <!-- Sampul & identitas -->
            <div class="{{ $card }}">
                <p class="{{ $heading }}"><i class="fa-solid fa-book mr-1"></i> Sampul &amp; Identitas LHP</p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label for="spt_id" class="{{ $label }}">Surat Perintah Tugas <span class="text-red-500">*</span></label>
                        @if ($editing)
                            <input type="hidden" name="spt_id" value="{{ $lhp->spt_id }}">
                            <input type="text" value="{{ $spts->first()?->nomor_surat }} - {{ $spts->first()?->perihal }}" class="{{ $input }} bg-gray-50" disabled>
                        @else
                            {{-- Ganti SPT: form dimuat ulang dengan isi SPT tersebut --}}
                            <select id="spt_id" name="spt_id" class="{{ $input }}" required
                                onchange="window.location = @js(route('lhps.create')) + '?spt=' + this.value">
                                @foreach ($spts as $spt)
                                    <option value="{{ $spt->id }}" @selected((int) old('spt_id', $lhp->spt_id) === $spt->id)>{{ $spt->nomor_surat }} - {{ $spt->perihal }}</option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-[10px] text-gray-400">Mengganti SPT memuat ulang form dengan data SPT tersebut.</p>
                        @endif
                    </div>
                    <div>
                        <label for="nomor_lhp" class="{{ $label }}">Nomor LHP</label>
                        <input id="nomor_lhp" type="text" name="nomor_lhp" value="{{ old('nomor_lhp', $lhp->nomor_lhp) }}" placeholder="CITILINK/JKTDAQG/LHP-005/2025" class="{{ $input }} font-mono">
                    </div>
                    <div class="md:col-span-2">
                        <label for="judul_lhp" class="{{ $label }}">Perihal / Judul Pemeriksaan <span class="text-red-500">*</span></label>
                        <input id="judul_lhp" type="text" name="judul_lhp" value="{{ old('judul_lhp', $lhp->judul_lhp) }}" class="{{ $input }}" required>
                    </div>
                    <div>
                        <label for="tanggal_lhp" class="{{ $label }}">Tanggal LHP <span class="text-red-500">*</span></label>
                        <input id="tanggal_lhp" type="date" name="tanggal_lhp" value="{{ old('tanggal_lhp', $lhp->tanggal_lhp?->toDateString() ?? date('Y-m-d')) }}" class="{{ $input }}" required>
                    </div>
                </div>
            </div>

            <!-- Surat pengantar -->
            <div class="{{ $card }}">
                <p class="{{ $heading }}"><i class="fa-regular fa-envelope mr-1"></i> Surat Pengantar</p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label for="kepada" class="{{ $label }}">Kepada Yth</label>
                        <input id="kepada" type="text" name="kepada" value="{{ old('kepada', $lhp->kepada) }}" placeholder="Direktur Utama" class="{{ $input }}">
                    </div>
                    <div>
                        <label for="tembusan" class="{{ $label }}">Tembusan</label>
                        <input id="tembusan" type="text" name="tembusan" value="{{ old('tembusan', $lhp->tembusan) }}" placeholder="Komite Audit" class="{{ $input }}">
                    </div>
                    <div>
                        <label for="dari" class="{{ $label }}">Dari</label>
                        <input id="dari" type="text" name="dari" value="{{ old('dari', $lhp->dari) }}" placeholder="Head of Planning and Special Audit Department" class="{{ $input }}">
                    </div>
                    <div>
                        <label for="lampiran_surat" class="{{ $label }}">Lampiran (satu baris per lampiran)</label>
                        <textarea id="lampiran_surat" name="lampiran_surat" rows="2" class="{{ $input }}">{{ old('lampiran_surat', $lhp->lampiran_surat) }}</textarea>
                    </div>
                </div>
                {!! $rich('pembuka', 160) !!}
            </div>

            <!-- I. Kesimpulan dan Rekomendasi -->
            <div class="{{ $card }}">
                <p class="{{ $heading }}">I. Kesimpulan dan Rekomendasi</p>
                {!! $rich('kesimpulan', 240) !!}
                {!! $rich('rekomendasi', 240) !!}
                <div>
                    <label for="penutup" class="{{ $label }}">Kalimat Penutup</label>
                    <textarea id="penutup" name="penutup" rows="2" class="{{ $input }}">{{ old('penutup', $lhp->penutup) }}</textarea>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label for="signer_title" class="{{ $label }}">Jabatan Penandatangan</label>
                        <input id="signer_title" type="text" name="signer_title" value="{{ old('signer_title', $lhp->signer_title) }}" placeholder="Head of Planning and Special Audit Department" class="{{ $input }}">
                        <p class="mt-1 text-[10px] text-gray-400">Kosong = mengikuti isian "Dari".</p>
                    </div>
                    <div>
                        <label for="signer_name" class="{{ $label }}">Nama Penandatangan</label>
                        <input id="signer_name" type="text" name="signer_name" value="{{ old('signer_name', $lhp->signer_name) }}" class="{{ $input }}">
                    </div>
                </div>
            </div>

            <!-- II.A Pendahuluan -->
            <div class="{{ $card }}">
                <p class="{{ $heading }}">II. Hasil Pemeriksaan — A. Pendahuluan</p>
                @foreach (Lhp::PENDAHULUAN as $number => $field)
                    {!! $rich($field, 150) !!}
                @endforeach
            </div>

            <!-- II.B Uraian Hasil Pemeriksaan -->
            <div class="{{ $card }}">
                <p class="{{ $heading }}">II. Hasil Pemeriksaan — B. Uraian Hasil Pemeriksaan</p>
                {!! $rich('uraian_hasil', 520) !!}
            </div>

            <!-- II.C Lampiran -->
            <div class="{{ $card }}">
                <p class="{{ $heading }}">II. Hasil Pemeriksaan — C. Lampiran</p>
                <ol class="text-xs text-gray-600 space-y-1 list-decimal pl-4">
                    <li><strong>Surat Tugas</strong> — otomatis dari dokumen SPT yang dipilih.</li>
                    <li><strong>Surat Kuasa</strong> — unggah di bawah (bila ada).</li>
                    <li><strong>Matriks Tindak Lanjut</strong> — otomatis dari temuan (DTS) dan rekomendasi (MTL) SPT ini.</li>
                </ol>
                <div>
                    <label for="surat_kuasa" class="{{ $label }}">Surat Kuasa (PDF / PNG / JPG, maks. 10 MB)</label>
                    <input id="surat_kuasa" type="file" name="surat_kuasa" accept=".pdf,.png,.jpg,.jpeg" class="block w-full text-xs text-gray-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-gray-100 file:text-gray-700 file:font-semibold">
                    @if ($lhp->surat_kuasa_path)
                        <div class="mt-2 flex flex-wrap items-center gap-3 text-xs">
                            <a href="{{ route('lhps.surat-kuasa', $lhp) }}" target="_blank" class="font-bold text-citilinkDarkGreen hover:underline"><i class="fa-regular fa-file mr-1"></i>{{ $lhp->surat_kuasa_name }}</a>
                            <label class="inline-flex items-center gap-1 text-red-600"><input type="checkbox" name="remove_surat_kuasa" value="1" class="rounded border-gray-300 text-red-600"> Hapus</label>
                        </div>
                    @endif
                </div>
            </div>

            <div class="flex items-center justify-end gap-3">
                <a href="{{ $editing ? route('lhps.show', $lhp) : route('lhps.index') }}" class="px-5 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-semibold rounded-lg transition">Batal</a>
                <button type="submit" class="px-5 py-2.5 bg-citilinkDarkGreen hover:bg-[#004a40] text-white text-sm font-semibold rounded-lg shadow-md transition flex items-center gap-2">
                    <i class="fa-solid fa-floppy-disk"></i> {{ $editing ? 'Simpan Perubahan' : 'Simpan Draft LHP' }}
                </button>
            </div>
        </form>
    </div>

    <style>
        .tox-tinymce { border-radius: .5rem !important; border-color: #d1d5db !important; }
    </style>

    {{-- Editor rich text (TinyMCE, di-host sendiri di public/vendor/tinymce) --}}
    <script src="{{ asset('vendor/tinymce/tinymce.min.js') }}"></script>
    <script>
        (function () {
            const dark = document.documentElement.classList.contains('dark');
            const token = document.querySelector('meta[name="csrf-token"]').content;

            // Gambar yang disisipkan / ditempel diunggah ke server, bukan disimpan sebagai base64
            const upload = (blobInfo) => new Promise((resolve, reject) => {
                const data = new FormData();
                data.append('file', blobInfo.blob(), blobInfo.filename());
                fetch(@js(route('lhps.images.store')), {
                    method: 'POST', body: data,
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token },
                }).then(async (response) => {
                    const json = await response.json().catch(() => ({}));
                    if (!response.ok) throw new Error(json.message || 'Gambar gagal diunggah.');
                    resolve(json.location);
                }).catch((error) => reject({ message: error.message, remove: true }));
            });

            document.querySelectorAll('[data-lhp-rich]').forEach((el) => window.tinymce.init({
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
                toolbar: 'undo redo | blocks fontsize | bold italic underline strikethrough | forecolor backcolor | '
                    + 'alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | table image link charmap | '
                    + 'removeformat searchreplace fullscreen',
                toolbar_mode: 'sliding',
                block_formats: 'Paragraf=p; Judul 1=h2; Judul 2=h3; Judul 3=h4',
                font_size_formats: '8pt 9pt 10pt 11pt 12pt 14pt 16pt',
                min_height: Number(el.dataset.height) || 180,
                max_height: 720,
                autoresize_bottom_margin: 12,
                paste_data_images: true,
                automatic_uploads: true,
                images_upload_handler: upload,
                image_caption: false,
                image_dimensions: true,
                invalid_elements: 'script,style,iframe,object,embed,form,input,button,video,audio,svg',
                convert_urls: false,
                entity_encoding: 'raw',
                link_target_list: false,
                content_style: 'body { font-family: Calibri, Arial, sans-serif; font-size: 11pt; } img { max-width: 100%; height: auto; } table { border-collapse: collapse; } td, th { border: 1px solid #9ca3af; padding: 2px 6px; }',
                setup(editor) {
                    editor.on('change input undo redo', () => editor.save());
                },
            }));

            // Pastikan isi editor (termasuk gambar yang sedang diunggah) tersimpan ke textarea sebelum form dikirim
            const form = document.querySelector('form[enctype="multipart/form-data"]');
            let ready = false;
            form.addEventListener('submit', (event) => {
                if (ready) return;
                event.preventDefault();
                Promise.all(window.tinymce.get().map((editor) => editor.uploadImages())).finally(() => {
                    window.tinymce.triggerSave();
                    ready = true;
                    form.requestSubmit ? form.requestSubmit(event.submitter || undefined) : form.submit();
                });
            });
        })();
    </script>
</x-app-layout>
