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
<x-app-layout form3d>
    <x-feature-banner
        badge="FORMULIR LAPORAN LHP"
        :title="$editing ? 'Ubah Laporan Hasil Pemeriksaan — '.$lhp->nomor_lhp : 'Draft Laporan Hasil Pemeriksaan (LHP)'"
        icon="fa-solid fa-file-contract"
        description="Draft LHP format resmi: surat pengantar, Kesimpulan dan Rekomendasi, Hasil Pemeriksaan, serta Lampiran (SPT, Surat Kuasa, Matriks Tindak Lanjut). Isi awal disinkronkan dari SPT, Audit Program, dan DTS."
    >
        <x-slot name="actions">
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
                <span>Isian di bawah sudah diisi otomatis dari <strong>SPT</strong> (nomor, tanggal, perihal, latar belakang), <strong>Audit Program</strong> (tujuan, ruang lingkup, metodologi), dan <strong>DTS</strong> (kesimpulan, rekomendasi). Uraian Hasil Pemeriksaan diisi per temuan yang sudah disetujui Penyelia (lihat bagian II.B). Periksa dan lengkapi sebelum disimpan.</span>
            </div>
        @endif

        {{-- Isi dirapikan otomatis saat disimpan (RichText::tidyReport) mengikuti format Template Laporan --}}
        <div class="bg-sky-50 text-sky-800 p-3 rounded-lg border border-sky-200 text-xs flex items-start gap-2" data-lhp-tidy-note>
            <i class="fa-solid fa-wand-magic-sparkles mt-0.5"></i>
            <span>Isi otomatis <strong>dirapikan mengikuti format Template Laporan</strong> saat disimpan: huruf Calibri 11pt hitam, rata kanan-kiri, spasi &amp; baris kosong berlebih dibuang, indent paragraf dibulatkan rapi. Tebal, miring, garis bawah, rata tengah/kanan, daftar bernomor, tabel, dan gambar tetap dipertahankan — tampilan form, Pratinjau, dan cetakan sama.</span>
        </div>

        <form action="{{ $editing ? route('lhps.update', $lhp) : route('lhps.store') }}" method="POST" enctype="multipart/form-data" class="space-y-6">
            @csrf
            @if ($editing)
                @method('PUT')
            @endif

            <!-- Sampul & identitas -->
            <div id="lhp-sec-sampul" class="{{ $card }} scroll-mt-4">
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
                                {{-- Satu Laporan per SPT: SPT yang Laporannya sudah dibuat tidak dapat dipilih --}}
                                @foreach ($draftedSpts ?? [] as $spt)
                                    <option value="{{ $spt->id }}" disabled>{{ $spt->nomor_surat }} - {{ $spt->perihal }} (Laporan sudah dibuat)</option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-[10px] text-gray-400">Mengganti SPT memuat ulang form dengan data SPT tersebut. SPT yang Laporannya sudah dibuat tidak dapat dipilih.</p>
                            @error('spt_id') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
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
            <div id="lhp-sec-surat" class="{{ $card }} scroll-mt-4">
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
            <div id="lhp-sec-kesimpulan" class="{{ $card }} scroll-mt-4">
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
            <div id="lhp-sec-pendahuluan" class="{{ $card }} scroll-mt-4">
                <p class="{{ $heading }}">II. Hasil Pemeriksaan — A. Pendahuluan</p>
                @foreach (Lhp::PENDAHULUAN as $number => $field)
                    {!! $rich($field, 150) !!}
                @endforeach
            </div>

            <!-- II.B Uraian Hasil Pemeriksaan: pengantar (opsional) + uraian satu per satu untuk setiap temuan DTS yang disetujui Penyelia -->
            @php
                $riskClasses = ['CRITICAL' => 'bg-red-600 text-white border-red-700', 'HIGH' => 'bg-red-50 text-red-700 border-red-200', 'MEDIUM' => 'bg-amber-50 text-amber-700 border-amber-200', 'LOW' => 'bg-emerald-50 text-emerald-700 border-emerald-200'];
                $filledIds = $uraianFindings->filter(fn ($f) => filled(trim(RichText::plain($narratives[$f->id] ?? ''))) || str_contains($narratives[$f->id] ?? '', '<img') || str_contains($narratives[$f->id] ?? '', '<table'))->pluck('id')->values();
                $reference = [
                    'kondisi' => 'Kondisi', 'kriteria' => 'Kriteria', 'sebab' => 'Sebab', 'akibat' => 'Akibat',
                    'tanggapan_auditee' => 'Tanggapan Auditee', 'rekomendasi' => 'Rekomendasi',
                ];
            @endphp
            <div id="lhp-sec-uraian" class="{{ $card }} scroll-mt-4" data-lhp-uraian-card
                x-data="{
                    ids: @js($uraianFindings->pluck('id')->values()),
                    active: @js($uraianFindings->first()?->id),
                    filled: @js($filledIds),
                    showRef: true,
                    // Risk per temuan: nilai tersimpan & pilihan Penyelia (tersimpan lewat tombol Simpan)
                    risks: @js($uraianFindings->mapWithKeys(fn ($f) => [$f->id => $f->severity ?: 'MEDIUM'])),
                    savedRisks: @js($uraianFindings->mapWithKeys(fn ($f) => [$f->id => $f->severity ?: 'MEDIUM'])),
                    riskLabels: @js(\App\Models\Finding::SEVERITIES),
                    riskClasses: @js($riskClasses),
                    riskChanged(id) { return this.risks[id] !== this.savedRisks[id]; },
                    get changedRisks() { return this.ids.filter((id) => this.riskChanged(id)).length; },
                    get index() { return this.ids.indexOf(this.active); },
                    isFilled(id) { return this.filled.includes(id); },
                    select(id) {
                        this.active = id;
                        this.$nextTick(() => {
                            const editor = window.tinymce?.get('uraian_temuan_' + id);
                            if (editor) { editor.execCommand('mceAutoResize'); window.dispatchEvent(new Event('resize')); }
                        });
                    },
                    move(step) { const next = this.ids[this.index + step]; if (next) this.select(next); },
                    track(detail) {
                        const id = Number(String(detail.id).replace('uraian_temuan_', ''));
                        if (!this.ids.includes(id)) return;
                        this.filled = detail.filled ? [...new Set([...this.filled, id])] : this.filled.filter((x) => x !== id);
                    },
                    async copyDraft(id) {
                        const editor = window.tinymce?.get('uraian_temuan_' + id);
                        const draft = document.getElementById('uraian-draft-' + id)?.innerHTML ?? '';
                        if (!editor) return;
                        if (editor.getContent({ format: 'text' }).trim() !== '' && !(await window.amsConfirm('Uraian temuan ini sudah berisi. Isi saat ini akan diganti dengan isi DTS.', { title: 'Ganti dengan isi DTS?', okLabel: 'Ya, Ganti', tone: 'warning' }))) return;
                        editor.setContent(draft);
                        editor.save();
                        this.track({ id: editor.id, filled: draft.trim() !== '' });
                        editor.focus();
                    },
                }"
                @lhp-uraian-input.window="track($event.detail)"
                x-effect="$dispatch('lhp-uraian-progress', filled.length)">
                <p class="{{ $heading }}">II. Hasil Pemeriksaan — B. Uraian Hasil Pemeriksaan</p>

                {{-- Pengantar uraian (opsional) --}}
                <div>
                    <label for="uraian_hasil" class="{{ $label }}">Pengantar Uraian <span class="font-normal text-gray-400">(opsional)</span></label>
                    <textarea id="uraian_hasil" name="uraian_hasil" data-lhp-rich data-height="140" rows="4" class="w-full border-gray-300 rounded-lg text-xs">{{ RichText::forEditor(old('uraian_hasil', $lhp->uraian_hasil), true) }}</textarea>
                    <p class="mt-1 text-[10px] text-gray-400">Paragraf sebelum uraian per temuan (bila perlu). Uraian setiap temuan diisi di bawah; judul temuan dicetak otomatis dan masuk Daftar Isi.</p>
                </div>

                @if ($uraianFindings->isEmpty())
                    <div class="rounded-xl border border-dashed border-gray-300 bg-gray-50 p-6 text-center" data-lhp-uraian-empty>
                        <i class="fa-regular fa-folder-open text-2xl text-gray-300"></i>
                        <p class="mt-2 text-sm font-bold text-gray-700">Belum ada temuan DTS yang disetujui Penyelia untuk SPT ini.</p>
                        <p class="mt-1 text-xs text-gray-500">Uraian per temuan dapat diisi setelah temuan pada menu DTS disetujui Penyelia.</p>
                        <a href="{{ route('findings.index') }}" target="_blank" class="mt-3 inline-flex items-center gap-1.5 text-xs font-bold text-citilinkDarkGreen hover:underline">
                            <i class="fa-solid fa-arrow-up-right-from-square"></i> Buka menu DTS
                        </a>
                    </div>
                @else
                    {{-- Progres pengisian --}}
                    <div class="rounded-xl bg-gray-50 border border-gray-100 p-3">
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-bold text-gray-700"><i class="fa-solid fa-list-check mr-1 text-citilinkDarkGreen"></i> Progres uraian temuan</span>
                            <span class="font-semibold text-gray-600" data-lhp-uraian-progress><span x-text="filled.length">{{ $filledIds->count() }}</span> dari {{ $uraianFindings->count() }} temuan sudah diuraikan</span>
                        </div>
                        <div class="mt-2 h-1.5 rounded-full bg-gray-200 overflow-hidden">
                            <div class="h-full rounded-full bg-citilinkDarkGreen transition-all duration-300" style="width: {{ round($filledIds->count() / $uraianFindings->count() * 100) }}%"
                                :style="`width: ${Math.round(filled.length / ids.length * 100)}%`"></div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-[17rem_minmax(0,1fr)] gap-5">
                        {{-- Daftar temuan --}}
                        <aside class="space-y-4">
                            <div>
                                <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-2">Temuan Disetujui ({{ $uraianFindings->count() }})</p>
                                <ul class="space-y-1.5" data-lhp-uraian-list>
                                    @foreach ($uraianFindings as $finding)
                                        <li>
                                            <button type="button" @click="select({{ $finding->id }})"
                                                class="w-full text-left rounded-lg border px-3 py-2 transition flex items-start gap-2"
                                                :class="active === {{ $finding->id }} ? 'border-citilinkDarkGreen bg-emerald-50 ring-1 ring-citilinkDarkGreen' : 'border-gray-200 hover:border-citilinkGreen bg-white'">
                                                <span class="mt-0.5 shrink-0">
                                                    <i class="fa-solid fa-circle-check text-emerald-600" x-show="isFilled({{ $finding->id }})" @unless($filledIds->contains($finding->id)) x-cloak @endunless></i>
                                                    <i class="fa-regular fa-circle text-gray-300" x-show="!isFilled({{ $finding->id }})" @if($filledIds->contains($finding->id)) x-cloak @endif></i>
                                                </span>
                                                <span class="min-w-0 flex-1">
                                                    <span class="block text-xs font-bold text-gray-800 leading-snug">{{ $loop->iteration }}. {{ $finding->title }}</span>
                                                    <span class="mt-1 flex flex-wrap items-center gap-1.5 text-[10px] text-gray-500">
                                                        <span class="font-mono">{{ $finding->nomor_dts }}</span>
                                                        <span class="px-1.5 py-px rounded border font-bold {{ $riskClasses[$finding->severity] ?? 'bg-gray-50 text-gray-600 border-gray-200' }}"
                                                            :class="riskClasses[risks[{{ $finding->id }}]]" x-text="riskLabels[risks[{{ $finding->id }}]]" data-lhp-risk-badge>{{ $finding->risk_level }}</span>
                                                        <span x-show="riskChanged({{ $finding->id }})" x-cloak class="px-1.5 py-px rounded bg-violet-50 text-violet-700 border border-violet-200 font-bold">Diubah</span>
                                                    </span>
                                                </span>
                                            </button>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>

                            @if ($pendingFindings->isNotEmpty())
                                <div data-lhp-uraian-pending>
                                    <p class="text-[11px] font-bold uppercase tracking-wider text-gray-400 mb-2">Menunggu Persetujuan ({{ $pendingFindings->count() }})</p>
                                    <ul class="space-y-1.5">
                                        @foreach ($pendingFindings as $finding)
                                            <li class="rounded-lg border border-dashed border-gray-200 bg-gray-50 px-3 py-2">
                                                <a href="{{ route('findings.show', $finding) }}" target="_blank" class="block text-xs font-semibold text-gray-500 hover:text-citilinkDarkGreen leading-snug">{{ $finding->title }}</a>
                                                <span class="mt-1 block text-[10px] text-gray-400"><i class="fa-regular fa-clock mr-0.5"></i> {{ $finding->approvalStatus()[0] }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                    <p class="mt-1.5 text-[10px] text-gray-400">Dapat diuraikan setelah disetujui Penyelia.</p>
                                </div>
                            @endif
                        </aside>

                        {{-- Panel uraian temuan aktif (panel lain tersembunyi, tetap ikut tersimpan) --}}
                        <div class="min-w-0">
                            @foreach ($uraianFindings as $finding)
                                <section x-show="active === {{ $finding->id }}" @unless($loop->first) x-cloak @endunless class="space-y-3" data-lhp-uraian-panel="{{ $finding->id }}">
                                    <div class="flex flex-wrap items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <p class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Temuan {{ $loop->iteration }} dari {{ $uraianFindings->count() }}</p>
                                            <h4 class="text-sm font-extrabold text-gray-900 leading-snug">{{ $loop->iteration }}. {{ $finding->title }}</h4>
                                        </div>
                                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                                            <a href="{{ route('findings.show', $finding) }}" target="_blank" class="px-3 py-1.5 text-[11px] font-bold rounded-lg border border-gray-200 text-gray-600 hover:border-citilinkGreen hover:text-citilinkDarkGreen transition">
                                                <i class="fa-solid fa-arrow-up-right-from-square mr-1"></i> Buka DTS
                                            </a>
                                            <button type="button" @click="copyDraft({{ $finding->id }})" class="px-3 py-1.5 text-[11px] font-bold rounded-lg bg-citilinkDarkGreen hover:bg-emerald-800 text-white transition">
                                                <i class="fa-regular fa-copy mr-1"></i> Salin isi DTS sebagai draf
                                            </button>
                                        </div>
                                    </div>

                                    {{-- Risk temuan: Penyelia SPT dapat mengubahnya (tercatat di Log Aktivitas & diberitahukan ke Ketua Tim / Anggota Tim) --}}
                                    <div class="rounded-xl border px-4 py-3 flex flex-wrap items-center gap-x-4 gap-y-2"
                                        :class="riskChanged({{ $finding->id }}) ? 'border-violet-200 bg-violet-50/60' : 'border-gray-200 bg-gray-50'" data-lhp-risk-control="{{ $finding->id }}">
                                        <span class="text-[11px] font-bold uppercase tracking-wider text-gray-500"><i class="fa-solid fa-gauge-high mr-1 text-citilinkDarkGreen"></i> Risk</span>
                                        @if ($canChangeRisk)
                                            <input type="hidden" name="risk_temuan[{{ $finding->id }}]" value="{{ $finding->severity ?: 'MEDIUM' }}" :value="risks[{{ $finding->id }}]">
                                            <div class="inline-flex rounded-lg border border-gray-200 bg-white p-0.5" role="radiogroup" aria-label="Risk temuan {{ $finding->nomor_dts }}">
                                                @foreach (array_reverse(\App\Models\Finding::SEVERITIES, true) as $key => $text)
                                                    <button type="button" role="radio" @click="risks[{{ $finding->id }}] = @js($key)" :aria-checked="risks[{{ $finding->id }}] === @js($key)"
                                                        class="px-3 py-1 rounded-md text-[11px] font-bold transition border"
                                                        :class="risks[{{ $finding->id }}] === @js($key) ? riskClasses[@js($key)] + ' shadow-sm' : 'border-transparent text-gray-500 hover:text-gray-800'">{{ $text }}</button>
                                                @endforeach
                                            </div>
                                            <span x-show="riskChanged({{ $finding->id }})" x-cloak class="text-[11px] text-violet-700 font-semibold">
                                                <span x-text="riskLabels[savedRisks[{{ $finding->id }}]]"></span> <i class="fa-solid fa-arrow-right text-[9px] mx-0.5"></i> <span x-text="riskLabels[risks[{{ $finding->id }}]]"></span>
                                                · tersimpan saat Anda menekan Simpan
                                                <button type="button" @click="risks[{{ $finding->id }}] = savedRisks[{{ $finding->id }}]" class="ml-1 underline hover:text-violet-900">Batalkan</button>
                                            </span>
                                            <span x-show="!riskChanged({{ $finding->id }})" class="text-[10px] text-gray-400">Hanya Penyelia yang dapat mengubah Risk. Perubahan dicatat di Log Aktivitas dan diberitahukan ke Ketua Tim &amp; Anggota Tim.</span>
                                        @else
                                            <span class="px-2 py-0.5 rounded border text-[11px] font-bold {{ $riskClasses[$finding->severity] ?? 'bg-gray-50 text-gray-600 border-gray-200' }}">{{ $finding->risk_level }}</span>
                                            <span class="text-[10px] text-gray-400"><i class="fa-solid fa-lock mr-0.5"></i> Risk hanya dapat diubah oleh Penyelia SPT.</span>
                                        @endif
                                    </div>

                                    <template id="uraian-draft-{{ $finding->id }}">{!! Lhp::narrativeDraft($finding) !!}</template>
                                    <div>
                                        <label for="uraian_temuan_{{ $finding->id }}" class="sr-only">Uraian temuan {{ $finding->title }}</label>
                                        <textarea id="uraian_temuan_{{ $finding->id }}" name="uraian_temuan[{{ $finding->id }}]" data-lhp-rich data-lhp-uraian-editor data-height="320" rows="8"
                                            class="w-full border-gray-300 rounded-lg text-xs">{{ RichText::forEditor($narratives[$finding->id] ?? '', true) }}</textarea>
                                    </div>

                                    {{-- Referensi DTS (read-only) --}}
                                    <div class="rounded-xl border border-gray-200 overflow-hidden">
                                        <button type="button" @click="showRef = !showRef" class="w-full flex items-center justify-between gap-2 px-4 py-2.5 bg-gray-50 text-left text-xs font-bold text-gray-700">
                                            <span><i class="fa-solid fa-book-open mr-1 text-citilinkDarkGreen"></i> Referensi DTS — {{ $finding->nomor_dts }}</span>
                                            <i class="fa-solid fa-chevron-down text-gray-400 transition" :class="showRef && 'rotate-180'"></i>
                                        </button>
                                        <div x-show="showRef" class="px-4 py-3 space-y-3 text-xs text-gray-700 max-h-[28rem] overflow-y-auto">
                                            <div class="flex flex-wrap gap-x-6 gap-y-1 text-[11px] text-gray-500">
                                                <span>Risk Rating: <strong class="text-gray-700">{{ $finding->risk_level }}</strong></span>
                                                @if ($finding->exposure_label)
                                                    <span>Potensi Exposure: <strong class="text-gray-700">{{ $finding->exposure_label }}</strong></span>
                                                @endif
                                                @if ($finding->department)
                                                    <span>Group Divisi: <strong class="text-gray-700">{{ $finding->department->code ?: $finding->department->name }}</strong></span>
                                                @endif
                                            </div>
                                            @foreach ($reference as $field => $title)
                                                @if (filled($finding->{$field}))
                                                    <div>
                                                        <p class="text-[10px] font-black uppercase tracking-wider text-citilinkDarkGreen">{{ $title }}</p>
                                                        <div class="leading-relaxed [&_p]:my-1 [&_ol]:list-decimal [&_ol]:pl-5 [&_ul]:list-disc [&_ul]:pl-5 [&_table]:border-collapse [&_td]:border [&_td]:border-gray-300 [&_td]:px-1.5 [&_th]:border [&_th]:border-gray-300 [&_th]:px-1.5 [&_img]:max-w-full">{!! RichText::render($finding->{$field}) !!}</div>
                                                    </div>
                                                @endif
                                            @endforeach
                                        </div>
                                    </div>

                                    <div class="flex items-center justify-between gap-2">
                                        <button type="button" @click="move(-1)" :disabled="index <= 0" class="px-3 py-1.5 text-[11px] font-bold rounded-lg border border-gray-200 text-gray-600 hover:border-citilinkGreen disabled:opacity-40 disabled:cursor-not-allowed">
                                            <i class="fa-solid fa-chevron-left mr-1"></i> Sebelumnya
                                        </button>
                                        <button type="button" @click="move(1)" :disabled="index >= ids.length - 1" class="px-3 py-1.5 text-[11px] font-bold rounded-lg border border-gray-200 text-gray-600 hover:border-citilinkGreen disabled:opacity-40 disabled:cursor-not-allowed">
                                            Berikutnya <i class="fa-solid fa-chevron-right ml-1"></i>
                                        </button>
                                    </div>
                                </section>
                            @endforeach
                        </div>
                    </div>
                @endif

                @include('lhp.partials.risk-log', ['riskLogs' => $riskLogs])
            </div>

            <!-- II.C Lampiran -->
            <div id="lhp-sec-lampiran" class="{{ $card }} scroll-mt-4">
                <p class="{{ $heading }}">II. Hasil Pemeriksaan — C. Lampiran</p>
                <ol class="text-xs text-gray-600 space-y-1 list-decimal pl-4">
                    <li><strong>Surat Tugas</strong> — otomatis dari dokumen SPT yang dipilih.</li>
                    <li><strong>Surat Kuasa</strong> — unggah di bawah (bila ada).</li>
                    <li><strong>Matriks Tindak Lanjut</strong> — Temuan &amp; Rekomendasi diisi di bawah; masuk ke menu Recommendations setelah Laporan bertanda tangan diunggah.</li>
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

                {{-- Matriks Tindak Lanjut per temuan (disetujui Penyelia): Target Waktu + Temuan & Rekomendasi diketik bebas.
                     Kosong → MTL memakai isi DTS. Masuk menu Recommendations saat Laporan bertanda tangan diunggah. --}}
                <div data-lhp-mtl-form>
                    <p class="text-xs font-bold text-gray-700 mb-1"><i class="fa-solid fa-table-list mr-1 text-citilinkDarkGreen"></i> Matriks Tindak Lanjut</p>
                    <p class="text-[10px] text-gray-400 mb-3">Ketik Temuan &amp; Rekomendasi setiap temuan (judul temuan tetap tampil tebal di MTL), atau klik <strong>Salin DTS</strong> untuk memulai dari <strong>Kesimpulan</strong> temuan di DTS. Selama kosong, MTL memakai Kesimpulan DTS. Rekomendasi masuk ke menu <strong>Recommendations</strong> setelah Laporan bertanda tangan diunggah. Target Waktu opsional.</p>
                    @if ($uraianFindings->isEmpty())
                        <p class="text-xs text-gray-400 italic rounded-lg border border-dashed border-gray-300 bg-gray-50 px-3 py-3">Belum ada temuan DTS yang disetujui Penyelia untuk SPT ini.</p>
                    @else
                        <div class="space-y-4">
                            @foreach ($uraianFindings as $finding)
                                @php
                                    $mtlItem = $mtlItems->get($finding->id);
                                    $mtlTemuan = (string) old('mtl_temuan.'.$finding->id, $mtlItem?->temuan);
                                    $mtlRekomendasi = (string) old('mtl_rekomendasi.'.$finding->id, $mtlItem?->rekomendasi);
                                    // Sumber "Salin DTS": bagian Kesimpulan temuan di DTS (Temuan & Rekomendasi), bukan Kondisi
                                    $refTemuan = trim((string) $finding->kesimpulan_temuan);
                                    $refRekomendasi = trim((string) $finding->kesimpulan_rekomendasi);
                                @endphp
                                <div class="rounded-lg border border-gray-200 overflow-hidden" data-lhp-mtl-item="{{ $finding->id }}"
                                    x-data="{ temuan: @js($mtlTemuan), rekomendasi: @js($mtlRekomendasi) }">
                                    <div class="flex flex-col sm:flex-row items-start justify-between gap-3 px-4 py-3 bg-gray-50 border-b border-gray-200">
                                        <div class="flex items-start gap-3 min-w-0 flex-1">
                                            <span class="shrink-0 w-6 h-6 rounded-full bg-citilinkDarkGreen text-white text-[11px] font-bold flex items-center justify-center">{{ $loop->iteration }}</span>
                                            <div class="min-w-0">
                                                <p class="font-mono text-[10px] font-bold text-gray-400">{{ $finding->nomor_dts }} · UIC {{ $finding->uicCodes() ?: '-' }}</p>
                                                <p class="text-xs font-bold text-gray-900 leading-snug">{{ $finding->title }}</p>
                                            </div>
                                        </div>
                                        <div class="w-44 shrink-0">
                                            <label for="target_temuan_{{ $finding->id }}" class="block text-[10px] font-bold uppercase tracking-wider text-gray-500 mb-1">Target Waktu</label>
                                            <input id="target_temuan_{{ $finding->id }}" type="date" name="target_temuan[{{ $finding->id }}]"
                                                value="{{ old('target_temuan.'.$finding->id, $finding->target_selesai?->toDateString()) }}"
                                                class="w-full border-gray-300 rounded-lg shadow-sm focus:border-citilinkGreen focus:ring-citilinkGreen text-xs">
                                        </div>
                                    </div>
                                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 p-4">
                                        @foreach ([
                                            ['key' => 'temuan', 'name' => 'mtl_temuan', 'label' => 'Temuan', 'ref' => $refTemuan, 'hint' => 'Uraian singkat temuan di bawah judul (mis. poin-poin kondisi).'],
                                            ['key' => 'rekomendasi', 'name' => 'mtl_rekomendasi', 'label' => 'Rekomendasi', 'ref' => $refRekomendasi, 'hint' => 'Satu butir per baris, mis. "1. Agar ...". Masuk ke menu Recommendations.'],
                                        ] as $field)
                                            <div class="flex flex-col">
                                                {{-- Satu baris sejajar: label + status di kiri, tombol Salin DTS di kanan --}}
                                                <div class="flex items-center justify-between gap-2 mb-1.5 min-h-[28px]">
                                                    <label for="{{ $field['name'] }}_{{ $finding->id }}" class="flex items-center gap-1.5 text-xs font-semibold text-gray-700 whitespace-nowrap">
                                                        {{ $field['label'] }}
                                                        <span x-show="!{{ $field['key'] }}.trim()" title="Selama kosong, MTL memakai Kesimpulan DTS"
                                                            class="px-1.5 py-0.5 rounded bg-amber-50 border border-amber-200 text-amber-700 text-[10px] font-bold">Belum diisi</span>
                                                    </label>
                                                    @if (filled($field['ref']))
                                                        <button type="button" data-mtl-copy="{{ $field['key'] }}" title="Salin Kesimpulan {{ $field['label'] }} dari DTS"
                                                            @click="if (!{{ $field['key'] }}.trim() || await window.amsConfirm('Ganti isian {{ $field['label'] }} dengan Kesimpulan DTS?')) { {{ $field['key'] }} = @js($field['ref']) }"
                                                            class="shrink-0 px-2.5 py-1 text-[11px] font-bold rounded-lg bg-citilinkDarkGreen hover:bg-emerald-800 text-white transition whitespace-nowrap">
                                                            <i class="fa-regular fa-copy mr-1"></i> Salin DTS
                                                        </button>
                                                    @endif
                                                </div>
                                                <textarea id="{{ $field['name'] }}_{{ $finding->id }}" name="{{ $field['name'] }}[{{ $finding->id }}]" rows="6" maxlength="10000"
                                                    x-model="{{ $field['key'] }}" placeholder="{{ $field['hint'] }}"
                                                    class="w-full flex-1 border-gray-300 rounded-lg shadow-sm focus:border-citilinkGreen focus:ring-citilinkGreen text-xs leading-relaxed"></textarea>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            {{-- Bar aksi melayang (pola sama dengan form DTS): selalu terlihat di bawah layar walau form panjang --}}
            {{-- Latar putih solid & bayangan lewat style: kelas Tailwind baru belum tentu ada di CSS hasil build --}}
            <div class="sticky bottom-0 z-30 border border-gray-200 px-4 py-3 flex flex-wrap items-center justify-between gap-3" data-lhp-actionbar
                style="background-color: #ffffff; border-radius: 0.75rem 0.75rem 0 0; box-shadow: 0 -6px 20px rgba(0, 0, 0, 0.10);">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2 min-w-0">
                    <p class="text-xs text-gray-700 whitespace-nowrap">
                        <span class="font-mono font-bold text-citilinkDarkGreen">{{ $lhp->nomor_lhp ?: 'Draft LHP' }}</span>
                        @if ($uraianFindings->isNotEmpty())
                            {{-- Progres uraian per temuan (dikirim kartu II.B lewat event lhp-uraian-progress) --}}
                            · <span x-data="{ done: {{ $filledIds->count() }} }" @lhp-uraian-progress.window="done = $event.detail"><span x-text="done">{{ $filledIds->count() }}</span>/{{ $uraianFindings->count() }} temuan diuraikan</span>
                        @endif
                    </p>
                    @if ($errors->any())
                        <span class="px-2 py-0.5 rounded-md bg-red-50 text-red-700 text-[11px] font-bold"><i class="fa-solid fa-triangle-exclamation mr-0.5"></i> Ada kesalahan</span>
                    @endif
                    {{-- Lompat ke bagian form --}}
                    <div class="flex flex-wrap items-center gap-1" aria-label="Lompat ke bagian">
                        @foreach (['lhp-sec-sampul' => ['Sampul', 'Sampul & Identitas LHP'], 'lhp-sec-surat' => ['Surat', 'Surat Pengantar'], 'lhp-sec-kesimpulan' => ['I', 'I. Kesimpulan dan Rekomendasi'], 'lhp-sec-pendahuluan' => ['II.A', 'II.A Pendahuluan'], 'lhp-sec-uraian' => ['II.B', 'II.B Uraian Hasil Pemeriksaan'], 'lhp-sec-lampiran' => ['II.C', 'II.C Lampiran']] as $target => [$short, $title])
                            <button type="button" title="{{ $title }}" data-lhp-jump
                                onclick="document.getElementById(@js($target))?.scrollIntoView({ behavior: 'smooth', block: 'start' })"
                                class="px-2 h-7 rounded-md text-[11px] font-bold border bg-white text-gray-600 border-gray-200 hover:border-citilinkGreen hover:text-citilinkDarkGreen transition">{{ $short }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="flex items-center gap-3 ml-auto shrink-0">
                    <a href="{{ $editing ? route('lhps.show', $lhp) : route('lhps.index') }}" class="text-center px-5 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-semibold rounded-lg">Batal</a>
                    <button type="submit" class="justify-center px-5 py-2.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-sm font-bold rounded-lg shadow-md flex items-center gap-2">
                        <i class="fa-solid fa-floppy-disk"></i> {{ $editing ? 'Simpan Perubahan' : 'Simpan Draft LHP' }}
                    </button>
                </div>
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
                // Ukuran / warna huruf tidak ditawarkan: isi diseragamkan ke format Template Laporan saat disimpan
                toolbar: 'undo redo | blocks | bold italic underline strikethrough | '
                    + 'alignleft aligncenter alignright alignjustify | bullist numlist amsnumbering outdent indent amsruler | table image link charmap | '
                    + 'removeformat searchreplace fullscreen',
                toolbar_mode: 'sliding',
                block_formats: 'Paragraf=p; Judul 1=h2; Judul 2=h3; Judul 3=h4',
                // Tombol Indent memakai cm (sama dengan penggaris & perapi isi)
                indentation: '1cm',
                indent_use_margin: true,
                min_height: Number(el.dataset.height) || 180,
                max_height: 720,
                autoresize_bottom_margin: 12,
                paste_data_images: true,
                // Klik kanan di daftar bernomor: Lanjutkan / Mulai ulang / Atur nomor awal (resources/js/editor-tools.js)
                contextmenu: 'link image table amsnumbering',
                // Tempel dari Word: format bawaan (indentasi, margin, font, spasi) dibuang otomatis (resources/js/app.js)
                paste_postprocess: (editor, args) => window.amsCleanPaste?.(args.node),
                automatic_uploads: true,
                images_upload_handler: upload,
                image_caption: false,
                image_dimensions: true,
                invalid_elements: 'script,style,iframe,object,embed,form,input,button,video,audio,svg',
                convert_urls: false,
                entity_encoding: 'raw',
                link_target_list: false,
                // Enter = pindah satu baris (tanpa jarak antarparagraf), sama dengan tampilan dokumen LHP
                // Sama dengan .lhp-rich di lhp/document.blade.php: lebar teks 155mm (A4), Calibri 11pt, rata kanan-kiri
                content_style: 'body { font-family: Calibri, Carlito, Arial, sans-serif; font-size: 11pt; line-height: 1.35; color: ' + (dark ? '#e5e7eb' : '#000') + '; text-align: justify; max-width: 155mm; margin: 12px auto; padding: 0 4px; overflow-wrap: anywhere; }'
                    + ' p { margin: 0; } ol, ul { margin: 0 0 3mm; padding-left: 6mm; } li { margin-bottom: .8mm; }'
                    + ' h2, h3, h4 { font-size: 11pt; font-weight: 700; margin: 4mm 0 1.5mm; text-align: left; }'
                    + ' table { border-collapse: collapse; max-width: 100%; margin: 0 auto 3mm; font-size: 8.5pt; } td, th { border: 1px solid #6b7280; padding: .6mm 1.6mm; vertical-align: top; text-align: left; }'
                    + ' img { max-width: 100%; height: auto; display: block; margin: 0 auto 3mm; } a { color: #1d4ed8; }',
                setup(editor) {
                    // Penggaris indent paragraf & penomoran lanjut (resources/js/editor-tools.js)
                    window.amsEditorSetup?.(editor);
                    editor.on('change input undo redo', () => {
                        editor.save();
                        // Uraian per temuan: kabari daftar temuan (ikon sudah diuraikan & progres)
                        if (el.hasAttribute('data-lhp-uraian-editor')) {
                            const html = editor.getContent();
                            window.dispatchEvent(new CustomEvent('lhp-uraian-input', { detail: {
                                id: editor.id,
                                filled: editor.getContent({ format: 'text' }).trim() !== '' || /<(img|table)/i.test(html),
                            } }));
                        }
                    });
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
