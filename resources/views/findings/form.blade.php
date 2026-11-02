@use('App\Models\Finding')
<x-app-layout>
    @php
        $editing = $finding->exists;
        $inputClass = 'w-full border-gray-300 rounded-lg shadow-sm text-sm focus:border-citilinkGreen focus:ring-citilinkGreen';
        $sheetInput = 'w-full border-gray-300 rounded-lg shadow-sm text-[13px] leading-snug focus:border-citilinkGreen focus:ring-citilinkGreen resize-y';
        $levelClasses = [
            'CRITICAL' => 'border-red-500 bg-red-50 text-red-700',
            'HIGH' => 'border-orange-400 bg-orange-50 text-orange-700',
            'MEDIUM' => 'border-amber-400 bg-amber-50 text-amber-800',
            'LOW' => 'border-green-500 bg-green-50 text-green-700',
        ];
        $engagementData = $engagements->mapWithKeys(fn ($e) => [$e->id => [
            'code' => $e->engagement_code,
            'title' => $e->title,
            'spt' => $e->spt->nomor_surat ?? null,
            'department_id' => $e->department_id,
            'department' => $e->department->name ?? '-',
            'next' => $e->findings_count + 1,
            'team' => $e->auditTeam(),
        ]]);
        // Sumber isi otomatis: tiap bagian KKP (KKP 1, KKP 2, ...) dengan HASIL ANALISIS-nya
        $paperSources = $workingPapers->flatMap(fn ($p) => ($p->sections->isNotEmpty() ? $p->sections : collect([$p]))->map(fn ($s) => [
            'key' => $p->id.'-'.($s === $p ? 0 : $s->id),
            'paper_id' => (string) $p->id,
            'engagement_id' => (string) $p->audit_engagement_id,
            'label' => $p->wp_code.($p->sections->count() > 1 ? ' · KKP '.$s->position : '').' — '.$s->title,
            'title' => $s->title,
            // Isian KKP berupa rich text; DTS memakai teks polos
            'kondisi' => \App\Support\RichText::plain($s->kondisi),
            'kriteria' => \App\Support\RichText::plain($s->kriteria),
            'sebab' => \App\Support\RichText::plain($s->sebab),
            'akibat' => \App\Support\RichText::plain($s->akibat),
            'rekomendasi' => \App\Support\RichText::plain($s->rekomendasi),
            'prepared_by' => $s->prepared_by,
        ]))->values();
        $paperId = (string) old('working_paper_id', $workingPaper->id ?? '');
        $fields = ['title', 'kondisi', 'kriteria', 'sebab', 'akibat', 'rekomendasi', 'tanggapan_auditee', 'pic', 'classification', 'additional_field', 'audit_funding'];
        $config = [
            'editing' => $editing,
            'engagements' => $engagementData,
            'sources' => $paperSources,
            'engagementId' => (string) old('audit_engagement_id', $finding->audit_engagement_id ?? ''),
            'sourceKey' => (string) ($paperSources->firstWhere('paper_id', $paperId)['key'] ?? ''),
            'sequence' => $editing ? $finding->sequence : null,
            'fields' => collect($fields)->mapWithKeys(fn ($f) => [$f => (string) old($f, $finding->{$f} ?? '')])->all() + [
                'department_id' => (string) old('department_id', $finding->department_id ?? ''),
                'directorate_id' => (string) old('directorate_id', $finding->directorate_id ?? ''),
                'assigned_to' => (string) old('assigned_to', $finding->assigned_to ?? ''),
                'severity' => old('severity', $finding->severity ?? 'MEDIUM'),
                'target_selesai' => old('target_selesai', $finding->target_selesai?->toDateString() ?? ''),
            ],
            'levelClasses' => $levelClasses,
            'userId' => (string) auth()->id(),
            'positions' => $departments->mapWithKeys(fn ($d) => [$d->id => $d->position]),
        ];
        $divisionOptions = $divisions->map(fn ($d) => ['id' => (string) $d->id, 'name' => $d->name.($d->isActive() ? '' : ' — Nonaktif'), 'code' => $d->code])->values();
        $selectedDivisions = array_map('strval', (array) old('division_ids', $finding->relationLoaded('divisions') ? $finding->divisions->pluck('id')->all() : []));
        $attachments = $finding->relationLoaded('attachments') ? $finding->attachments->groupBy('finding_section') : collect();
        $hints = [
            'kondisi' => 'Fakta yang ditemukan dari hasil pengujian (what is).',
            'kriteria' => 'Ketentuan / SOP / regulasi yang seharusnya (what should be).',
            'sebab' => 'Akar penyebab terjadinya kondisi.',
            'akibat' => 'Dampak / risiko yang timbul.',
            'rekomendasi' => 'Rekomendasi perbaikan kepada Group Divisi.',
        ];
        $step = 0;
        $stepBadge = 'w-6 h-6 rounded-full bg-citilinkDarkGreen text-white text-[11px] font-bold flex items-center justify-center shrink-0';
        $stepLabel = 'text-sm font-bold text-gray-900';
    @endphp

    <x-feature-banner
        badge="DAFTAR TEMUAN SEMENTARA (DTS)"
        icon="fa-solid fa-magnifying-glass-chart"
        :title="$editing ? 'Edit Temuan '.$finding->nomor_dts : 'Catat Temuan Baru'"
        description="Isi temuan sesuai format DTS (DA-006DTS): judul temuan, uraian kondisi, kriteria, sebab, akibat, risk level, rekomendasi, direktorat & Group Divisi terkait, klasifikasi temuan, komentar pejabat (tanggapan Group Divisi saat exit meeting), dan target waktu. Lampiran pendukung dapat diunggah pada Kondisi, Kriteria, Sebab, dan Komentar Pejabat."
    >
        <x-slot name="actions">
            <a href="{{ $editing ? route('findings.show', $finding) : route('findings.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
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

    @if ($engagements->isEmpty())
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm py-14 text-center">
            <i class="fa-solid fa-handshake text-3xl text-gray-300 mb-3 block"></i>
            <p class="text-sm font-bold text-gray-700">Belum ada Audit Engagement</p>
            <p class="text-xs text-gray-500 mt-1">DTS disusun per engagement (judul pemeriksaan &amp; surat tugas). Buat engagement terlebih dahulu.</p>
            <a href="{{ route('audit-engagements.create') }}" class="mt-3 inline-block text-xs font-bold text-citilinkDarkGreen hover:underline">+ New Engagement</a>
        </div>
    @else
        <form method="POST" action="{{ $editing ? route('findings.update', $finding) : route('findings.store') }}" enctype="multipart/form-data"
            x-data="findingForm(@js($config))" class="space-y-6">
            @csrf
            @if ($editing) @method('PUT') @endif

            <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
                <!-- Pemeriksaan -->
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-4">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2"><i class="fa-solid fa-handshake mr-2"></i> Pemeriksaan</h3>
                    <div>
                        <label for="audit_engagement_id" class="block text-xs font-semibold text-gray-700 mb-1">Engagement (Judul Pemeriksaan) <span class="text-red-500">*</span></label>
                        <select id="audit_engagement_id" name="audit_engagement_id" x-model="engagementId" @change="applyEngagement()" required :disabled="editing" class="{{ $inputClass }} disabled:bg-gray-100">
                            <option value="">-- Pilih Engagement --</option>
                            @foreach ($engagements as $engagement)
                                <option value="{{ $engagement->id }}">{{ $engagement->engagement_code }} — {{ $engagement->title }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="working_paper_id" class="block text-xs font-semibold text-gray-700 mb-1">Sumber Kertas Kerja (KKP)</label>
                        <input type="hidden" name="working_paper_id" :value="source ? source.paper_id : ''">
                        <div class="flex flex-wrap gap-2">
                            <select id="working_paper_id" x-model="sourceKey" @change="applyPaper()" :disabled="!engagementId" class="{{ $inputClass }} flex-1 min-w-[12rem] disabled:bg-gray-100">
                                <option value="">-- Tanpa kertas kerja --</option>
                                <template x-for="s in sourceOptions" :key="s.key">
                                    <option :value="s.key" x-text="s.label" :selected="s.key === sourceKey"></option>
                                </template>
                            </select>
                            <button type="button" x-show="source" @click="fillFromPaper()" data-fill-from-kkp
                                class="px-3 py-2 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-citilinkDarkGreen text-xs font-bold rounded-lg inline-flex items-center gap-1.5 whitespace-nowrap">
                                <i class="fa-solid fa-wand-magic-sparkles"></i> Isi Otomatis dari KKP
                            </button>
                        </div>
                        <p class="mt-1 text-[10px] text-gray-400">Memilih KKP mengisi kolom yang masih kosong; "Isi Otomatis dari KKP" mengganti Judul, Kondisi, Kriteria, Sebab, Akibat, dan Rekomendasi dengan HASIL ANALISIS kertas kerja.</p>
                        <p class="mt-1 text-[11px] font-semibold text-citilinkDarkGreen" x-show="filledFrom" x-cloak><i class="fa-solid fa-circle-check mr-1"></i> Terisi dari <span x-text="filledFrom"></span> — periksa lalu simpan.</p>
                    </div>
                    <div>
                        <label for="audit_funding" class="block text-xs font-semibold text-gray-700 mb-1">Audit Finding</label>
                        <select id="audit_funding" name="audit_funding" x-model="fields.audit_funding" class="{{ $inputClass }}">
                            <option value="">-- Pilih Audit Finding --</option>
                            @foreach ($fundingOptions as $option)
                                <option value="{{ $option }}">{{ $option }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-[10px] text-gray-400">Sumber pendanaan pelaksanaan audit.</p>
                    </div>
                    <template x-if="current">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs bg-gray-50 border border-gray-100 rounded-lg px-4 py-3">
                            <div><p class="text-gray-400">Judul Pemeriksaan</p><p class="font-semibold text-gray-800" x-text="current.title"></p></div>
                            <div><p class="text-gray-400">Ref. Surat Tugas</p><p class="font-semibold text-gray-800 font-mono text-[11px]" x-text="current.spt || '-'"></p></div>
                        </div>
                    </template>
                </div>

                <!-- Auditee & Penyusun -->
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-4">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2"><i class="fa-solid fa-building-user mr-2"></i> Group Divisi &amp; Penyusun</h3>
                    <div>
                        <label for="department_id" class="block text-xs font-semibold text-gray-700 mb-1">Group Divisi <span class="text-red-500">*</span></label>
                        <select id="department_id" name="department_id" x-model="fields.department_id" @change="applyDepartment()" required class="{{ $inputClass }}">
                            <option value="">-- Pilih Group Divisi --</option>
                            @foreach ($departments as $department)
                                <option value="{{ $department->id }}">{{ $department->option_label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="pic" class="block text-xs font-semibold text-gray-700 mb-1">PIC Group Divisi <span class="text-red-500">*</span></label>
                        <input id="pic" type="text" name="pic" x-model="fields.pic" required maxlength="255" placeholder="mis. VP Flight Operations" class="{{ $inputClass }}">
                    </div>
                    <div>
                        <label for="assigned_to" class="block text-xs font-semibold text-gray-700 mb-1">Disusun oleh (Anggota Tim)</label>
                        <select id="assigned_to" name="assigned_to" x-model="fields.assigned_to" class="{{ $inputClass }}">
                            <option value="" x-text="current ? '-- Pilih dari tim SPT --' : '-- Pilih engagement dahulu --'"></option>
                            <template x-for="member in team" :key="member.id">
                                <option :value="String(member.id)" x-text="member.name + (member.code ? ' (' + member.code + ')' : '') + ' — ' + member.roles.join(' · ')" :selected="String(member.id) === fields.assigned_to"></option>
                            </template>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Uraian Temuan (urutan form DTS) -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6">
                <div class="flex flex-wrap items-start justify-between gap-3 border-b pb-3 mb-5">
                    <div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen"><i class="fa-solid fa-table-columns mr-2"></i> Daftar Temuan Sementara</h3>
                        <p class="text-[11px] text-gray-500 mt-1">
                            <span class="italic" x-text="current ? current.title : '(JUDUL PEMERIKSAAN)'"></span> ·
                            <b>Ref. :</b> <span class="font-mono" x-text="current && current.spt ? current.spt : '(SURAT TUGAS)'"></span>
                        </p>
                    </div>
                    <span class="px-2.5 py-1 rounded-lg bg-gray-100 text-xs font-bold text-gray-700">NO <span x-text="sequence"></span></span>
                </div>

                <div class="space-y-6">
                    <div>
                        <label for="title" class="block text-xs font-semibold text-gray-700 mb-1">Judul Temuan <span class="text-red-500">*</span></label>
                        <input id="title" type="text" name="title" x-model="fields.title" required maxlength="255" placeholder="Judul temuan" class="{{ $inputClass }} font-bold italic">
                    </div>

                    {{-- Kondisi, Kriteria, Sebab (+ lampiran), Akibat --}}
                    @foreach (['kondisi' => 'Kondisi', 'kriteria' => 'Kriteria', 'sebab' => 'Sebab', 'akibat' => 'Akibat'] as $field => $label)
                        <div class="flex gap-3">
                            <span class="{{ $stepBadge }}">{{ ++$step }}</span>
                            <div class="flex-1 min-w-0">
                                <label for="{{ $field }}" class="{{ $stepLabel }}">Uraian {{ strtoupper($label) }} <span class="text-red-500">*</span></label>
                                <textarea id="{{ $field }}" name="{{ $field }}" rows="3" x-model="fields.{{ $field }}" required maxlength="10000"
                                    placeholder="{{ $hints[$field] }}" class="{{ $sheetInput }} mt-1"></textarea>
                                @if (isset(Finding::ATTACHMENT_SECTIONS[$field]))
                                    @include('findings.partials.attachment-field', ['section' => $field, 'existing' => $attachments->get($field)])
                                @endif
                            </div>
                        </div>
                    @endforeach

                    {{-- Risk Level --}}
                    <div class="flex gap-3">
                        <span class="{{ $stepBadge }}">{{ ++$step }}</span>
                        <div class="flex-1 min-w-0">
                            <label for="severity" class="{{ $stepLabel }}">Risk Level <span class="text-red-500">*</span></label>
                            <div class="mt-1 flex items-center gap-3">
                                <select id="severity" name="severity" x-model="fields.severity" required class="{{ $inputClass }} sm:max-w-xs">
                                    @foreach (Finding::SEVERITIES as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                                <span class="px-2.5 py-1 rounded-lg border text-xs font-bold whitespace-nowrap" :class="levelClasses[fields.severity]"
                                    x-text="@js(Finding::SEVERITIES)[fields.severity]"></span>
                            </div>
                        </div>
                    </div>

                    {{-- Rekomendasi --}}
                    <div class="flex gap-3">
                        <span class="{{ $stepBadge }}">{{ ++$step }}</span>
                        <div class="flex-1 min-w-0">
                            <label for="rekomendasi" class="{{ $stepLabel }}">REKOMENDASI <span class="text-red-500">*</span></label>
                            <textarea id="rekomendasi" name="rekomendasi" rows="3" x-model="fields.rekomendasi" required maxlength="10000"
                                placeholder="{{ $hints['rekomendasi'] }}" class="{{ $sheetInput }} mt-1"></textarea>
                        </div>
                    </div>

                    {{-- Direktorat & Divisi --}}
                    <div class="flex gap-3">
                        <span class="{{ $stepBadge }}">{{ ++$step }}</span>
                        <div class="flex-1 min-w-0">
                            <label for="directorate_id" class="{{ $stepLabel }}">Direktorat</label>
                            <select id="directorate_id" name="directorate_id" x-model="fields.directorate_id" class="{{ $inputClass }} mt-1">
                                <option value="">-- Pilih Direktorat --</option>
                                @foreach ($directorates as $directorate)
                                    <option value="{{ $directorate->id }}">{{ $directorate->label }}</option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-[10px] text-gray-400">Direktorat yang berkaitan dengan temuan (pilih satu).</p>
                        </div>
                    </div>

                    <div class="flex gap-3">
                        <span class="{{ $stepBadge }}">{{ ++$step }}</span>
                        <div class="flex-1 min-w-0">
                            <label for="division_ids" class="{{ $stepLabel }}">Group Divisi Terkait</label>
                            <div class="mt-1">
                                @include('findings.partials.multi-select', [
                                    'name' => 'division_ids',
                                    'id' => 'division_ids',
                                    'options' => $divisionOptions,
                                    'selected' => $selectedDivisions,
                                    'placeholder' => '-- Pilih Group Divisi Terkait (boleh lebih dari satu) --',
                                ])
                            </div>
                            <p class="mt-1 text-[10px] text-gray-400">Centang seluruh Group Divisi yang berkaitan dengan temuan.</p>
                        </div>
                    </div>

                    {{-- Klasifikasi Temuan --}}
                    <div class="flex gap-3">
                        <span class="{{ $stepBadge }}">{{ ++$step }}</span>
                        <div class="flex-1 min-w-0">
                            <label for="classification" class="{{ $stepLabel }}">Klasifikasi Temuan <span class="text-red-500">*</span></label>
                            <select id="classification" name="classification" x-model="fields.classification" required class="{{ $inputClass }} mt-1">
                                <option value="">-- Pilih Klasifikasi Temuan --</option>
                                @foreach ($classificationOptions as $option)
                                    <option value="{{ $option }}">{{ $option }}</option>
                                @endforeach
                            </select>
                            @if ($editing && $finding->process)
                                <p class="mt-1 text-[10px] text-gray-400">Proses (data lama): {{ $finding->process }}</p>
                            @endif
                        </div>
                    </div>

                    {{-- Field tambahan --}}
                    <div class="flex gap-3">
                        <span class="{{ $stepBadge }}">{{ ++$step }}</span>
                        <div class="flex-1 min-w-0">
                            <label for="additional_field" class="{{ $stepLabel }}">{{ config('findings.additional_field.label') }}</label>
                            <textarea id="additional_field" name="additional_field" rows="2" x-model="fields.additional_field" maxlength="10000"
                                placeholder="{{ config('findings.additional_field.placeholder') }}" class="{{ $sheetInput }} mt-1"></textarea>
                        </div>
                    </div>

                    {{-- Komentar Pejabat --}}
                    <div class="flex gap-3">
                        <span class="{{ $stepBadge }}">{{ ++$step }}</span>
                        <div class="flex-1 min-w-0">
                            <label for="tanggapan_auditee" class="{{ $stepLabel }}">KOMENTAR PEJABAT</label>
                            <p class="text-[11px] text-gray-500">Uraian TANGGAPAN AUDITEE saat EXIT MEETING</p>
                            <textarea id="tanggapan_auditee" name="tanggapan_auditee" rows="4" x-model="fields.tanggapan_auditee" maxlength="10000"
                                placeholder="Diisi setelah exit meeting — tanggapan / komentar pejabat Group Divisi atas temuan dan rekomendasi."
                                class="{{ $sheetInput }} mt-1"></textarea>
                            @include('findings.partials.attachment-field', ['section' => 'tanggapan_auditee', 'existing' => $attachments->get('tanggapan_auditee')])
                        </div>
                    </div>

                    {{-- Target Waktu --}}
                    <div class="flex gap-3">
                        <span class="{{ $stepBadge }}">{{ ++$step }}</span>
                        <div class="flex-1 min-w-0">
                            <label for="target_selesai" class="{{ $stepLabel }}">TARGET WAKTU</label>
                            <p class="text-[11px] text-gray-500">(Kesepakatan Target Waktu Penyelesaian Rekomendasi saat Exit Meeting)</p>
                            <input id="target_selesai" type="date" name="target_selesai" x-model="fields.target_selesai" class="{{ $inputClass }} mt-1 sm:max-w-xs">
                            <p class="mt-1 text-[10px] text-gray-400">Wajib diisi sebelum DTS diajukan untuk persetujuan.</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-[11px] text-gray-500"><i class="fa-solid fa-circle-info mr-1"></i>
                    {{ $editing ? 'Perubahan dicatat pada riwayat DTS.' : 'Temuan disimpan sebagai Draft DTS, lalu direview Ketua Tim → DTS → Persetujuan DTS → Persetujuan.' }}
                    Lampiran tersimpan juga tampil di Audit Documents.
                </p>
                <div class="flex items-center gap-3">
                    <a href="{{ $editing ? route('findings.show', $finding) : route('findings.index') }}" class="px-5 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-semibold rounded-lg">Batal</a>
                    <button type="submit" class="px-5 py-2.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-sm font-bold rounded-lg shadow-md flex items-center gap-2">
                        <i class="fa-solid fa-floppy-disk"></i> {{ $editing ? 'Simpan Perubahan' : 'Simpan sebagai Draft DTS' }}
                    </button>
                </div>
            </div>
        </form>

        <script>
            window.findingForm = function (config) {
                return {
                    editing: config.editing,
                    engagements: config.engagements,
                    sources: config.sources,
                    engagementId: config.engagementId,
                    sourceKey: config.sourceKey,
                    filledFrom: '',
                    fields: config.fields,
                    levelClasses: config.levelClasses,
                    fixedSequence: config.sequence,
                    auto: {},

                    init() {
                        if (!this.editing) {
                            this.applyEngagement(true);
                            if (this.sourceKey) this.applyPaper();
                        }
                    },

                    get current() {
                        return this.engagements[this.engagementId] || null;
                    },

                    // Penyusun = tim SPT engagement (Penyelia, Ketua Tim, Anggota Tim)
                    get team() {
                        return this.current ? this.current.team : [];
                    },

                    get sequence() {
                        return this.fixedSequence || (this.current ? this.current.next : 1);
                    },

                    // Bagian KKP (KKP 1, KKP 2, ...) milik engagement terpilih
                    get sourceOptions() {
                        return this.sources.filter(s => s.engagement_id === this.engagementId);
                    },

                    get source() {
                        return this.sources.find(s => s.key === this.sourceKey) || null;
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

                    applyEngagement(initial = false) {
                        if (!initial && this.source?.engagement_id !== this.engagementId) {
                            this.sourceKey = '';
                        }
                        if (this.current) this.prefill('department_id', this.current.department_id);
                        this.applyDepartment();
                        if (!this.team.some(m => String(m.id) === this.fields.assigned_to)) {
                            this.fields.assigned_to = this.team.some(m => String(m.id) === config.userId) ? config.userId : '';
                        }
                    },

                    // PIC auditee default = pejabat unit kerja (Departments)
                    applyDepartment() {
                        this.prefill('pic', config.positions[this.fields.department_id]);
                    },

                    applyPaper() {
                        const p = this.source;
                        this.filledFrom = '';
                        if (!p) return;
                        this.prefill('title', p.title);
                        ['kondisi', 'kriteria', 'sebab', 'akibat', 'rekomendasi'].forEach(f => this.prefill(f, p[f]));
                        this.prefill('assigned_to', p.prepared_by);
                    },

                    // Ganti judul & unsur temuan dengan isi KKP (kolom KKP yang kosong tidak mengosongkan isi DTS)
                    fillFromPaper() {
                        const p = this.source;
                        if (!p) return;
                        const fields = ['title', 'kondisi', 'kriteria', 'sebab', 'akibat', 'rekomendasi'].filter(f => p[f]);
                        const replaced = fields.filter(f => this.fields[f] && this.fields[f] !== p[f]);
                        if (replaced.length && !confirm('Isi DTS yang sudah ada (Judul / Kondisi / Kriteria / Sebab / Akibat / Rekomendasi) akan diganti dengan isi ' + p.label + '. Lanjutkan?')) return;
                        fields.forEach(f => {
                            this.fields[f] = String(p[f]);
                            this.auto[f] = String(p[f]);
                        });
                        this.filledFrom = p.label;
                    },
                };
            };
        </script>
    @endif
</x-app-layout>
