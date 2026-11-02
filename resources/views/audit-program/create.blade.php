@use('App\Models\AuditProcedure')
@use('App\Models\AuditDocument')
{{-- Form tambah & ubah prosedur Audit Program. Saat ubah, controller mengirim $procedure (Administrator);
     engagement tidak dapat dipindah karena ID Prosedur & KKP mengikuti engagement. --}}
<x-app-layout>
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
            'team' => $e->auditTeam(),
        ] + $sync[$e->id]]);
        $config = [
            'engagements' => $engagementData,
            'nextNumbers' => $nextNumbers,
            'engagementId' => (string) ($editing ? $procedure->audit_engagement_id : old('audit_engagement_id', $selectedEngagement?->id ?? '')),
            'sampleType' => old('sample_type', $procedure?->sample_type ?? 'Sample'),
            'auditorIds' => array_map('strval', (array) old('auditor_ids', $editing ? $procedure->auditors->pluck('id')->all() : [])),
            'methods' => array_values((array) old('methods', $procedure?->method_list ?? [])),
            'methodHints' => AuditProcedure::METHODS,
            'codes' => $editing ? ['APR' => $procedure->procedure_code, 'KKP' => $procedure->working_paper_code] : null,
            'executionStart' => old('execution_start', $procedure?->execution_start?->toDateString()),
            'executionEnd' => old('execution_end', $procedure?->execution_end?->toDateString()),
        ];
    @endphp

    <x-feature-banner
        badge="FIELDWORK & REVIEW"
        icon="fa-solid fa-list-check"
        :title="$editing ? 'Edit Prosedur Audit — '.$procedure->procedure_code : 'Tambah Prosedur Audit'"
        description="Susun prosedur pengujian untuk engagement: tujuan, ruang lingkup, langkah kerja, dokumen pendukung AP, hasil pemeriksaan, metode, dan sampel. Auditor pelaksana dipilih dari tim SPT engagement."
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
            class="grid grid-cols-1 xl:grid-cols-[1fr_22rem] gap-6 items-start">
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
                    <div>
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
                            'steps' => collect(AuditProcedure::STEP_ROWS)->keys()->mapWithKeys(fn ($row) => [$row => array_values($oldRows[$row]['items'] ?? ($procedure?->stepItems($row) ?? []))])->all(),
                        ];
                        $completion = $procedure?->completionItems() ?? collect(AuditProcedure::COMPLETION_STEPS)->map(fn ($t) => ['text' => $t, 'pelaksana' => [], 'waktu' => null, 'keterangan' => null])->all();
                        $waktuHint = 'Contoh: Feb week 3 atau Feb week 3 - Mar week 4';
                        $metaLabel = 'block text-[10px] font-bold uppercase tracking-wider text-gray-500 mb-1';
                        $metaInput = 'w-full border-gray-300 rounded-md text-xs focus:border-citilinkGreen focus:ring-citilinkGreen';
                    @endphp

                    <div>
                        <label for="audit_period" class="block text-xs font-semibold text-gray-700 mb-1">Periode Pemeriksaan</label>
                        <input id="audit_period" type="text" name="audit_period" maxlength="255" value="{{ old('audit_period', $procedure?->audit_period) }}"
                            placeholder="mis. Oktober 2024 s.d. Januari 2025" class="{{ $inputClass }}">
                    </div>

                    {{-- Tanggal Pelaksanaan: bawaan PKPT 90 / Desk Audit 30 hari kerja dari tanggal mulai SPT (Kalender Kerja) --}}
                    <div>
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

                    <p class="text-[10px] text-gray-400 -mt-2">Di bawah tiap isian, centang pelaksana yang ikut andil serta isi waktu dan keterangannya. Bila tidak ada yang dicentang, dokumen menampilkan Penyelia, Ketua Tim, Anggota Tim.</p>

                    <hr class="border-t-2 border-gray-200" data-ap-divider>
                    <!-- 2. Tujuan Pemeriksaan -->
                    <div>
                        <label for="objective" class="block text-xs font-semibold text-gray-700 mb-1">Tujuan Pemeriksaan <span class="text-red-500">*</span></label>
                        <textarea id="objective" name="objective" rows="3" required maxlength="2000" class="{{ $inputClass }} leading-relaxed"
                            placeholder="mis. Memastikan pembayaran kepada vendor dilakukan sesuai prosedur dan didukung dokumen yang sah.">{{ old('objective', $procedure?->objective) }}</textarea>
                    </div>
                    @include('audit-program.partials.row-meta', ['rowKey' => 'tujuan', 'rowLabel' => 'I. Tujuan Pemeriksaan — Pelaksana, Waktu & Keterangan'])

                    <hr class="border-t-2 border-gray-200" data-ap-divider>
                    <!-- 3. Ruang Lingkup -->
                    <div>
                        <label for="scope" class="block text-xs font-semibold text-gray-700 mb-1">Ruang Lingkup</label>
                        <textarea id="scope" name="scope" rows="3" maxlength="5000" class="{{ $inputClass }} leading-relaxed"
                            placeholder="Batasan / cakupan pemeriksaan, mis. transaksi pembayaran vendor periode Januari–Desember 2025 pada unit Finance.">{{ old('scope', $procedure?->scope) }}</textarea>
                    </div>

                    @include('audit-program.partials.row-meta', ['rowKey' => 'ruang_lingkup', 'rowLabel' => 'II. Ruang Lingkup Pemeriksaan — Pelaksana, Waktu & Keterangan'])

                    <hr class="border-t-2 border-gray-200" data-ap-divider>
                    <!-- III & IV: butir langkah kerja; Identifikasi Resiko menjadi pengantar bagian IV -->
                    <div class="space-y-5" x-data="apProgramRows(@js($rowsConfig))" data-ap-rows>
                        @include('audit-program.partials.step-items', ['rowKey' => 'pendahuluan', 'rowLabel' => 'III. Langkah Kerja Pendahuluan', 'placeholder' => 'Pemahaman tujuan Group Divisi serta bisnis prosesnya, mis. Pelajari SOP dan struktur organisasi.'])

                        <hr class="border-t-2 border-gray-200" data-ap-divider>
                        <div>
                            <label for="risk_identification" class="block text-xs font-semibold text-gray-700 mb-1">Identifikasi Resiko</label>
                            <textarea id="risk_identification" name="risk_identification" rows="3" maxlength="5000" class="{{ $inputClass }} leading-relaxed"
                                placeholder="Risiko yang diuji oleh prosedur ini, mis. pembayaran ganda atau pembayaran tanpa dokumen pendukung yang sah.">{{ old('risk_identification', $procedure?->risk_identification) }}</textarea>
                            <p class="mt-1 text-[10px] text-gray-400">Judul Audit, Tujuan, Ruang Lingkup, dan Identifikasi Resiko otomatis tampil pada KKP engagement ini.</p>
                        </div>

                        @include('audit-program.partials.step-items', ['rowKey' => 'lanjutan', 'rowLabel' => 'IV. Langkah Kerja Lanjutan / Prosedur Pengujian', 'placeholder' => 'mis. Pemeriksaan informasi dan data: melakukan pengujian data untuk mengetahui pelaksanaannya telah memenuhi kebijakan.'])
                    </div>

                    <hr class="border-t-2 border-gray-200" data-ap-divider>
                    {{-- V: tujuh butir tetap --}}
                    <div class="border border-gray-200 rounded-lg p-3" data-ap-completion>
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
                                            <div class="flex flex-wrap gap-x-3 gap-y-1">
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

            <!-- Penugasan -->
            <aside class="xl:sticky xl:top-0 space-y-4">
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-4">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <p class="text-xs text-gray-500">ID Prosedur</p>
                            <p class="font-mono font-black text-citilinkDarkGreen" x-text="code('APR')"></p>
                        </div>
                        <div>
                            <p class="text-xs text-gray-500">Kertas Kerja</p>
                            <p class="font-mono font-black text-green-700" x-text="code('KKP')"></p>
                        </div>
                    </div>
                    <p class="text-[10px] text-gray-400 -mt-2">{{ $editing ? 'ID tidak berubah saat prosedur diubah.' : 'Dibuat otomatis berdasarkan tahun engagement.' }}</p>

                    <div>
                        <div class="flex items-center justify-between gap-2 mb-1">
                            <p class="text-xs font-semibold text-gray-700">Auditor Pelaksana <span class="text-red-500">*</span></p>
                            <button type="button" x-show="team.length" @click="toggleAll()" class="text-[10px] font-bold text-citilinkDarkGreen hover:underline"
                                x-text="allSelected ? 'Hapus semua' : 'Pilih semua'"></button>
                        </div>
                        <template x-if="!current">
                            <p class="px-3 py-2 rounded-lg bg-gray-50 border border-gray-100 text-xs text-gray-400">Pilih engagement terlebih dahulu.</p>
                        </template>
                        <div class="space-y-1.5" x-show="current">
                            <template x-for="member in team" :key="member.id">
                                <label class="flex items-start gap-2.5 px-3 py-2 rounded-lg border cursor-pointer transition"
                                    :class="auditorIds.includes(String(member.id)) ? 'border-citilinkDarkGreen bg-emerald-50' : 'border-gray-200 hover:border-citilinkGreen'">
                                    <input type="checkbox" name="auditor_ids[]" :value="String(member.id)" x-model="auditorIds" class="mt-0.5 rounded text-citilinkDarkGreen focus:ring-citilinkGreen">
                                    <span class="min-w-0">
                                        <span class="block text-sm font-semibold text-gray-800 leading-snug" x-text="member.name + (member.code ? ' (' + member.code + ')' : '')"></span>
                                        <span class="block text-[10px] text-gray-500" x-text="member.roles.join(' · ')"></span>
                                    </span>
                                </label>
                            </template>
                        </div>
                        <p class="mt-1 text-[11px]" :class="auditorIds.length ? 'text-emerald-700' : 'text-gray-400'" x-show="current"
                            x-text="auditorIds.length ? auditorIds.length + ' auditor dipilih' : 'Belum ada auditor dipilih.'"></p>
                        <p class="mt-1 text-[10px] text-gray-400" x-show="current && current.spt">Tim dari SPT <span class="font-mono" x-text="current?.spt?.number"></span>: Penyelia, Ketua Tim, dan Anggota Tim — dapat memilih lebih dari satu.</p>
                        <p class="mt-1 text-[10px] text-amber-700" x-show="current && !current.spt"><i class="fa-solid fa-triangle-exclamation"></i> Engagement belum ditautkan ke SPT — hanya Lead Auditor yang tersedia.</p>
                    </div>
                </div>

                <button type="submit" class="w-full py-3 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-sm font-bold rounded-xl shadow-md flex items-center justify-center gap-2">
                    <i class="fa-solid fa-floppy-disk"></i> {{ $editing ? 'Simpan Perubahan' : 'Simpan Prosedur' }}
                </button>
                <a href="{{ $editing ? route('audit-programs.show', $procedure) : route('audit-programs.index') }}" class="block text-center text-xs font-semibold text-gray-500 hover:text-gray-700">Batal</a>
            </aside>
        </form>

        <script>
            // Butir langkah kerja (III & IV) pada tabel dokumen Audit Program
            window.apProgramRows = function (config) {
                let seq = 0;
                const withKey = (item) => ({ text: item.text || '', pelaksana: Array.isArray(item.pelaksana) ? item.pelaksana : [], waktu: item.waktu || '', keterangan: item.keterangan || '', key: ++seq });

                return {
                    executors: config.executors,
                    max: config.max,
                    steps: Object.fromEntries(Object.entries(config.steps).map(([row, items]) => [row, items.map(withKey)])),
                    add(row) { this.steps[row].push(withKey({})); },
                    remove(row, index) {
                        if (!this.steps[row][index].text.trim() || confirm('Hapus butir ' + (index + 1) + '?')) this.steps[row].splice(index, 1);
                    },
                };
            };

            window.procedureForm = function (config) {
                return {
                    engagements: config.engagements,
                    nextNumbers: config.nextNumbers,
                    engagementId: config.engagementId,
                    sampleType: config.sampleType,
                    auditorIds: config.auditorIds,
                    methods: config.methods,
                    fileNames: [],
                    executionStart: config.executionStart || '',
                    executionEnd: config.executionEnd || '',

                    init() {
                        this.applyEngagement();
                    },

                    get current() {
                        return this.engagements[this.engagementId] || null;
                    },

                    // Pilihan auditor = tim SPT engagement (Penyelia, Ketua Tim, Anggota Tim)
                    get team() {
                        return this.current ? this.current.team : [];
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

                    get allSelected() {
                        return this.team.length > 0 && this.team.every(m => this.auditorIds.includes(String(m.id)));
                    },

                    toggleAll() {
                        this.auditorIds = this.allSelected ? [] : this.team.map(m => String(m.id));
                    },

                    readFiles(files) {
                        this.fileNames = Array.from(files || []).map(f => f.name);
                    },

                    // Auditor terpilih harus anggota tim engagement; default Lead Auditor
                    applyEngagement() {
                        const ids = this.team.map(m => String(m.id));
                        this.auditorIds = this.auditorIds.filter(id => ids.includes(id));
                        if (!this.auditorIds.length && this.current && ids.includes(String(this.current.lead_id))) {
                            this.auditorIds = [String(this.current.lead_id)];
                        }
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
