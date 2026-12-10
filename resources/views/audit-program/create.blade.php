@use('App\Models\AuditProcedure')
@use('App\Models\AuditDocument')
@use('App\Support\RichText')
{{-- Form tambah & ubah prosedur Audit Program. Saat ubah, controller mengirim $procedure (Administrator);
     engagement tidak dapat dipindah karena ID Prosedur & KKP mengikuti engagement. --}}
<x-app-layout form3d>
    @php
        $procedure ??= null;
        $editing = $procedure !== null;
        $inputClass = 'w-full border-gray-300 rounded-lg shadow-sm text-sm focus:border-citilinkGreen focus:ring-citilinkGreen';
        $engagementData = $engagements->mapWithKeys(fn ($e) => [$e->id => [
            'code' => $e->engagement_code,
            'title' => $e->title,
            'year' => $e->start_date->year,
            'auditee' => $e->department->name ?? '-',
            'lead' => $e->lead->name ?? '-',
            'lead_id' => $e->lead_auditor_id,
            'stage' => $e->current_stage,
        ] + $sync[$e->id]]);
        $config = [
            'engagements' => $engagementData,
            'nextNumbers' => $nextNumbers,
            'engagementId' => (string) ($editing ? $procedure->audit_engagement_id : old('audit_engagement_id', $selectedEngagement?->id ?? '')),
            'sampleType' => old('sample_type', $procedure?->sample_type ?? 'Sample'),
            'methods' => array_values((array) old('methods', $procedure?->method_list ?? [])),
            'methodHints' => AuditProcedure::METHODS,
            'codes' => $editing ? ['APR' => $procedure->procedure_code, 'KKP' => $procedure->working_paper_code] : null,
            'executionStart' => old('execution_start', $procedure?->execution_start?->toDateString()),
            'executionEnd' => old('execution_end', $procedure?->execution_end?->toDateString()),
            // Pratinjau kertas DA-004AP (AuditProgramController::preview)
            'previewUrl' => route('audit-programs.preview'),
            'procedureId' => $procedure?->id,
        ];
        // Isi awal editor rich text: HTML bersih; teks polos lama dijadikan paragraf
        $editorValue = fn (?string $value) => RichText::forEditor(RichText::templateFont($value));
    @endphp

    <x-feature-banner
        badge="FIELDWORK & REVIEW"
        icon="fa-solid fa-list-check"
        :title="$editing ? 'Edit Prosedur Audit — '.$procedure->procedure_code : 'Tambah Prosedur Audit'"
        description="Susun prosedur pengujian untuk engagement: tujuan, ruang lingkup, langkah kerja, dan dokumen pendukung AP. Kertas DA-004AP di sebelah kanan ikut berubah saat Anda mengetik. Auditor pelaksana mengikuti tim pada SPT."
    >
        <x-slot name="actions">
            <a href="{{ $editing ? route('audit-programs.show', $procedure) : route('audit-programs.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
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
        </div>
    @endif

    @if ($engagements->isEmpty())
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm py-14 text-center">
            <i class="fa-solid fa-handshake text-3xl text-gray-300 mb-3 block"></i>
            <p class="text-sm font-bold text-gray-700">Belum ada Audit Engagement</p>
            <p class="text-xs text-gray-500 mt-1">Prosedur audit disusun per engagement. Buat engagement terlebih dahulu.</p>
            <a href="{{ route('audit-engagements.create') }}" class="mt-3 inline-block text-xs font-bold text-citilinkDarkGreen hover:underline">+ New Engagement</a>
        </div>
    @else
        <form method="POST" action="{{ $editing ? route('audit-programs.update', $procedure) : route('audit-programs.store') }}" enctype="multipart/form-data" x-data="procedureForm(@js($config))"
            @submit="window.tinymce?.triggerSave()" @input="schedulePreview()" @change="schedulePreview()" @ap-preview-refresh.window="schedulePreview()"
            @focusin="focusPreview($event.target)" @ap-editor-focus="focusPreview($event.target)"
            class="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] gap-6 items-start">
            @csrf
            @if ($editing)
                @method('PUT')
                <input type="hidden" name="audit_engagement_id" value="{{ $procedure->audit_engagement_id }}">
            @endif

            <div class="space-y-6">
                <!-- Engagement -->
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-4">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2"><i class="fa-solid fa-handshake mr-2"></i> Engagement</h3>
                    <div>
                        <label for="audit_engagement_id" class="block text-xs font-semibold text-gray-700 mb-1">Engagement <span class="text-red-500">*</span></label>
                        <select id="audit_engagement_id" @unless ($editing) name="audit_engagement_id" @endunless x-model="engagementId" @change="applyEngagement()" required @disabled($editing) class="{{ $inputClass }} disabled:bg-gray-50 disabled:text-gray-500">
                            <option value="">-- Pilih Engagement --</option>
                            @foreach ($engagements as $engagement)
                                <option value="{{ $engagement->id }}">{{ $engagement->engagement_code }} — {{ $engagement->title }}</option>
                            @endforeach
                        </select>
                    </div>
                    <template x-if="current">
                        <div class="space-y-4" data-sync-panel>
                            <p class="text-xs text-gray-600 bg-gray-50 border border-gray-100 rounded-lg px-3 py-2">
                                Group Divisi <strong x-text="current.auditee"></strong> · Lead <strong x-text="current.lead"></strong> · Tahap <strong x-text="current.stage"></strong>
                            </p>

                            <!-- Disinkronkan dari SPT engagement -->
                            <div class="rounded-lg border border-emerald-100 bg-emerald-50/60 p-4">
                                <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                                    <p class="text-[11px] font-bold uppercase tracking-wider text-citilinkDarkGreen"><i class="fa-solid fa-file-signature mr-1.5"></i> Informasi Surat Perintah Tugas</p>
                                    <a x-show="current.spt" :href="current.spt?.url" target="_blank" class="text-[11px] font-bold text-citilinkDarkGreen hover:underline">Buka SPT <i class="fa-solid fa-arrow-up-right-from-square text-[9px]"></i></a>
                                </div>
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
                                            <dt class="text-gray-500">Perihal</dt>
                                            <dd class="font-semibold text-gray-900" x-text="current.spt.subject || '-'"></dd>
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

                            <!-- Prosedur AP yang sudah ada pada engagement ini -->
                            <div class="rounded-lg border border-gray-200 bg-gray-50 p-4" x-show="otherPrograms.length">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-citilinkDarkGreen mb-2"><i class="fa-solid fa-list-check mr-1.5"></i> Prosedur Audit Program yang sudah ada (<span x-text="otherPrograms.length"></span>)</p>
                                <ul class="space-y-1 text-xs">
                                    <template x-for="program in otherPrograms" :key="program.code">
                                        <li><span class="font-mono font-bold text-citilinkDarkGreen" x-text="program.code"></span> <span class="text-gray-700" x-text="'— ' + program.area"></span></li>
                                    </template>
                                </ul>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Prosedur Pengujian -->
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-5">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2"><i class="fa-solid fa-clipboard-check mr-2"></i> Prosedur Pengujian</h3>

                    <!-- 1. Judul Audit -->
                    <div data-preview-target="sasaran">
                        <label for="area" class="block text-xs font-semibold text-gray-700 mb-1">Judul Audit <span class="text-red-500">*</span></label>
                        <input id="area" type="text" name="area" value="{{ old('area', $procedure?->area) }}" required maxlength="255" placeholder="mis. Account Payable & Disbursement" class="{{ $inputClass }}">
                    </div>

                    <!-- Tiap isian langsung diikuti Pelaksana (checklist), Waktu (teks bebas), dan Keterangan untuk dokumen DA-004AP -->
                    @php

                        $executors = AuditProcedure::EXECUTORS;
                        $oldRows = old('program_rows');
                        $rowsConfig = [
                            'executors' => $executors,
                            'max' => AuditProcedure::MAX_STEP_ITEMS,
                            'steps' => collect(AuditProcedure::STEP_ROWS)->keys()->mapWithKeys(fn ($row) => [$row => collect($oldRows[$row]['items'] ?? ($procedure?->stepItems($row) ?? []))
                                ->map(fn ($item) => ['text' => $editorValue($item['text'] ?? null)] + (array) $item)->values()->all()])->all(),
                        ];
                        $completion = $procedure?->completionItems() ?? collect(AuditProcedure::COMPLETION_STEPS)->map(fn ($t) => ['text' => $t, 'pelaksana' => [], 'waktu' => null, 'keterangan' => null])->all();
                        $waktuHint = 'Contoh: Feb week 3 atau Feb week 3 - Mar week 4';
                        $metaLabel = 'block text-[10px] font-bold uppercase tracking-wider text-gray-500 mb-1';
                        $metaInput = 'w-full border-gray-300 rounded-md text-xs focus:border-citilinkGreen focus:ring-citilinkGreen';
                    @endphp

                    <div data-preview-target="periode">
                        <label for="audit_period" class="block text-xs font-semibold text-gray-700 mb-1">Periode Pemeriksaan</label>
                        <input id="audit_period" type="text" name="audit_period" maxlength="255" value="{{ old('audit_period', $procedure?->audit_period) }}"
                            placeholder="mis. Oktober 2024 s.d. Januari 2025" class="{{ $inputClass }}">
                    </div>

                    {{-- Tanggal Pelaksanaan: bawaan PKPT 90 / Desk Audit 30 hari kerja dari tanggal mulai SPT (Kalender Kerja) --}}
                    <div data-preview-target="pelaksanaan">
                        <p class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Pelaksanaan</p>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <input type="date" name="execution_start" x-model="executionStart" aria-label="Tanggal pelaksanaan mulai" class="{{ $inputClass }}">
                            <input type="date" name="execution_end" x-model="executionEnd" :min="executionStart" aria-label="Tanggal pelaksanaan selesai" class="{{ $inputClass }}">
                        </div>
                        <p class="mt-1 text-[10px] text-gray-400" x-show="current && current.execution">
                            Bawaan <span x-text="current?.execution?.work_days"></span> hari kerja dari tanggal mulai SPT (PKPT 90, Desk Audit 30), sesuai libur pada Kalender Kerja.
                        </p>
                        <p class="mt-1 text-[10px] text-amber-700" x-show="current?.execution?.warning" x-text="current?.execution?.warning"></p>
                    </div>

                    <p class="text-[10px] text-gray-400 -mt-2">Pada tiap butir langkah kerja (III–V), centang pelaksana yang ikut andil serta isi waktu dan keterangannya; Tujuan & Ruang Lingkup cukup diberi keterangan. Bila tidak ada yang dicentang, dokumen menampilkan Penyelia, Ketua Tim, Anggota Tim.
                        Isian uraian memakai editor teks dengan penggaris (indentasi), daftar bernomor, dan tabel — tempel tabel dari Word / Excel langsung ke editor.</p>

                    <hr class="border-t-2 border-gray-200" data-ap-divider>
                    <!-- 2. Tujuan Pemeriksaan -->
                    <div class="ap-editor" data-preview-target="tujuan">
                        <label for="objective" class="block text-xs font-semibold text-gray-700 mb-1">Tujuan Pemeriksaan <span class="text-red-500">*</span></label>
                        <textarea id="objective" name="objective" rows="4" data-ap-editor class="{{ $inputClass }} leading-relaxed"
                            placeholder="mis. Memastikan pembayaran kepada vendor dilakukan sesuai prosedur dan didukung dokumen yang sah.">{{ $editorValue(old('objective', $procedure?->objective)) }}</textarea>
                    </div>
                    @include('audit-program.partials.row-meta', ['rowKey' => 'tujuan', 'rowLabel' => 'I. Tujuan Pemeriksaan — Keterangan'])

                    <hr class="border-t-2 border-gray-200" data-ap-divider>
                    <!-- 3. Ruang Lingkup -->
                    <div class="ap-editor" data-preview-target="ruang_lingkup">
                        <label for="scope" class="block text-xs font-semibold text-gray-700 mb-1">Ruang Lingkup</label>
                        <textarea id="scope" name="scope" rows="4" data-ap-editor class="{{ $inputClass }} leading-relaxed"
                            placeholder="Batasan / cakupan pemeriksaan, mis. transaksi pembayaran vendor periode Januari–Desember 2025 pada unit Finance.">{{ $editorValue(old('scope', $procedure?->scope)) }}</textarea>
                    </div>

                    @include('audit-program.partials.row-meta', ['rowKey' => 'ruang_lingkup', 'rowLabel' => 'II. Ruang Lingkup Pemeriksaan — Keterangan'])

                    <hr class="border-t-2 border-gray-200" data-ap-divider>
                    <!-- III & IV: butir langkah kerja; Identifikasi Resiko menjadi pengantar bagian IV -->
                    <div class="space-y-5" x-data="apProgramRows(@js($rowsConfig))" data-ap-rows>
                        @include('audit-program.partials.step-items', ['rowKey' => 'pendahuluan', 'rowLabel' => 'III. Langkah Kerja Pendahuluan', 'placeholder' => 'Pemahaman tujuan Group Divisi serta bisnis prosesnya, mis. Pelajari SOP dan struktur organisasi.'])

                        <hr class="border-t-2 border-gray-200" data-ap-divider>
                        <div class="ap-editor" data-preview-target="lanjutan">
                            <label for="risk_identification" class="block text-xs font-semibold text-gray-700 mb-1">Identifikasi Resiko</label>
                            <textarea id="risk_identification" name="risk_identification" rows="4" data-ap-editor class="{{ $inputClass }} leading-relaxed"
                                placeholder="Risiko yang diuji oleh prosedur ini, mis. pembayaran ganda atau pembayaran tanpa dokumen pendukung yang sah.">{{ $editorValue(old('risk_identification', $procedure?->risk_identification)) }}</textarea>
                            <p class="mt-1 text-[10px] text-gray-400">Judul Audit, Tujuan, Ruang Lingkup, dan Identifikasi Resiko otomatis tampil pada KKP engagement ini.</p>
                        </div>

                        @include('audit-program.partials.step-items', ['rowKey' => 'lanjutan', 'rowLabel' => 'IV. Langkah Kerja Lanjutan / Prosedur Pengujian', 'placeholder' => 'mis. Pemeriksaan informasi dan data: melakukan pengujian data untuk mengetahui pelaksanaannya telah memenuhi kebijakan.'])
                    </div>

                    <hr class="border-t-2 border-gray-200" data-ap-divider>
                    {{-- V: tujuh butir tetap --}}
                    <div class="border border-gray-200 rounded-lg p-3" data-ap-completion data-preview-target="penyelesaian">
                        <p class="text-xs font-bold text-citilinkDarkGreen mb-2">V. Penyelesaian Pemeriksaan</p>
                        <div class="space-y-2">
                            @foreach ($completion as $index => $item)
                                @php
                                    $oldItem = $oldRows['penyelesaian']['items'][$index] ?? null;
                                    $checked = (array) ($oldItem['pelaksana'] ?? ($oldRows ? [] : $item['pelaksana']));
                                @endphp
                                <div class="border border-gray-100 bg-gray-50/60 rounded-lg p-3">
                                    <p class="text-xs font-semibold text-gray-800 mb-2">{{ $index + 1 }}. {{ $item['text'] }}</p>
                                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                        <div>
                                            <p class="{{ $metaLabel }}">Pelaksana</p>
                                            <div class="grid grid-cols-[max-content_max-content] gap-x-4 gap-y-1" data-ap-executors>
                                                @foreach ($executors as $executor)
                                                    <label class="inline-flex items-center gap-1.5 text-xs text-gray-700">
                                                        <input type="checkbox" name="program_rows[penyelesaian][items][{{ $index }}][pelaksana][]" value="{{ $executor }}" @checked(in_array($executor, $checked, true))
                                                            class="rounded border-gray-300 text-citilinkDarkGreen focus:ring-citilinkGreen"> {{ $executor }}
                                                    </label>
                                                @endforeach
                                            </div>
                                        </div>
                                        <div>
                                            <label class="{{ $metaLabel }}">Waktu</label>
                                            <input type="text" name="program_rows[penyelesaian][items][{{ $index }}][waktu]" maxlength="255" value="{{ $oldItem['waktu'] ?? $item['waktu'] }}" class="{{ $metaInput }}">
                                            <p class="mt-1 text-[10px] text-gray-400">{{ $waktuHint }}</p>
                                        </div>
                                        <div>
                                            <label class="{{ $metaLabel }}">Keterangan</label>
                                            <input type="text" name="program_rows[penyelesaian][items][{{ $index }}][keterangan]" maxlength="1000" value="{{ $oldItem['keterangan'] ?? $item['keterangan'] }}" class="{{ $metaInput }}">
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <hr class="border-t-2 border-gray-200" data-ap-divider>
                    <!-- 5. Dokumen / File Pendukung sesuai AP -->
                    <div>
                        <p class="text-xs font-semibold text-gray-700 mb-1">Dokumen / File Pendukung sesuai AP</p>
                        <label class="relative flex flex-col items-center justify-center gap-1 px-3 py-5 border-2 border-dashed rounded-lg cursor-pointer text-center transition"
                            :class="fileNames.length ? 'border-citilinkGreen bg-emerald-50/50' : 'border-gray-200 hover:border-citilinkGreen'"
                            @dragover.prevent @drop.prevent="$refs.files.files = $event.dataTransfer.files; readFiles($refs.files.files)">
                            <i class="fa-solid fa-cloud-arrow-up text-gray-400 text-xl"></i>
                            <span class="text-xs font-semibold text-gray-700" x-text="fileNames.length ? fileNames.length + ' file dipilih' : 'Pilih atau seret file pendukung AP (boleh lebih dari satu)'"></span>
                            <span class="text-[10px] text-gray-400">{{ strtoupper(implode(', ', AuditDocument::FILE_TYPES)) }} · maks. 20 MB per file · maks. 10 file</span>
                            <input x-ref="files" type="file" name="files[]" multiple class="sr-only"
                                accept="{{ collect(AuditDocument::FILE_TYPES)->map(fn ($t) => '.'.$t)->implode(',') }}"
                                @change="readFiles($event.target.files)">
                        </label>
                        <ul class="mt-2 space-y-1" x-show="fileNames.length">
                            <template x-for="name in fileNames" :key="name">
                                <li class="text-[11px] text-gray-600"><i class="fa-regular fa-file mr-1 text-gray-400"></i><span x-text="name"></span></li>
                            </template>
                        </ul>
                        <p class="mt-1 text-[10px] text-gray-400">File tersimpan sebagai dokumen AP ini dan otomatis tampil di Audit Documents (kategori Audit Evidence).</p>
                    </div>

                    <!-- 6. Hasil / Penyelesaian Pemeriksaan -->
                    <div>
                        <label for="result" class="block text-xs font-semibold text-gray-700 mb-1">Hasil / Penyelesaian Pemeriksaan</label>
                        <textarea id="result" name="result" rows="9" maxlength="20000" class="{{ $inputClass }} leading-relaxed"
                            placeholder="Catat hasil pemeriksaan secara detail: hasil pengujian atas sampel, pengecualian / temuan yang ditemukan, dan kesimpulan pemeriksaan. Dapat dilengkapi saat prosedur diselesaikan.">{{ old('result', $procedure?->result) }}</textarea>
                    </div>
                </div>
            </div>

            <!-- Kertas DA-004AP: pratinjau langsung dari isian form (seperti pembuat CV: form di kiri, kertas di kanan) -->
            <aside class="xl:sticky xl:top-0 space-y-3" data-ap-preview-panel>
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm px-4 py-3 flex flex-wrap items-center gap-x-5 gap-y-2">
                    <div>
                        <p class="text-[10px] text-gray-500">ID Audit Program</p>
                        <p class="font-mono font-black text-sm text-citilinkDarkGreen" x-text="code('APR')"></p>
                    </div>
                    <div>
                        <p class="text-[10px] text-gray-500">Kertas Kerja</p>
                        <p class="font-mono font-black text-sm text-green-700" x-text="code('KKP')"></p>
                    </div>
                    <div class="ml-auto flex items-center gap-3">
                        <a href="{{ $editing ? route('audit-programs.show', $procedure) : route('audit-programs.index') }}" class="text-xs font-semibold text-gray-500 hover:text-gray-700">Batal</a>
                        <button type="submit" class="px-5 py-2.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-sm font-bold rounded-xl shadow-md flex items-center justify-center gap-2">
                            <i class="fa-solid fa-floppy-disk"></i> {{ $editing ? 'Simpan Perubahan' : 'Simpan Prosedur' }}
                        </button>
                    </div>
                    <p class="basis-full text-[10px] text-gray-400 -mt-1">{{ $editing ? 'ID tidak berubah saat prosedur diubah.' : 'ID dibuat otomatis berdasarkan tahun engagement.' }}</p>
                </div>

                <div class="ap-preview" data-ap-preview>
                    <div class="ap-preview-bar">
                        <span class="font-bold"><i class="fa-regular fa-file-lines mr-1"></i> Pratinjau Dokumen · DA-004AP</span>
                        <span class="ap-preview-state" :class="previewState" x-text="{ loading: 'Memperbarui…', ready: 'Sesuai isian', error: 'Pratinjau gagal dimuat' }[previewState] || ''"></span>
                    </div>
                    <div class="ap-preview-scroll" x-ref="previewScroll">
                        <div class="ap-preview-stage" x-ref="previewStage"><div class="ap-preview-inner" x-ref="previewInner"></div></div>
                    </div>
                    <p class="ap-preview-note">Kertas ikut berubah setiap kali isian diubah · klik isian untuk menandai letaknya di kertas · tersimpan setelah <strong>{{ $editing ? 'Simpan Perubahan' : 'Simpan Prosedur' }}</strong>.</p>
                </div>
            </aside>
        </form>

        @include('audit-program.partials.form-preview-styles')

        {{-- Editor rich text (TinyMCE, di-host sendiri di public/vendor/tinymce) + penggaris, sama dengan form KKP / DTS --}}
        <script src="{{ asset('vendor/tinymce/tinymce.min.js') }}"></script>
        <script>
            // Satu editor isian Audit Program (Tujuan, Ruang Lingkup, Identifikasi Risiko, butir langkah kerja III & IV)
            window.amsApEditor = function (el) {
                if (!window.tinymce || !el || el.dataset.mounted) return;
                el.dataset.mounted = '1';
                const dark = document.documentElement.classList.contains('dark');
                const compact = el.hasAttribute('data-compact');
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
                    plugins: 'lists advlist table link autolink searchreplace fullscreen autoresize charmap',
                    // Kolom form setengah layar: seluruh tombol tampil (baris toolbar membungkus), yang paling sering dipakai di depan
                    toolbar: 'undo redo | bold italic underline strikethrough | bullist numlist amsnumbering outdent indent amsruler | table | '
                        + 'blocks fontfamily fontsize | forecolor backcolor | alignleft aligncenter alignright alignjustify | link charmap | '
                        + 'removeformat searchreplace fullscreen',
                    toolbar_mode: 'wrap',
                    block_formats: 'Paragraf=p; Judul 1=h2; Judul 2=h3; Judul 3=h4',
                    font_size_formats: '8pt 9pt 10pt 11pt 12pt 14pt 16pt 18pt 20pt 24pt',
                    font_family_formats: 'Aptos / Calibri (template)=Aptos, Calibri, Carlito, sans-serif; Arial=Arial, Helvetica, sans-serif; Cambria=Cambria, Georgia, serif; '
                        + 'Times New Roman=Times New Roman, Times, serif; Tahoma=Tahoma, Geneva, sans-serif; Verdana=Verdana, Geneva, sans-serif; Courier New=Courier New, Courier, monospace',
                    // Jenis & ukuran huruf pilihan penyusun ditandai kelas ams-fs dan selalu disimpan (RichText::templateFont)
                    formats: {
                        fontsize: { inline: 'span', classes: 'ams-fs', styles: { fontSize: '%value' }, toggle: false, clear_child_styles: true, remove_similar: true },
                        fontname: { inline: 'span', classes: 'ams-fs', styles: { fontFamily: '%value' }, toggle: false, clear_child_styles: true, remove_similar: true },
                    },
                    indentation: '1cm',
                    indent_use_margin: true,
                    min_height: compact ? 110 : 150,
                    max_height: 560,
                    autoresize_bottom_margin: 8,
                    placeholder: el.getAttribute('placeholder') || '',
                    // Gambar tidak disematkan pada Audit Program (dokumen pendukung diunggah di bagian Dokumen / File Pendukung)
                    paste_data_images: false,
                    paste_postprocess: (editor, args) => window.amsCleanPaste?.(args.node),
                    contextmenu: 'link table amsnumbering',
                    invalid_elements: 'script,style,iframe,object,embed,form,input,button,video,audio,svg,img',
                    convert_urls: false,
                    entity_encoding: 'raw',
                    link_target_list: false,
                    table_default_attributes: { border: '1' },
                    table_default_styles: { 'border-collapse': 'collapse' },
                    // Sama dengan isi dokumen DA-004AP (Aptos / Calibri 11pt)
                    content_style: 'body { font-family: Aptos, Calibri, Carlito, "Segoe UI", Arial, sans-serif; font-size: 11pt; line-height: 1.35; color: ' + (dark ? '#e5e7eb' : '#111') + '; margin: 8px 12px; overflow-wrap: break-word; }'
                        + ' p { margin: 0; } ul, ol { margin: 0; padding-left: 1.5em; } table { border-collapse: collapse; max-width: 100%; }'
                        + ' td, th { border: 1px solid ' + (dark ? '#64748b' : '#000') + '; padding: 2px 6px; vertical-align: top; overflow-wrap: break-word; } a { color: #1d4ed8; }',
                    setup(editor) {
                        // Penggaris, penomoran lanjut, pembersih tempelan (resources/js/editor-tools.js)
                        window.amsEditorSetup?.(editor);
                        // Isi editor → textarea (x-model butir) → pratinjau kertas
                        const sync = () => { editor.save(); el.dispatchEvent(new Event('input', { bubbles: true })); };
                        editor.on('input change undo redo ExecCommand', sync);
                        editor.on('focus', () => {
                            el.closest('.ap-editor')?.classList.add('is-editing');
                            el.dispatchEvent(new CustomEvent('ap-editor-focus', { bubbles: true }));
                        });
                        editor.on('blur', () => el.closest('.ap-editor')?.classList.remove('is-editing'));
                    },
                });
            };

            // Butir langkah kerja (III & IV) pada tabel dokumen Audit Program
            window.apProgramRows = function (config) {
                let seq = 0;
                const withKey = (item) => ({ text: item.text || '', pelaksana: Array.isArray(item.pelaksana) ? item.pelaksana : [], waktu: item.waktu || '', keterangan: item.keterangan || '', key: ++seq });

                return {
                    executors: config.executors,
                    max: config.max,
                    steps: Object.fromEntries(Object.entries(config.steps).map(([row, items]) => [row, items.map(withKey)])),
                    add(row) { this.steps[row].push(withKey({})); },
                    async remove(row, index) {
                        const item = this.steps[row][index];
                        const filled = item.text.replace(/<[^>]*>|&nbsp;/g, '').trim();
                        if (filled && !(await window.amsConfirm('Hapus butir ' + (index + 1) + '?'))) return;
                        const at = this.steps[row].indexOf(item);
                        if (at === -1) return;
                        // Editor butir dilepas lebih dulu, lalu butir dihapus; kertas pratinjau ikut diperbarui
                        window.tinymce?.get('ap-step-' + item.key)?.remove();
                        this.steps[row].splice(at, 1);
                        this.$nextTick(() => window.dispatchEvent(new CustomEvent('ap-preview-refresh')));
                    },
                };
            };

            window.procedureForm = function (config) {
                return {
                    engagements: config.engagements,
                    nextNumbers: config.nextNumbers,
                    engagementId: config.engagementId,
                    sampleType: config.sampleType,
                    methods: config.methods,
                    fileNames: [],
                    executionStart: config.executionStart || '',
                    executionEnd: config.executionEnd || '',

                    previewState: '',
                    previewTimer: null,
                    previewRequest: null,
                    previewSeq: 0,
                    lastTarget: null,

                    init() {
                        this.applyEngagement();
                        // Editor isian tunggal (Tujuan, Ruang Lingkup, Identifikasi Risiko); editor butir dipasang oleh x-init
                        this.$nextTick(() => this.$root.querySelectorAll('textarea[data-ap-editor]').forEach((el) => window.amsApEditor(el)));
                        this.refreshPreview();
                        new ResizeObserver(() => this.fitPreview()).observe(this.$refs.previewScroll);
                    },

                    // ---- Pratinjau kertas DA-004AP (dirender server dengan partial dokumen yang sama, tanpa menyimpan) ----
                    schedulePreview() {
                        clearTimeout(this.previewTimer);
                        this.previewTimer = setTimeout(() => this.refreshPreview(), 450);
                    },

                    async refreshPreview() {
                        const seq = ++this.previewSeq;
                        this.previewRequest?.abort();
                        this.previewRequest = new AbortController();
                        this.previewState = 'loading';
                        window.tinymce?.triggerSave();
                        const data = new FormData(this.$root);
                        data.delete('files[]');
                        data.delete('_method');
                        if (config.procedureId) data.set('procedure', config.procedureId);
                        if (!data.get('audit_engagement_id') && this.engagementId) data.set('audit_engagement_id', this.engagementId);
                        try {
                            const response = await fetch(config.previewUrl, {
                                method: 'POST', body: data, signal: this.previewRequest.signal,
                                headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                            });
                            if (!response.ok) throw new Error(response.status);
                            const html = await response.text();
                            if (seq !== this.previewSeq) return;
                            const scroll = this.$refs.previewScroll;
                            const top = scroll.scrollTop;
                            this.$refs.previewInner.innerHTML = html;
                            const doc = this.$refs.previewInner.querySelector('[data-ap-document]');
                            this.fitPreview();
                            if (doc && window.amsPaginateDoc) window.amsPaginateDoc(doc);
                            this.fitPreview();
                            scroll.scrollTop = top;
                            this.previewState = 'ready';
                            if (this.lastTarget) this.markPreview(this.lastTarget, false);
                        } catch (error) {
                            if (error.name !== 'AbortError' && seq === this.previewSeq) this.previewState = 'error';
                        }
                    },

                    // Kertas A4 lanskap diperkecil mengikuti lebar kolom pratinjau
                    fitPreview() {
                        const inner = this.$refs.previewInner;
                        const width = inner.scrollWidth;
                        if (!width) return;
                        const scale = Math.min(1, (this.$refs.previewScroll.clientWidth - 28) / width);
                        inner.style.transform = 'scale(' + scale + ')';
                        this.$refs.previewStage.style.height = (inner.offsetHeight * scale) + 'px';
                        this.$refs.previewStage.style.width = (width * scale) + 'px';
                    },

                    // Isian yang sedang diisi → bagiannya di kertas ditandai dan digulir ke tampilan
                    focusPreview(el) {
                        const target = el?.closest?.('[data-preview-target]')?.dataset.previewTarget;
                        if (!target) return;
                        this.lastTarget = target;
                        this.markPreview(target, true);
                    },

                    markPreview(target, scrollTo) {
                        const inner = this.$refs.previewInner;
                        inner.querySelectorAll('.ap-preview-mark').forEach((node) => node.classList.remove('ap-preview-mark'));
                        const nodes = [...inner.querySelectorAll('[data-ap-field="' + target + '"], [data-ap-row="' + target + '"]')];
                        nodes.forEach((node) => node.classList.add('ap-preview-mark'));
                        if (!scrollTo || !nodes.length) return;
                        const scroll = this.$refs.previewScroll;
                        const offset = nodes[0].getBoundingClientRect().top - scroll.getBoundingClientRect().top + scroll.scrollTop - 24;
                        scroll.scrollTo({ top: Math.max(0, offset), behavior: 'smooth' });
                    },

                    get current() {
                        return this.engagements[this.engagementId] || null;
                    },

                    // Prosedur lain pada engagement yang sama (tanpa prosedur yang sedang diubah)
                    get otherPrograms() {
                        return (this.current?.programs || []).filter(program => !config.codes || program.code !== config.codes.APR);
                    },

                    code(prefix) {
                        if (config.codes) return config.codes[prefix];
                        const year = this.current ? this.current.year : new Date().getFullYear();
                        const number = this.nextNumbers[year] || 1;
                        return prefix + '-' + year + '-' + String(number).padStart(3, '0');
                    },

                    readFiles(files) {
                        this.fileNames = Array.from(files || []).map(f => f.name);
                    },

                    applyEngagement() {
                        if (this.$refs.previewInner) this.schedulePreview();
                        // Tanggal Pelaksanaan bawaan engagement (prosedur baru); nilai yang sudah tersimpan tidak ditimpa
                        if (!config.codes && this.current && this.current.execution) {
                            this.executionStart = config.executionStart || this.current.execution.start || '';
                            this.executionEnd = config.executionEnd || this.current.execution.end || '';
                        }
                    },
                };
            };
        </script>
    @endif
</x-app-layout>
