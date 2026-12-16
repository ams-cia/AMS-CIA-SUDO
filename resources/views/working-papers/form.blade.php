@use('App\Models\WorkingPaper')
@use('App\Models\WorkingPaperAttachment')
@use('App\Support\RichText')
<x-app-layout form3d>
    @php
        $editing = $paper->exists;
        $inputClass = 'w-full border-gray-300 rounded-lg shadow-sm text-sm focus:border-citilinkGreen focus:ring-citilinkGreen';
        $textareaClass = $inputClass.' leading-relaxed';
        $readonlyClass = 'px-3 py-2 rounded-lg bg-gray-50 border border-gray-100 text-sm';
        // Data engagement + sinkronisasi SPT & Audit Program (WorkingPaperController::syncInfo)
        $engagementData = $engagements->mapWithKeys(fn ($e) => [$e->id => [
            'year' => $e->start_date->year,
            'start' => $e->start_date->toDateString(),
            'end' => $e->end_date->toDateString(),
            'objective' => $e->objective,
            'division' => $e->department?->name,
            'team' => $e->auditTeam(),
        ] + $sync[$e->id]]);
        // Bagian KKP (KKP 1, KKP 2, ...): Judul KKP, Disiapkan oleh, Hasil Analisis
        $sectionFields = ['id', 'title', 'prepared_by', ...array_keys(WorkingPaper::ANALYSIS_SECTIONS)];
        // Bagian yang sudah disimpan orang lain terkunci: hanya penyusunnya (atau Administrator) yang dapat mengubahnya
        $isAdmin = auth()->user()->isAdministrator();
        // Penyelia hanya melihat KKP: seluruh Judul KKP terkunci, Simpan & Batal nonaktif
        $viewOnly = $paper->exists && $paper->isViewOnlyFor(auth()->user());
        $stored = $paper->sections->loadMissing('preparer')->keyBy('id');
        $sections = collect(old('sections', $paper->sections->map(fn ($s) => $s->only($sectionFields))->all()))
            ->map(function ($s) use ($sectionFields, $stored, $isAdmin, $paper, $viewOnly) {
                $owned = $stored->get((int) ($s['id'] ?? 0));
                $locked = $owned && ($viewOnly || ! $owned->canEdit(auth()->user()));
                $s = $locked ? $owned->only($sectionFields) : $s;
                if (! $locked && ! $isAdmin) {
                    $s['prepared_by'] = auth()->id();
                }

                // Hasil analisis: isi awal editor rich text; bagian terkunci ditampilkan sebagai HTML siap baca
                $analysis = collect(WorkingPaper::ANALYSIS_SECTIONS)->keys();

                return collect($sectionFields)->mapWithKeys(fn ($f) => [$f => $analysis->contains($f) ? RichText::forEditor(RichText::templateFont($s[$f] ?? null)) : (string) ($s[$f] ?? '')])->all() + [
                    'locked' => $locked,
                    'owner' => $locked ? $owned->preparer?->name : null,
                    // Alasan terkunci: milik penyusun lain, atau sudah diajukan / disetujui Ketua Tim
                    'lock_reason' => ! $locked ? null : ($viewOnly ? 'Penyelia hanya dapat melihat' : ($owned->isOpen()
                        ? 'Hanya dapat diubah oleh '.($owned->preparer?->name ?? 'penyusunnya')
                        : $owned->review_status_label.' — terkunci sampai dikembalikan Ketua Tim')),
                    'html' => $locked ? $analysis->mapWithKeys(fn ($f) => [$f => $paper->rich($owned->{$f})])->all() : (object) [],
                ];
            })
            ->values();
        $config = [
            'editing' => $editing,
            'admin' => $isAdmin,
            'viewOnly' => $viewOnly,
            'userId' => (string) auth()->id(),
            'engagements' => $engagementData,
            'leaders' => $leaders,
            'previewCode' => $previewCode,
            'nextCodes' => $engagements->pluck('start_date')->map->year->unique()->mapWithKeys(fn ($y) => [$y => WorkingPaper::nextCode($y)]),
            'engagementId' => (string) old('audit_engagement_id', $paper->audit_engagement_id ?? ''),
            'sections' => $sections,
            'blank' => array_fill_keys($sectionFields, '') + ['locked' => false, 'owner' => null, 'html' => (object) []],
            // Lampiran (banyak file) + popup pratinjau; nama file dapat di-mention (@) pada isian
            'attachments' => $paper->attachments->map->viewerData()->values(),
            'fileTypes' => WorkingPaper::FILE_TYPES,
            'fileKinds' => WorkingPaperAttachment::KINDS,
            'fileMaxKb' => WorkingPaper::FILE_MAX_KB,
            'filesPerUpload' => WorkingPaper::FILES_PER_UPLOAD,
            'editorBase' => asset('vendor/tinymce'),
        ];
        $analysisHints = [
            'proses_konfirmasi' => 'Konfirmasi / klarifikasi kepada Group Divisi atau pihak terkait beserta hasilnya.',
            'kondisi' => 'Fakta yang ditemukan (what is).',
            'kriteria' => 'Ketentuan / standar yang seharusnya (what should be) — SOP, kebijakan, regulasi.',
            'sebab' => 'Penyebab terjadinya kondisi.',
            'akibat' => 'Dampak / risiko yang timbul dari kondisi.',
            'rekomendasi' => 'Usulan perbaikan kepada Group Divisi.',
        ];
        $reviewerName = $editing ? ($paper->reviewer ?? $paper->ketuaTim)?->formatted_name : null;
    @endphp

    <x-feature-banner
        badge="FIELDWORK & REVIEW"
        icon="fa-regular fa-folder-open"
        :title="$editing ? 'Edit Kertas Kerja '.$paper->wp_code : 'Buat KKP Baru'"
        description="Kertas Kerja Pemeriksaan (KKP) format DA-005KKP: identitas pemeriksaan, Nomor KKP, lalu satu atau lebih Judul KKP beserta hasil analisisnya (setiap Judul KKP dicetak pada halaman tersendiri)."
    >
        <x-slot name="actions">
            <a href="{{ $editing ? route('working-papers.show', $paper) : route('working-papers.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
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

    @if ($openComments->isNotEmpty())
        <!-- Daftar revisi dari komentar tinjauan Ketua Tim -->
        <div class="mb-6 bg-amber-50 border border-amber-200 border-l-4 border-l-amber-500 rounded-xl p-4 text-xs text-amber-900" data-open-comments>
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <p class="font-extrabold text-amber-950"><i class="fa-regular fa-comment-dots mr-1"></i> {{ $openComments->count() }} komentar tinjauan perlu ditindaklanjuti</p>
                <a href="{{ route('working-papers.show', $paper) }}" class="font-bold text-citilinkDarkGreen hover:underline">Balas / lihat di dokumen →</a>
            </div>
            <ul class="space-y-2">
                @foreach ($openComments as $thread)
                    <li class="bg-white border border-amber-100 rounded-lg p-3">
                        <p class="text-[10px] font-bold uppercase tracking-wide text-gray-400">{{ $thread['section_label'] ?? 'Komentar umum' }}</p>
                        @if ($thread['quote'])
                            <p class="mt-0.5 border-l-2 border-amber-400 pl-2 italic text-gray-500 line-clamp-2">“{{ $thread['quote'] }}”</p>
                        @endif
                        <p class="mt-1 text-gray-800 whitespace-pre-line"><strong>{{ $thread['author']['name'] }}</strong>: {{ $thread['body'] }}</p>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($engagements->isEmpty())
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm py-14 text-center">
            <i class="fa-solid fa-handshake text-3xl text-gray-300 mb-3 block"></i>
            <p class="text-sm font-bold text-gray-700">Belum ada Audit Engagement</p>
            <p class="text-xs text-gray-500 mt-1">Kertas kerja disusun per engagement. Buat engagement terlebih dahulu.</p>
            <a href="{{ route('audit-engagements.create') }}" class="mt-3 inline-block text-xs font-bold text-citilinkDarkGreen hover:underline">+ New Engagement</a>
        </div>
    @else
        <form method="POST" action="{{ $editing ? route('working-papers.update', $paper) : route('working-papers.store') }}" enctype="multipart/form-data"
            x-data="workingPaperForm(@js($config))" @submit="if (viewOnly) $event.preventDefault(); else submitting = true" class="grid grid-cols-1 xl:grid-cols-[1fr_22rem] gap-6 items-start">
            @csrf
            @if ($editing) @method('PUT') @endif

            <div class="space-y-6">
                <!-- 1. Engagement + sinkronisasi SPT & Audit Program -->
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-4">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2"><i class="fa-solid fa-handshake mr-2"></i> Engagement</h3>
                    <div>
                        <label for="audit_engagement_id" class="block text-xs font-semibold text-gray-700 mb-1">Engagement <span class="text-red-500">*</span></label>
                        <select id="audit_engagement_id" name="audit_engagement_id" x-model="engagementId" @change="applyEngagement()" required :disabled="editing" class="{{ $inputClass }} disabled:bg-gray-100">
                            <option value="">-- Pilih Engagement --</option>
                            @foreach ($engagements as $engagement)
                                <option value="{{ $engagement->id }}">{{ $engagement->engagement_code }} — {{ $engagement->title }}</option>
                            @endforeach
                            {{-- Satu KKP per engagement: engagement yang KKP-nya sudah dibuat tidak dapat dipilih lagi --}}
                            @foreach ($lockedEngagements ?? [] as $locked)
                                <option value="" disabled data-kkp-locked>{{ $locked['engagement']->engagement_code }} — {{ $locked['engagement']->title }} (KKP sudah dibuat: {{ $locked['wp_code'] }})</option>
                            @endforeach
                        </select>
                        @if (! $editing && collect($lockedEngagements ?? [])->isNotEmpty())
                            <p class="mt-1 text-[11px] text-gray-500"><i class="fa-solid fa-lock text-gray-400"></i> Engagement yang KKP-nya sudah dibuat tidak dapat dipilih. Tambahkan Judul KKP baru melalui <strong>Isi / Edit KKP</strong> pada KKP tersebut.</p>
                        @endif
                        <p class="mt-1 text-[10px] text-gray-400" x-show="!current">Pilih engagement untuk menampilkan informasi SPT dan Audit Program.</p>
                    </div>

                    <template x-if="current">
                        <div class="space-y-4" data-sync-panel>
                            <!-- Dari SPT -->
                            <div class="rounded-lg border border-emerald-100 bg-emerald-50/60 p-4">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-citilinkDarkGreen mb-3"><i class="fa-solid fa-file-signature mr-1.5"></i> Informasi Surat Perintah Tugas</p>
                                <template x-if="current.spt">
                                    <dl class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-3 text-xs">
                                        <div>
                                            <dt class="text-gray-500">No. SPT</dt>
                                            <dd class="font-mono font-bold text-gray-900 text-[11px]" x-text="current.spt.number"></dd>
                                        </div>
                                        <div>
                                            <dt class="text-gray-500">Periode Audit</dt>
                                            <dd class="font-semibold text-gray-900" x-text="current.spt.period || 'Belum ditentukan pada SPT'"></dd>
                                        </div>
                                        <div class="md:col-span-2">
                                            <dt class="text-gray-500">Menimbang</dt>
                                            <dd class="mt-0.5 text-gray-800 leading-relaxed whitespace-pre-line max-h-40 overflow-y-auto" x-text="current.spt.menimbang || '-'"></dd>
                                        </div>
                                        <div class="md:col-span-2">
                                            <dt class="text-gray-500">Ditugaskan Oleh</dt>
                                            <dd class="font-semibold text-gray-900" x-text="current.spt.assigned_by || '-'"></dd>
                                        </div>
                                        <div class="md:col-span-2">
                                            <dt class="text-gray-500">Petugas Audit</dt>
                                            <dd class="mt-1 grid grid-cols-[7.5rem_minmax(0,1fr)] gap-x-3 gap-y-1">
                                                <template x-for="group in current.spt.team" :key="group.role">
                                                    <div class="contents">
                                                        <span class="text-gray-500" x-text="group.role"></span>
                                                        <span class="font-semibold text-gray-900" x-text="group.names.join(', ')"></span>
                                                    </div>
                                                </template>
                                            </dd>
                                        </div>
                                    </dl>
                                </template>
                                <p x-show="!current.spt" class="text-xs text-amber-700"><i class="fa-solid fa-triangle-exclamation mr-1"></i> Engagement ini belum ditautkan ke SPT.</p>
                            </div>

                            <!-- Dari Audit Program: Sasaran, Tujuan, Ruang Lingkup, Identifikasi Resiko, Teknik (hanya-baca) -->
                            @if (\App\Support\Portal::isRiksus())
                                {{-- Audit Khusus (Riksus) tanpa Audit Program: Sasaran s.d. Teknik diisi langsung di KKP --}}
                                <div class="rounded-lg border border-emerald-100 bg-emerald-50/60 p-4 space-y-3" data-program-panel>
                                    <p class="text-[11px] font-bold uppercase tracking-wider text-citilinkDarkGreen"><i class="fa-solid fa-list-check mr-1.5"></i> Sasaran &amp; Ruang Lingkup Pemeriksaan Khusus</p>
                                    <p class="text-[10px] text-gray-500 -mt-2">Audit Khusus tidak memakai Audit Program: isi langsung di sini.</p>
                                    @foreach (WorkingPaper::PROGRAM_FIELDS as $field => $label)
                                        <div>
                                            <label for="program-{{ $field }}" class="block text-xs font-semibold text-gray-700 mb-1">{{ $label }}</label>
                                            <textarea id="program-{{ $field }}" name="{{ $field }}" rows="{{ $field === 'sasaran_pemeriksaan' ? 2 : 3 }}" @disabled($viewOnly)
                                                class="{{ $textareaClass }}">{{ old($field, RichText::plain($paper->{$field})) }}</textarea>
                                            <x-input-error :messages="$errors->get($field)" class="mt-1" />
                                        </div>
                                    @endforeach
                                </div>
                            @else
                            <div class="rounded-lg border border-emerald-100 bg-emerald-50/60 p-4" data-program-panel>
                                <p class="text-[11px] font-bold uppercase tracking-wider text-citilinkDarkGreen mb-1"><i class="fa-solid fa-list-check mr-1.5"></i> Informasi Audit Program</p>
                                <p class="text-[10px] text-gray-500 mb-3">
                                    Diambil langsung dari Audit Program engagement ini<span x-show="current.programs.length" x-text="' (' + current.programs.map(p => p.code).join(', ') + ')'"></span>
                                    dan tidak dapat diubah di sini — perbaiki lewat menu Audit Program.
                                </p>
                                <template x-if="current.programs.length || current.program.some(item => item.text)">
                                    <dl class="grid grid-cols-1 gap-y-3 text-xs">
                                        <template x-for="item in current.program" :key="item.label">
                                            <div>
                                                <dt class="text-gray-500" x-text="item.label"></dt>
                                                <dd class="mt-0.5 leading-relaxed whitespace-pre-line" :class="item.text ? 'text-gray-900' : 'text-gray-400 italic'"
                                                    x-text="item.text || 'Belum diisi pada Audit Program'"></dd>
                                            </div>
                                        </template>
                                    </dl>
                                </template>
                                <p x-show="!current.programs.length" class="mt-2 text-xs text-amber-700"><i class="fa-solid fa-triangle-exclamation mr-1"></i> Belum ada prosedur Audit Program untuk engagement ini. Sasaran, Tujuan, Ruang Lingkup, Identifikasi Resiko, dan Teknik akan terisi setelah Audit Program dibuat.</p>
                            </div>
                            @endif
                        </div>
                    </template>
                </div>

                <!-- 2. Identitas Pemeriksaan (halaman 1 DA-005KKP) -->
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-4">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2"><i class="fa-solid fa-id-card mr-2"></i> Identitas Pemeriksaan</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <p class="block text-xs font-semibold text-gray-700 mb-1">Obyek Pemeriksaan</p>
                            <p class="{{ $readonlyClass }}" :class="current?.division ? 'text-gray-800' : 'text-gray-400'" x-text="current ? (current.division || '-') : 'Pilih engagement dahulu'"></p>
                            <p class="mt-1 text-[10px] text-gray-400">Group Divisi engagement (otomatis).</p>
                        </div>
                        <div>
                            <label for="periode_pemeriksaan" class="block text-xs font-semibold text-gray-700 mb-1">Periode Pemeriksaan</label>
                            <input id="periode_pemeriksaan" type="text" name="periode_pemeriksaan" value="{{ old('periode_pemeriksaan', $paper->periode_pemeriksaan) }}" maxlength="255"
                                placeholder="mis. Januari s.d. Juni 2026" class="{{ $inputClass }}">
                        </div>
                    </div>
                </div>

                <!-- 3. Nomor KKP & Tanggal -->
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-4">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2"><i class="fa-solid fa-hashtag mr-2"></i> Nomor KKP</h3>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <p class="block text-xs font-semibold text-gray-700 mb-1">Nomor KKP</p>
                            <p class="{{ $readonlyClass }} font-mono font-bold text-citilinkDarkGreen" x-text="code"></p>
                            <p class="mt-1 text-[10px] text-gray-400">Otomatis berdasarkan tahun engagement.</p>
                        </div>
                        <div>
                            <label for="prepared_date" class="block text-xs font-semibold text-gray-700 mb-1">Tanggal <span class="text-red-500">*</span></label>
                            <input id="prepared_date" type="date" name="prepared_date" value="{{ old('prepared_date', $paper->prepared_date?->toDateString()) }}" required class="{{ $inputClass }}">
                        </div>
                        <div>
                            <label for="area" class="block text-xs font-semibold text-gray-700 mb-1">Area <span class="text-red-500">*</span></label>
                            <input id="area" type="text" name="area" value="{{ old('area', $paper->area) }}" required maxlength="255" placeholder="mis. Account Payable" class="{{ $inputClass }}">
                        </div>
                    </div>
                </div>

                <!-- 4. Bagian KKP: Judul KKP + Disiapkan oleh + Direview oleh + Hasil Analisis (1 bagian = 1 halaman) -->
                <template x-for="(section, index) in sections" :key="section.key">
                    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden" data-kkp-section>
                        <div class="flex items-center justify-between gap-3 px-6 py-3 bg-emerald-50/70 border-b border-emerald-100">
                            <p class="text-xs font-black uppercase tracking-wider text-citilinkDarkGreen">
                                <i class="fa-regular fa-file-lines mr-1.5"></i> KKP <span x-text="index + 1"></span>
                                <span class="ml-1 font-semibold normal-case tracking-normal text-gray-500" x-show="index > 0">· halaman <span x-text="index + 1"></span></span>
                            </p>
                            <span x-show="section.locked" class="px-2.5 py-1 text-[11px] font-bold text-gray-600 bg-white border border-gray-200 rounded-lg" data-kkp-locked>
                                <i class="fa-solid fa-lock mr-1"></i> <span x-text="section.lock_reason || ('Hanya dapat diubah oleh ' + (section.owner || 'penyusunnya'))"></span>
                            </span>
                            <button type="button" x-show="sections.length > 1 && !section.locked" @click="removeSection(index)"
                                class="px-2.5 py-1 text-[11px] font-bold text-red-600 bg-white border border-red-200 hover:bg-red-50 rounded-lg">
                                <i class="fa-solid fa-trash-can mr-1"></i> Hapus KKP <span x-text="index + 1"></span>
                            </button>
                        </div>
                        <div class="p-6 space-y-5">
                            <input type="hidden" :name="'sections[' + index + '][id]'" :value="section.id">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div class="md:col-span-2">
                                    <label :for="'title-' + index" class="block text-xs font-semibold text-gray-700 mb-1">Judul KKP <span class="text-red-500">*</span></label>
                                    <input :id="'title-' + index" type="text" :name="'sections[' + index + '][title]'" x-model="section.title" required maxlength="255" :disabled="section.locked"
                                        placeholder="mis. Pengujian Pembayaran Vendor" class="{{ $inputClass }} disabled:bg-gray-100">
                                </div>
                                <div>
                                    <label :for="'prepared_by-' + index" class="block text-xs font-semibold text-gray-700 mb-1">Disiapkan oleh <span class="text-red-500">*</span></label>
                                    <select :id="'prepared_by-' + index" :name="'sections[' + index + '][prepared_by]'" x-model="section.prepared_by" required :disabled="section.locked || !admin" class="{{ $inputClass }} disabled:bg-gray-100">
                                        <option value="" x-text="current ? '-- Pilih dari tim SPT --' : '-- Pilih engagement dahulu --'"></option>
                                        <template x-for="member in team" :key="member.id">
                                            <option :value="String(member.id)" :selected="String(member.id) === section.prepared_by"
                                                x-text="member.name + (member.code ? ' (' + member.code + ')' : '') + ' — ' + member.roles.join(' · ')"></option>
                                        </template>
                                    </select>
                                    <p class="mt-1 text-[10px] text-gray-400">{{ $isAdmin ? 'Penyelia, Ketua Tim, atau Anggota Tim yang menulis bagian ini.' : 'Otomatis: pengguna yang mengisi dan menyimpan bagian ini. Hanya ia yang dapat mengubahnya.' }}</p>
                                </div>
                                <div>
                                    <p class="block text-xs font-semibold text-gray-700 mb-1">Direview oleh</p>
                                    <p class="{{ $readonlyClass }}" :class="reviewer ? 'text-gray-800' : 'text-gray-400'" x-text="reviewer || 'Pilih engagement dahulu'"></p>
                                    <p class="mt-1 text-[10px] text-gray-400">Ketua Tim (otomatis).</p>
                                </div>
                            </div>

                            <div class="space-y-4">
                                <h4 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2"><i class="fa-solid fa-magnifying-glass-chart mr-2"></i> Hasil Analisis</h4>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    {{-- Urutan isian form: Kriteria, Kondisi, Sebab | Akibat (berdampingan), Konfirmasi, Rekomendasi --}}
                                    @foreach (['kriteria', 'kondisi', 'sebab', 'akibat', 'proses_konfirmasi', 'rekomendasi'] as $field)
                                        @php
                                            $label = WorkingPaper::ANALYSIS_SECTIONS[$field];
                                            $wide = ! in_array($field, ['sebab', 'akibat'], true);
                                        @endphp
                                        <div @class(['md:col-span-2' => $wide]) data-analysis-field="{{ $field }}">
                                            <label :for="'rte-' + section.key + '-{{ $field }}'" class="block text-xs font-semibold text-gray-700 mb-1">{{ $label }}</label>
                                            <template x-if="!section.locked">
                                                <textarea :id="'rte-' + section.key + '-{{ $field }}'" :name="'sections[' + index + '][{{ $field }}]'" rows="{{ $field === 'kondisi' ? 5 : 3 }}"
                                                    x-init="mountEditor($el, () => section.{{ $field }}, value => section.{{ $field }} = value)"
                                                    class="{{ $textareaClass }}" placeholder="{{ $analysisHints[$field] }}"></textarea>
                                            </template>
                                            <template x-if="section.locked">
                                                <div class="kkp-rich-view theme-light" x-html="section.html.{{ $field }} || '&mdash;'"></div>
                                            </template>
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                        </div>
                    </div>
                </template>

                @unless ($viewOnly)
                @include('working-papers.partials.pending-removal')
                <button type="button" @click="addSection()" class="w-full py-3 border-2 border-dashed border-citilinkGreen/60 hover:border-citilinkGreen hover:bg-emerald-50 text-citilinkDarkGreen text-sm font-bold rounded-xl transition flex items-center justify-center gap-2">
                    <i class="fa-solid fa-plus"></i> <span x-text="'Tambah KKP ' + (sections.length + 1)">Tambah KKP</span>
                </button>
                @endunless
            </div>

            <!-- Sidebar -->
            {{-- Sidebar menempel setinggi layar: info & lampiran dapat digulir sendiri, kartu tombol Simpan/Batal selalu terlihat
                 di bawahnya tanpa menutupi tulisan (layar < xl: urutan biasa di bawah form) --}}
            <aside class="xl:sticky xl:top-0 xl:max-h-[calc(100vh-8rem)] flex flex-col gap-3" data-kkp-sidebar>
                <div class="kkp-side-scroll xl:flex-1 xl:min-h-0 xl:overflow-y-auto space-y-4 xl:-m-2 xl:p-2">
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-4">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <p class="text-xs text-gray-500">Nomor KKP</p>
                            <p class="font-mono font-black text-citilinkDarkGreen" x-text="code"></p>
                        </div>
                        <div>
                            <p class="text-xs text-gray-500">Status</p>
                            <p class="text-sm font-bold text-blue-700">{{ $paper->status ?? 'In Progress' }}</p>
                        </div>
                    </div>
                    <div class="text-xs space-y-1.5">
                        <div class="flex justify-between gap-3">
                            <span class="text-gray-500">Dibuat oleh</span>
                            <span class="font-semibold text-gray-800 text-right">
                                {{ $editing ? ($paper->preparer?->name ?? '-') : auth()->user()->name }}
                                @if ($editing && $paper->creator_role)<span class="block font-normal text-gray-400">{{ $paper->creator_role }}</span>@endif
                                @unless ($editing)<span class="block font-normal text-gray-400" x-show="leader?.role" x-text="leader?.role"></span>@endunless
                            </span>
                        </div>
                        <div class="flex justify-between gap-3">
                            <span class="text-gray-500">Ketua Tim / Reviewer</span>
                            <span class="font-semibold text-gray-800 text-right" x-text="reviewer || '—'"></span>
                        </div>
                        <div class="flex justify-between gap-3">
                            <span class="text-gray-500">Jumlah Judul KKP</span>
                            <span class="font-semibold text-gray-800" x-text="sections.length + ' (halaman)'"></span>
                        </div>
                    </div>

                    <!-- Lampiran: banyak file; klik nama / ikon mata = popup pratinjau (bukan unduh) -->
                    <div data-kkp-attachments>
                        <p class="text-xs font-semibold text-gray-700 mb-1">Lampiran Kertas Kerja
                            <span class="font-normal text-gray-400" x-text="'(' + (files.filter(f => !f.removed).length + pending.length) + ')'"></span>
                        </p>
                        <ul class="space-y-1.5 mb-2" x-show="files.length || pending.length" x-cloak>
                            <template x-for="item in files" :key="'saved-' + item.id">
                                <li class="flex items-center gap-1 px-2 py-1.5 rounded-lg bg-gray-50 border border-gray-100 text-xs">
                                    <button type="button" @click="view(item)" :title="'Klik untuk melihat ' + item.name"
                                        class="min-w-0 flex-1 flex items-center gap-1.5 text-left font-semibold text-citilinkDarkGreen hover:underline" :class="item.removed ? 'line-through opacity-50' : ''">
                                        <i class="fa-regular fa-file shrink-0"></i><span class="truncate" x-text="item.name"></span>
                                    </button>
                                    <button type="button" @click="view(item)" title="Lihat" :aria-label="'Lihat ' + item.name" class="shrink-0 w-6 h-6 rounded text-gray-500 hover:bg-gray-200 hover:text-citilinkDarkGreen"><i class="fa-regular fa-eye"></i></button>
                                    <button type="button" x-show="!viewOnly" @click="item.removed = !item.removed; syncMentions()" :title="item.removed ? 'Batal hapus' : 'Hapus'" :aria-label="(item.removed ? 'Batal hapus ' : 'Hapus ') + item.name"
                                        class="shrink-0 w-6 h-6 rounded hover:bg-gray-200" :class="item.removed ? 'text-gray-500' : 'text-red-600'"><i class="fa-solid" :class="item.removed ? 'fa-rotate-left' : 'fa-trash-can'"></i></button>
                                    <template x-if="item.removed"><input type="hidden" name="remove_attachments[]" :value="item.id"></template>
                                </li>
                            </template>
                            <template x-for="item in pending" :key="item.token">
                                <li class="flex items-center gap-1 px-2 py-1.5 rounded-lg bg-emerald-50 border border-emerald-100 text-xs">
                                    <button type="button" @click="view(item)" :title="'Klik untuk melihat ' + item.name" class="min-w-0 flex-1 flex items-center gap-1.5 text-left font-semibold text-citilinkDarkGreen hover:underline">
                                        <i class="fa-regular fa-file shrink-0"></i><span class="truncate" x-text="item.name"></span>
                                    </button>
                                    <span class="shrink-0 px-1 rounded bg-emerald-200 text-[9px] font-bold uppercase text-emerald-900">Baru</span>
                                    <button type="button" @click="view(item)" title="Lihat" :aria-label="'Lihat ' + item.name" class="shrink-0 w-6 h-6 rounded text-gray-500 hover:bg-emerald-100 hover:text-citilinkDarkGreen"><i class="fa-regular fa-eye"></i></button>
                                    <button type="button" @click="removePending(item.token)" title="Hapus" :aria-label="'Hapus ' + item.name" class="shrink-0 w-6 h-6 rounded text-red-600 hover:bg-emerald-100"><i class="fa-solid fa-trash-can"></i></button>
                                    <input type="hidden" name="attachment_tokens[]" :value="item.token">
                                </li>
                            </template>
                        </ul>
                        <p class="mb-2 text-[10px] text-red-600" x-show="files.some(f => f.removed)" x-cloak>Lampiran yang dicoret dihapus saat KKP disimpan.</p>
                        @unless ($viewOnly)
                        <label class="relative flex flex-col items-center justify-center gap-1 px-3 py-4 border-2 border-dashed rounded-lg cursor-pointer text-center transition"
                            :class="dragging ? 'border-citilinkGreen bg-emerald-50' : 'border-gray-200 hover:border-citilinkGreen'"
                            @dragover.prevent="dragging = true" @dragleave.prevent="dragging = false" @drop.prevent="dragging = false; addFiles($event.dataTransfer.files)">
                            <i class="fa-solid fa-cloud-arrow-up text-gray-400 text-lg"></i>
                            <span class="text-xs font-semibold text-gray-700">Pilih atau tarik file ke sini</span>
                            <span class="text-[10px] text-gray-400">Boleh lebih dari satu · gambar, PDF, Excel, Word, PowerPoint, TXT, ZIP · maks. {{ WorkingPaper::FILE_MAX_KB / 1024 }} MB per file</span>
                            <input x-ref="files" type="file" name="attachments[]" multiple class="sr-only" accept="{{ collect(WorkingPaper::FILE_TYPES)->map(fn ($t) => '.'.$t)->implode(',') }}" @change="addFiles($event.target.files)">
                        </label>
                        <p class="mt-1 text-[11px] text-red-600" x-show="fileError" x-text="fileError" x-cloak></p>
                        <p class="mt-1 text-[10px] text-gray-400">Ketik <b>@</b> pada isian (atau tombol <b>@ Lampiran</b> di editor) untuk me-mention file; nama pada mention mengikuti daftar lampiran ini.</p>
                        @endunless
                    </div>
                </div>

                <div class="bg-emerald-50 border border-emerald-100 rounded-xl p-4 text-[11px] text-emerald-900 space-y-1.5">
                    <p class="font-bold"><i class="fa-solid fa-circle-info mr-1"></i> Alur Kertas Kerja</p>
                    <p><strong>In Progress</strong> → Ketua Tim / Anggota Tim mengisi dan menambah Judul KKP, lalu mengajukan untuk ditinjau; Penyelia melihat. KKP 1, KKP 2, dst. yang sudah disimpan hanya dapat diubah oleh penyusunnya.</p>
                    <p><strong>In Review</strong> → Ketua Tim meninjau, menyetujui atau mengembalikan dengan catatan.</p>
                    <p><strong>Reviewed</strong> → KKP final; unsur temuan dapat dijadikan DTS.</p>
                </div>
                </div>

                {{-- Kartu aksi: Batal (sekunder) + Simpan (utama) berdampingan --}}
                <div class="kkp-actionbar shrink-0 bg-white rounded-xl border border-gray-200 shadow-sm p-3 space-y-2.5" data-kkp-actionbar>
                @if ($viewOnly)
                    {{-- Penyelia: hanya melihat KKP, Simpan & Batal nonaktif --}}
                    <div data-kkp-view-only class="space-y-2.5">
                        <p class="text-[11px] text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2"><i class="fa-solid fa-eye mr-1"></i> Penyelia hanya dapat melihat KKP. Isian KKP disimpan oleh Anggota Tim atau Ketua Tim.</p>
                        <div class="flex items-center gap-2">
                            <span aria-disabled="true" class="h-10 px-4 inline-flex items-center rounded-lg border border-gray-200 text-xs font-semibold text-gray-400 opacity-60 cursor-not-allowed">Batal</span>
                            <button type="button" disabled class="flex-1 h-10 px-4 bg-citilinkDarkGreen text-white text-[13px] font-bold rounded-lg flex items-center justify-center gap-2 opacity-50 cursor-not-allowed">
                                <i class="fa-solid fa-floppy-disk"></i> Simpan Perubahan
                            </button>
                        </div>
                        <a href="{{ route('working-papers.show', $paper) }}" class="block text-center text-xs font-semibold text-citilinkDarkGreen hover:underline"><i class="fa-solid fa-arrow-left mr-1"></i> Kembali ke detail KKP</a>
                    </div>
                @else
                    @include('working-papers.partials.pending-removal')
                    <div class="flex items-center gap-2">
                        <a href="{{ $editing ? route('working-papers.show', $paper) : route('working-papers.index') }}" @click="leave($event)"
                            class="h-10 px-4 inline-flex items-center rounded-lg border border-gray-200 bg-white text-xs font-semibold text-gray-600 hover:text-gray-800 hover:border-gray-300">Batal</a>
                        <button type="submit" class="flex-1 h-10 px-4 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-[13px] font-bold rounded-lg shadow-md flex items-center justify-center gap-2">
                            <i class="fa-solid fa-floppy-disk"></i> {{ $editing ? 'Simpan Perubahan' : 'Simpan Kertas Kerja' }}
                        </button>
                    </div>
                @endif
                </div>
            </aside>
        </form>

        <style>
            /* Hasil analisis bagian yang terkunci (hanya baca) */
            .kkp-rich-view { min-height: 2.5rem; padding: .5rem .75rem; border: 1px solid #e5e7eb; border-radius: .5rem; background: #f3f4f6; color: #374151; font-size: .875rem; line-height: 1.5; overflow-wrap: anywhere; }
            .kkp-rich-view ul, .kkp-rich-view ol { padding-left: 1.5em; }
            .kkp-rich-view ul { list-style: disc; }
            .kkp-rich-view ol { list-style: decimal; }
            .kkp-rich-view h1, .kkp-rich-view h2, .kkp-rich-view h3, .kkp-rich-view h4 { font-weight: 700; }
            .kkp-rich-view table { border-collapse: collapse; max-width: 100%; }
            .kkp-rich-view td, .kkp-rich-view th { border: 1px solid #9ca3af; padding: 2px 6px; vertical-align: top; }
            .kkp-rich-view a:not(.kkp-mention) { color: #1d4ed8; text-decoration: underline; }
            .tox-tinymce { border-radius: .5rem !important; border-color: #d1d5db !important; }
        </style>

        @include('working-papers.partials.file-viewer')

        {{-- Editor rich text (TinyMCE, di-host sendiri di public/vendor/tinymce) --}}
        <script src="{{ asset('vendor/tinymce/tinymce.min.js') }}"></script>
        <script>
            window.workingPaperForm = function (config) {
                let seq = 0;
                const withKey = (section) => ({ ...section, key: ++seq });
                // File baru yang belum diunggah (di luar data reaktif agar tetap objek File asli)
                const rawFiles = new Map();
                const MENTION = '#lampiran-';

                return {
                    editing: config.editing,
                    admin: config.admin,
                    // Penyelia hanya melihat KKP (tanpa hapus / unggah lampiran, tanpa simpan)
                    viewOnly: config.viewOnly,
                    engagements: config.engagements,
                    leaders: config.leaders,
                    nextCodes: config.nextCodes,
                    previewCode: config.previewCode,
                    engagementId: config.engagementId,
                    sections: config.sections.map(withKey),
                    files: config.attachments.map(file => ({ ...file, removed: false })),
                    pending: [],
                    tokenSeq: 0,
                    fileError: '',
                    dragging: false,
                    // Judul KKP tersimpan yang dihapus di form (baru terhapus saat Simpan) & penanda perubahan belum disimpan
                    removed: [],
                    dirty: false,
                    submitting: false,

                    init() {
                        if (!this.sections.length) this.sections.push(withKey(this.blankSection()));
                        if (!this.editing) this.applyEngagement();
                        if (this.viewOnly) return;
                        // Isian biasa yang diubah pengguna; editor rich text ditandai di mountEditor
                        this.$el.addEventListener('input', (event) => { if (event.isTrusted) this.dirty = true; });
                        this.$el.addEventListener('change', (event) => { if (event.isTrusted) this.dirty = true; });
                        // Tutup tab / muat ulang / pindah menu sebelum menyimpan: peringatan browser
                        window.addEventListener('beforeunload', (event) => {
                            if (this.hasUnsaved()) { event.preventDefault(); event.returnValue = ''; }
                        });
                    },

                    hasUnsaved() {
                        return !this.submitting && (this.dirty || this.removed.length > 0);
                    },

                    // Tombol Batal: konfirmasi bila ada perubahan (mis. Judul KKP yang dihapus) yang belum disimpan
                    async leave(event) {
                        if (!this.hasUnsaved()) return;
                        event.preventDefault();
                        const href = event.currentTarget.href;
                        const what = this.removed.length ? ' Judul KKP yang Anda hapus (' + this.removed.map(item => item.label).join(', ') + ') tidak akan terhapus.' : '';
                        if (await window.amsConfirm('Perubahan belum disimpan.' + what + ' Tinggalkan halaman tanpa menyimpan?', { title: 'Tinggalkan halaman?', okLabel: 'Ya, Tinggalkan' })) {
                            this.submitting = true;
                            window.location.href = href;
                        }
                    },

                    get current() {
                        return this.engagements[this.engagementId] || null;
                    },

                    // Tim SPT engagement (Penyelia, Ketua Tim, Anggota Tim) = pilihan "Disiapkan oleh"
                    get team() {
                        return this.current ? this.current.team : [];
                    },

                    // Peran pembuat & Ketua Tim (reviewer) untuk engagement terpilih
                    get leader() {
                        return this.leaders[this.engagementId] || null;
                    },

                    get reviewer() {
                        if (this.editing) return @js($reviewerName);
                        return this.leader?.leader ? this.leader.leader + (this.leader.self ? ' (Anda)' : '') : null;
                    },

                    get code() {
                        if (this.editing) return this.previewCode;
                        return this.current ? this.nextCodes[this.current.year] : '—';
                    },

                    // Bagian baru: "Disiapkan oleh" default = user yang login bila termasuk tim
                    blankSection() {
                        const isMember = this.team.some(m => String(m.id) === config.userId);
                        return { ...config.blank, prepared_by: isMember ? config.userId : '' };
                    },

                    addSection() {
                        this.sections.push(withKey(this.blankSection()));
                        this.$nextTick(() => document.getElementById('title-' + (this.sections.length - 1))?.focus());
                    },

                    async removeSection(index) {
                        const section = this.sections[index];
                        const saved = Boolean(section?.id);
                        const message = 'Hapus KKP ' + (index + 1) + ' beserta hasil analisisnya?'
                            + (saved ? ' Penghapusan baru tersimpan setelah Anda menekan Simpan Perubahan.' : '');
                        if (this.sections.length > 1 && !section.locked && await window.amsConfirm(message)) {
                            // Editor pada bagian yang dihapus dilepas dahulu
                            const card = this.$root.querySelectorAll('[data-kkp-section]')[index];
                            window.tinymce.get().filter(editor => card && card.contains(editor.targetElm)).forEach(editor => editor.remove());
                            this.sections.splice(index, 1);
                            if (saved) {
                                const title = (section.title || '').trim() || 'tanpa judul';
                                this.removed.push({ section, index, label: 'KKP ' + (index + 1) + ' \u2014 ' + title });
                            } else {
                                this.dirty = true;
                            }
                        }
                    },

                    // Batalkan hapus: Judul KKP kembali ke posisinya semula (editor dipasang ulang oleh x-for)
                    restoreSection(i) {
                        const [item] = this.removed.splice(i, 1);
                        if (item) this.sections.splice(Math.min(item.index, this.sections.length), 0, item.section);
                    },

                    /* ---------------- Editor rich text ---------------- */
                    // Teks polos (isi lama / isi otomatis) dijadikan paragraf; HTML dipakai apa adanya
                    toHtml(value) {
                        value = value == null ? '' : String(value);
                        if (!value.trim() || /<\/?[a-z][a-z0-9]*\b[^>]*>/i.test(value)) return value;
                        const escape = text => text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                        return value.trim().split(/\n{2,}/).map(part => '<p>' + escape(part).replace(/\n/g, '<br>') + '</p>').join('');
                    },

                    editorConfig() {
                        const dark = document.documentElement.classList.contains('dark');
                        return {
                            base_url: config.editorBase,
                            suffix: '.min',
                            license_key: 'gpl',
                            language: 'id',
                            skin: dark ? 'oxide-dark' : 'oxide',
                            content_css: dark ? 'dark' : 'default',
                            menubar: false,
                            statusbar: false,
                            branding: false,
                            promotion: false,
                            plugins: 'lists advlist table link autolink searchreplace fullscreen autoresize charmap',
                            toolbar: 'undo redo | blocks fontfamily fontsize | bold italic underline strikethrough | forecolor backcolor | '
                                + 'alignleft aligncenter alignright alignjustify | bullist numlist amsnumbering outdent indent amsruler | table link charmap kkpmention | '
                                + 'removeformat searchreplace fullscreen',
                            toolbar_mode: 'sliding',
                            block_formats: 'Paragraf=p; Judul 1=h2; Judul 2=h3; Judul 3=h4',
                            font_size_formats: '8pt 9pt 10pt 11pt 12pt 14pt 16pt 18pt 20pt 24pt',
                            font_family_formats: 'Calibri (template)=Calibri, Carlito, sans-serif; Arial=Arial, Helvetica, sans-serif; Cambria=Cambria, Georgia, serif; '
                                + 'Times New Roman=Times New Roman, Times, serif; Tahoma=Tahoma, Geneva, sans-serif; Verdana=Verdana, Geneva, sans-serif; Courier New=Courier New, Courier, monospace',
                            // Jenis & ukuran huruf yang dipilih penyusun (teks maupun isi tabel) ditandai kelas ams-fs dan selalu disimpan;
                            // ukuran/jenis tanpa tanda (bawaan tempelan Word/Excel/web) mengikuti template KKP (App\Support\RichText::templateFont)
                            formats: {
                                fontsize: { inline: 'span', classes: 'ams-fs', styles: { fontSize: '%value' }, toggle: false, clear_child_styles: true, remove_similar: true },
                                fontname: { inline: 'span', classes: 'ams-fs', styles: { fontFamily: '%value' }, toggle: false, clear_child_styles: true, remove_similar: true },
                            },
                            min_height: 160,
                            max_height: 520,
                            autoresize_bottom_margin: 12,
                            // Gambar & berkas tidak disisipkan ke teks: unggah sebagai lampiran lalu mention dengan @
                            paste_data_images: false,
                            // Klik kanan di daftar bernomor: Lanjutkan / Mulai ulang / Atur nomor awal (resources/js/editor-tools.js)
                            contextmenu: 'link table amsnumbering',
                            // Tempel dari Word: format bawaan (indentasi, margin, font, spasi) dibuang otomatis (resources/js/app.js)
                            paste_postprocess: (editor, args) => window.amsCleanPaste?.(args.node),
                            invalid_elements: 'img,script,style,iframe,object,embed,form,input,button,video,audio,svg',
                            convert_urls: false,
                            entity_encoding: 'raw',
                            link_target_list: false,
                            noneditable_class: 'kkp-mention',
                            table_default_attributes: { border: '1' },
                            table_default_styles: { 'border-collapse': 'collapse', width: '100%' },
                            content_style: 'body { font-family: Calibri, Carlito, "Segoe UI", Arial, sans-serif; font-size: 12pt; line-height: 1.3; margin: 8px 10px; }'
                                + ' p { margin: 0; } table { border-collapse: collapse; } td, th { border: 1px solid #000; padding: 2px 6px; vertical-align: top; }'
                                + ' a.kkp-mention { padding: 0 .3em; border-radius: .3em; background: #d1fae5; color: #065f46; font-weight: 600; text-decoration: none; }'
                                + ' a.kkp-mention.is-missing { background: #e5e7eb; color: #6b7280; text-decoration: line-through; }',
                        };
                    },

                    // Pasang editor pada textarea; get/set menghubungkan isi editor dengan data form
                    mountEditor(el, get, set) {
                        // Satu textarea = satu editor (x-init dapat terpanggil ulang saat editor mengubah / melepas textarea)
                        if (el._kkpEditor) return;
                        el._kkpEditor = true;

                        const form = this;
                        let last = get();
                        let applying = false;
                        el.value = form.toHtml(last);

                        this.$nextTick(() => el.isConnected && window.tinymce.init({
                            ...form.editorConfig(),
                            target: el,
                            placeholder: el.getAttribute('placeholder') || '',
                            setup(editor) {
                                // Penggaris indent paragraf & penomoran lanjut (resources/js/editor-tools.js)
                                window.amsEditorSetup?.(editor);
                                form.registerMentions(editor);
                                editor.on('change input undo redo ExecCommand', () => {
                                    if (applying) return;
                                    last = editor.getContent();
                                    set(last);
                                    // Suntingan pengguna (bukan isi otomatis) = perubahan belum disimpan
                                    if (editor.isDirty()) form.dirty = true;
                                });
                                editor.on('init', () => {
                                    form.markMentions(editor);
                                    // Nilai yang diisi dari luar editor (isi otomatis engagement / risiko) ikut tampil di editor
                                    const effect = Alpine.effect(() => {
                                        const value = get();
                                        if (value === last) return;
                                        last = value;
                                        applying = true;
                                        editor.setContent(form.toHtml(value));
                                        applying = false;
                                        editor.save();
                                    });
                                    editor.on('remove', () => Alpine.release(effect));
                                });
                            },
                        }));
                    },

                    /* ---------------- Mention lampiran (@) ---------------- */
                    // Lampiran yang dapat di-mention: tersimpan (tidak ditandai hapus) + file baru
                    get mentionables() {
                        return [
                            ...this.files.filter(file => !file.removed).map(file => ({ ref: String(file.id), name: file.name })),
                            ...this.pending.map(file => ({ ref: file.token, name: file.name })),
                        ];
                    },

                    registerMentions(editor) {
                        const form = this;
                        const insert = file => editor.insertContent('<a class="kkp-mention" href="' + MENTION + file.ref + '">@' + editor.dom.encode(file.name) + '</a>&nbsp;');

                        editor.ui.registry.addAutocompleter('kkpmention', {
                            trigger: '@',
                            minChars: 0,
                            columns: 1,
                            fetch: pattern => Promise.resolve(form.mentionables
                                .filter(file => file.name.toLowerCase().includes(pattern.toLowerCase()))
                                .slice(0, 12)
                                .map(file => ({ type: 'autocompleteitem', value: file.ref, text: file.name }))),
                            onAction(api, range, value) {
                                const file = form.mentionables.find(item => item.ref === value);
                                editor.selection.setRng(range);
                                if (file) insert(file);
                                api.hide();
                            },
                        });

                        editor.ui.registry.addMenuButton('kkpmention', {
                            text: '@ Lampiran',
                            tooltip: 'Mention lampiran (atau ketik @ pada teks)',
                            fetch: callback => callback(form.mentionables.length
                                ? form.mentionables.map(file => ({ type: 'menuitem', text: file.name, onAction: () => insert(file) }))
                                : [{ type: 'menuitem', text: 'Belum ada lampiran — unggah file dahulu', enabled: false, onAction: () => {} }]),
                        });
                    },

                    // Samakan nama pada mention dengan daftar lampiran; mention ke file yang dihapus dicoret
                    markMentions(editor) {
                        let changed = false;
                        editor.dom.select('a.kkp-mention').forEach(link => {
                            const ref = (link.getAttribute('href') || '').replace(MENTION, '');
                            const file = this.mentionables.find(item => item.ref === ref);
                            link.classList.toggle('is-missing', !file);
                            if (file && link.textContent !== '@' + file.name) {
                                link.textContent = '@' + file.name;
                                changed = true;
                            }
                        });
                        if (changed) editor.fire('change');
                    },

                    syncMentions() {
                        window.tinymce.get().forEach(editor => editor.initialized && this.markMentions(editor));
                    },

                    /* ---------------- Lampiran (banyak file) ---------------- */
                    addFiles(list) {
                        const rejected = [];
                        Array.from(list || []).forEach(file => {
                            const extension = file.name.includes('.') ? file.name.split('.').pop().toLowerCase() : '';
                            if (!config.fileTypes.includes(extension)) return rejected.push(file.name + ' (format tidak didukung)');
                            if (file.size > config.fileMaxKb * 1024) return rejected.push(file.name + ' (lebih dari ' + (config.fileMaxKb / 1024) + ' MB)');
                            if (this.pending.length >= config.filesPerUpload) return rejected.push(file.name + ' (maksimal ' + config.filesPerUpload + ' file sekali simpan)');

                            const token = 'new-' + (++this.tokenSeq);
                            const url = URL.createObjectURL(file);
                            rawFiles.set(token, file);
                            this.pending.push({ token, name: file.name, size: file.size, kind: config.fileKinds[extension] || 'other', url, download: url });
                        });
                        this.fileError = rejected.length ? 'Tidak ditambahkan: ' + rejected.join('; ') + '.' : '';
                        this.syncFileInput();
                        this.syncMentions();
                    },

                    removePending(token) {
                        const index = this.pending.findIndex(file => file.token === token);
                        if (index < 0) return;
                        URL.revokeObjectURL(this.pending[index].url);
                        rawFiles.delete(token);
                        this.pending.splice(index, 1);
                        this.syncFileInput();
                        this.syncMentions();
                    },

                    // Isi input file = seluruh file baru, urutannya sama dengan attachment_tokens[]
                    syncFileInput() {
                        const transfer = new DataTransfer();
                        this.pending.forEach(file => transfer.items.add(rawFiles.get(file.token)));
                        this.$refs.files.files = transfer.files;
                    },

                    view(file) {
                        window.kkpOpenFile({ name: file.name, url: file.url, download: file.download, kind: file.kind, size: file.size });
                    },

                    applyEngagement() {
                        const e = this.current;
                        if (!e) return;
                        // Penyusun yang bukan anggota tim engagement ini dikosongkan / diganti default
                        const members = e.team.map(m => String(m.id));
                        this.sections.forEach(s => {
                            if (!s.locked && !members.includes(s.prepared_by)) s.prepared_by = members.includes(config.userId) ? config.userId : '';
                        });
                    },

                };
            };
        </script>
    @endif
</x-app-layout>
