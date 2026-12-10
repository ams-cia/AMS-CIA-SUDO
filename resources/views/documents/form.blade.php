@use('App\Models\AuditDocument')
<x-app-layout form3d>
    @php
        $editing = $document->exists;
        $inputClass = 'w-full border-gray-300 rounded-lg shadow-sm text-sm focus:border-citilinkGreen focus:ring-citilinkGreen';
        $config = [
            'editing' => $editing,
            'category' => old('category', $document->category),
            'engagementId' => (string) old('audit_engagement_id', $document->audit_engagement_id ?? ''),
            'planId' => (string) old('audit_plan_id', $document->audit_plan_id ?? ''),
            'findingId' => (string) old('finding_id', $document->finding_id ?? ''),
            'recommendationId' => (string) old('recommendation_id', $document->recommendation_id ?? ''),
            'engagementPlans' => $engagements->mapWithKeys(fn ($e) => [$e->id => (string) ($e->audit_plan_id ?? '')]),
            'findings' => $findings->map(fn ($f) => ['id' => (string) $f->id, 'label' => $f->nomor_dts.' — '.$f->title, 'engagement' => (string) ($f->audit_engagement_id ?? '')])->values(),
            'recommendations' => $recommendations->map(fn ($r) => ['id' => (string) $r->id, 'label' => $r->rec_code.' — '.($r->finding->title ?? '-').' (PIC '.$r->pic.')', 'engagement' => (string) ($r->finding->audit_engagement_id ?? '')])->values(),
        ];
        $title = $editing ? 'Edit Dokumen '.$document->doc_code : ($previous ? 'Upload Versi Baru — '.$previous->doc_code : 'Upload Document');
    @endphp

    <x-feature-banner
        badge="REPOSITORI DOKUMEN"
        icon="fa-regular fa-file-lines"
        :title="$title"
        description="Unggah dokumen audit dan tautkan ke engagement / annual audit, temuan, atau rekomendasi agar tersinkron dengan modul terkait."
    >
        <x-slot name="actions">
            <a href="{{ $editing ? route('documents.show', $document) : ($previous ? route('documents.show', $previous) : route('documents.index')) }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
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

    <form method="POST" action="{{ $editing ? route('documents.update', $document) : route('documents.store') }}" enctype="multipart/form-data"
        x-data="documentForm(@js($config))" class="grid grid-cols-1 xl:grid-cols-[1fr_22rem] gap-6 items-start">
        @csrf
        @if ($editing) @method('PUT') @endif
        @if ($previous)
            <input type="hidden" name="replaces_id" value="{{ $previous->id }}">
        @endif

        <div class="space-y-6">
            <!-- Kategori -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6">
                <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2 mb-4"><i class="fa-solid fa-layer-group mr-2"></i> Kategori Dokumen <span class="text-red-500">*</span></h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                    @foreach (AuditDocument::CATEGORIES as $name => $meta)
                        <label class="flex items-start gap-2.5 px-3 py-2.5 rounded-lg border cursor-pointer transition"
                            :class="category === @js($name) ? 'border-citilinkDarkGreen bg-emerald-50 ring-1 ring-citilinkDarkGreen/30' : 'border-gray-200 hover:border-citilinkGreen'">
                            <input type="radio" name="category" value="{{ $name }}" x-model="category" class="sr-only">
                            <i class="fa-solid {{ $meta['icon'] }} mt-0.5 text-citilinkDarkGreen w-4 text-center"></i>
                            <span>
                                <span class="block text-sm font-semibold text-gray-800">{{ $name }}</span>
                                <span class="block text-[10px] text-gray-500 leading-snug">{{ $meta['hint'] }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
            </div>

            <!-- Informasi dokumen -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-4">
                <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2"><i class="fa-solid fa-circle-info mr-2"></i> Informasi Dokumen</h3>
                <div>
                    <label for="title" class="block text-xs font-semibold text-gray-700 mb-1">Judul Dokumen <span class="text-red-500">*</span></label>
                    <input id="title" type="text" name="title" value="{{ old('title', $document->title) }}" required maxlength="255"
                        placeholder="mis. KKP Finance Audit - AP/AR Review" class="{{ $inputClass }}">
                </div>
                <div>
                    <label for="description" class="block text-xs font-semibold text-gray-700 mb-1">Keterangan</label>
                    <textarea id="description" name="description" rows="3" maxlength="3000" class="{{ $inputClass }} leading-relaxed"
                        placeholder="Ringkasan isi dokumen (opsional).">{{ old('description', $document->description) }}</textarea>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="version" class="block text-xs font-semibold text-gray-700 mb-1">Version <span class="text-red-500">*</span></label>
                        <input id="version" type="text" name="version" value="{{ old('version', $document->version) }}" required maxlength="10" placeholder="v1.0" class="{{ $inputClass }} font-mono">
                    </div>
                    <div>
                        <label for="document_date" class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Dokumen <span class="text-red-500">*</span></label>
                        <input id="document_date" type="date" name="document_date" value="{{ old('document_date', $document->document_date?->toDateString()) }}" required class="{{ $inputClass }}">
                    </div>
                    <div>
                        <label for="status" class="block text-xs font-semibold text-gray-700 mb-1">Status <span class="text-red-500">*</span></label>
                        <select id="status" name="status" required class="{{ $inputClass }}">
                            @foreach (AuditDocument::STATUSES as $status)
                                <option value="{{ $status }}" @selected(old('status', $document->status) === $status)>{{ $status }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            <!-- Related Audit -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-4">
                <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2"><i class="fa-solid fa-link mr-2"></i> Related Audit</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="audit_engagement_id" class="block text-xs font-semibold text-gray-700 mb-1">Audit Engagement <span class="text-red-500" x-show="!planId">*</span></label>
                        <select id="audit_engagement_id" name="audit_engagement_id" x-model="engagementId" @change="applyEngagement()" class="{{ $inputClass }}">
                            <option value="">-- Pilih Engagement --</option>
                            @foreach ($engagements as $engagement)
                                <option value="{{ $engagement->id }}">{{ $engagement->engagement_code }} — {{ $engagement->title }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="audit_plan_id" class="block text-xs font-semibold text-gray-700 mb-1">Annual Audit</label>
                        <select id="audit_plan_id" name="audit_plan_id" x-model="planId" class="{{ $inputClass }}">
                            <option value="">-- Pilih Annual Audit --</option>
                            @foreach ($plans as $plan)
                                <option value="{{ $plan->id }}">{{ $plan->nomor_pkpt }} — {{ $plan->title }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-[10px] text-gray-400">Terisi otomatis dari engagement; untuk dokumen perencanaan cukup pilih annual audit.</p>
                    </div>
                    <div x-show="showFinding" x-cloak>
                        <label for="finding_id" class="block text-xs font-semibold text-gray-700 mb-1">Temuan (DTS) <span class="text-red-500" x-show="category === 'Management Response'">*</span></label>
                        <select id="finding_id" name="finding_id" x-model="findingId" class="{{ $inputClass }}">
                            <option value="">-- Pilih Temuan --</option>
                            <template x-for="f in findingOptions" :key="f.id">
                                <option :value="f.id" x-text="f.label" :selected="f.id === findingId"></option>
                            </template>
                        </select>
                    </div>
                    <div x-show="category === 'Follow Up Evidence'" x-cloak>
                        <label for="recommendation_id" class="block text-xs font-semibold text-gray-700 mb-1">Rekomendasi <span class="text-red-500">*</span></label>
                        <select id="recommendation_id" name="recommendation_id" x-model="recommendationId" class="{{ $inputClass }}">
                            <option value="">-- Pilih Rekomendasi --</option>
                            <template x-for="r in recommendationOptions" :key="r.id">
                                <option :value="r.id" x-text="r.label" :selected="r.id === recommendationId"></option>
                            </template>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sidebar -->
        <aside class="xl:sticky xl:top-0 space-y-4">
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-4">
                <div>
                    <p class="text-xs text-gray-500">Document ID</p>
                    <p class="font-mono font-black text-citilinkDarkGreen">{{ $document->doc_code ?? AuditDocument::nextCode((int) now()->year) }}</p>
                    @if ($previous)
                        <p class="text-[11px] text-amber-700 mt-1"><i class="fa-solid fa-code-branch"></i> Menggantikan {{ $previous->doc_code }} {{ $previous->version }} ({{ $previous->file_name }})</p>
                    @endif
                </div>

                <div>
                    <p class="text-xs font-semibold text-gray-700 mb-1">File Dokumen @unless ($editing)<span class="text-red-500">*</span>@endunless</p>
                    @if ($editing)
                        <p class="mb-2 px-3 py-2 rounded-lg bg-gray-50 border border-gray-100 text-xs text-gray-600 truncate"><i class="fa-regular fa-file mr-1"></i>{{ $document->file_name }}</p>
                        <p class="text-[10px] text-gray-400">Untuk mengganti file, gunakan <strong>Upload Versi Baru</strong> di halaman dokumen agar riwayat versi tetap tersimpan.</p>
                    @else
                        <label class="relative flex flex-col items-center justify-center gap-1 px-3 py-6 border-2 border-dashed rounded-lg cursor-pointer text-center transition"
                            :class="fileName ? 'border-citilinkGreen bg-emerald-50/50' : 'border-gray-200 hover:border-citilinkGreen'"
                            @dragover.prevent @drop.prevent="$refs.file.files = $event.dataTransfer.files; fileName = $event.dataTransfer.files[0]?.name || ''">
                            <i class="fa-solid fa-cloud-arrow-up text-gray-400 text-2xl"></i>
                            <span class="text-xs font-semibold text-gray-700" x-text="fileName || 'Pilih atau seret file ke sini'"></span>
                            <span class="text-[10px] text-gray-400">{{ strtoupper(implode(', ', AuditDocument::FILE_TYPES)) }} · maks. 20 MB</span>
                            <input x-ref="file" type="file" name="file" required class="sr-only"
                                accept="{{ collect(AuditDocument::FILE_TYPES)->map(fn ($t) => '.'.$t)->implode(',') }}"
                                @change="fileName = $event.target.files[0]?.name || ''">
                        </label>
                    @endif
                </div>
            </div>

            <div class="bg-emerald-50 border border-emerald-100 rounded-xl p-4 text-[11px] text-emerald-900 space-y-1.5">
                <p class="font-bold"><i class="fa-solid fa-circle-info mr-1"></i> Sinkronisasi Modul</p>
                <p>Dokumen dari Annual Audit, SPT, Risk Assessment, Kertas Kerja Pemeriksaan, DTS, LHP, tanggapan manajemen, dan verifikasi tindak lanjut sudah tampil otomatis — unggah di sini untuk lampiran tambahan.</p>
                <p><strong>Management Response</strong> tertaut ke temuan; <strong>Follow Up Evidence</strong> tertaut ke rekomendasi dan tampil di halaman rekomendasi.</p>
            </div>

            <button type="submit" class="w-full py-3 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-sm font-bold rounded-xl shadow-md flex items-center justify-center gap-2">
                <i class="fa-solid {{ $editing ? 'fa-floppy-disk' : 'fa-cloud-arrow-up' }}"></i> {{ $editing ? 'Simpan Perubahan' : 'Upload Document' }}
            </button>
        </aside>
    </form>

    <script>
        window.documentForm = function (config) {
            return {
                category: config.category,
                engagementId: config.engagementId,
                planId: config.planId,
                findingId: config.findingId,
                recommendationId: config.recommendationId,
                engagementPlans: config.engagementPlans,
                findings: config.findings,
                recommendations: config.recommendations,
                fileName: '',

                init() {
                    if (this.engagementId && !this.planId) this.applyEngagement();
                },

                get showFinding() {
                    return ['Management Response', 'Audit Evidence', 'Draft Report'].includes(this.category);
                },

                get findingOptions() {
                    return this.findings.filter(f => !this.engagementId || f.engagement === this.engagementId);
                },

                get recommendationOptions() {
                    return this.recommendations.filter(r => !this.engagementId || r.engagement === this.engagementId);
                },

                // Audit plan mengikuti engagement yang dipilih
                applyEngagement() {
                    const plan = this.engagementPlans[this.engagementId];
                    if (plan) this.planId = plan;
                },
            };
        };
    </script>
</x-app-layout>
