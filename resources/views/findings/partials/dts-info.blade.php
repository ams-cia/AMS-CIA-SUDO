{{-- Data temuan, keterkaitan, klasifikasi, lampiran & dokumen terkait (tab "Data & Lampiran" pada review DTS). Variabel dari findings/show. --}}
@use('App\Models\Finding')
    <!-- Ringkasan & keterkaitan -->
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 text-sm space-y-2.5">
            <div class="flex justify-between"><span class="text-xs text-gray-500">ID DTS</span><span class="font-mono font-bold text-citilinkDarkGreen">{{ $finding->nomor_dts }}</span></div>
            <div class="flex justify-between"><span class="text-xs text-gray-500">Risk Level</span><span class="px-1.5 py-0.5 rounded text-[11px] font-bold {{ $levelClasses[$finding->risk_level] }}">{{ $finding->risk_level }}</span></div>
            <div class="flex justify-between gap-3"><span class="text-xs text-gray-500">Klasifikasi</span><span class="text-gray-800 text-right">{{ $finding->classification ?: '-' }}</span></div>
            <div class="flex justify-between gap-3"><span class="text-xs text-gray-500">Disusun oleh</span><span class="text-gray-800 text-right">{{ $finding->assignedTo->name ?? $finding->createdBy->name ?? '-' }}</span></div>
        </div>

        @if ($engagement)
            <a href="{{ route('audit-engagements.show', $engagement) }}" class="block bg-white rounded-xl border border-gray-200 hover:border-citilinkGreen shadow-sm p-5 transition">
                <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase">Audit Engagement</p>
                <p class="font-mono text-xs font-bold text-citilinkDarkGreen mt-1">{{ $engagement->engagement_code }}</p>
                <p class="text-sm font-bold text-gray-900">{{ $engagement->title }}</p>
                <p class="text-xs text-gray-500 mt-1">Tahap <strong>{{ $engagement->current_stage }}</strong></p>
                @if ($engagement->spt)
                    <p class="text-[11px] text-gray-500 mt-1">SPT {{ $engagement->spt->nomor_surat }}</p>
                @endif
            </a>
        @endif

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
            <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase">Kertas Kerja Sumber</p>
            @if ($section?->paper)
                <a href="{{ route('working-papers.show', $section->paper) }}" class="block mt-1 hover:underline" data-dts-source>
                    <span class="font-mono text-xs font-bold text-citilinkDarkGreen">{{ $section->paper->wp_code }} · KKP {{ $section->position }}</span>
                    <span class="block text-sm font-bold text-gray-900">{{ $section->title }}</span>
                </a>
                <p class="mt-1 text-[11px] font-semibold {{ $kkpApproved ? 'text-emerald-700' : 'text-amber-700' }}">
                    <i class="fa-solid {{ $kkpApproved ? 'fa-circle-check' : 'fa-hourglass-half' }}"></i> {{ $section->review_status_label }}
                    @if ($kkpApproved && $section->reviewer) · {{ $section->reviewer->name }} @endif
                </p>
            @elseif ($finding->workingPaper)
                <a href="{{ route('working-papers.show', $finding->workingPaper) }}" class="block mt-1 hover:underline">
                    <span class="font-mono text-xs font-bold text-citilinkDarkGreen">{{ $finding->workingPaper->wp_code }}</span>
                    <span class="block text-sm font-bold text-gray-900">{{ $finding->workingPaper->title }}</span>
                </a>
            @else
                <p class="text-xs text-gray-400 mt-1">Tidak ditautkan ke kertas kerja.</p>
            @endif
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
            <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase mb-1">Recommendations</p>
            @forelse ($finding->recommendations as $recommendation)
                <a href="{{ route('recommendations.show', $recommendation) }}" class="flex items-center justify-between gap-2 py-1 text-xs hover:underline">
                    <span class="font-mono font-bold text-citilinkDarkGreen">{{ $recommendation->rec_code }}</span>
                    <span class="text-gray-500">{{ $recommendation->display_status }}</span>
                </a>
            @empty
                <p class="text-xs text-gray-400">Rekomendasi dibuat otomatis setelah Laporan Audit disetujui dan berkas bertanda tangannya diunggah.</p>
            @endforelse
        </div>
    </div>

    <!-- Klasifikasi, keterkaitan unit & lampiran temuan -->
    <div class="grid grid-cols-1 xl:grid-cols-5 gap-4 mb-6">
        <div class="xl:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm p-5 text-sm space-y-2.5">
            <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase mb-1">Klasifikasi, Direktorat &amp; Group Divisi</p>
            <div class="flex justify-between gap-3"><span class="text-xs text-gray-500">Klasifikasi Temuan</span><span class="text-gray-800 text-right font-semibold">{{ $finding->classification ?: '-' }}</span></div>
            <div class="flex justify-between gap-3"><span class="text-xs text-gray-500 shrink-0">Direktorat</span><span class="text-gray-800 text-right">{{ $finding->directorate_names ?: '-' }}</span></div>
            <div class="flex justify-between gap-3"><span class="text-xs text-gray-500 shrink-0">Group Divisi</span><span class="text-gray-800 text-right">{{ $finding->division_names ?: '-' }}</span></div>
            <div class="flex justify-between gap-3"><span class="text-xs text-gray-500 shrink-0">Unit / Divisi Auditee</span><span class="text-gray-800 text-right">{{ $finding->department->name ?? '-' }}</span></div>
            <div class="flex justify-between gap-3"><span class="text-xs text-gray-500 shrink-0">Unit / PIC Penanggung Jawab</span><span class="text-gray-800 text-right">{{ $finding->pic ?: '-' }}</span></div>
            <div class="flex justify-between gap-3"><span class="text-xs text-gray-500">Potensi Exposure</span><span class="text-gray-800 text-right font-semibold">{{ $finding->exposure_label ?? '-' }}</span></div>
            <div class="flex justify-between gap-3"><span class="text-xs text-gray-500">Audit Finding</span><span class="text-gray-800 text-right">{{ $finding->audit_funding ?: '-' }}</span></div>
            @if ($finding->additional_field)
                <div class="flex justify-between gap-3"><span class="text-xs text-gray-500 shrink-0">{{ config('findings.additional_field.label') }}</span><span class="text-gray-800 text-right whitespace-pre-line">{{ $finding->additional_field }}</span></div>
            @endif
            @if ($finding->process)
                <div class="flex justify-between gap-3"><span class="text-xs text-gray-500">Proses (data lama)</span><span class="text-gray-500 text-right">{{ $finding->process }}</span></div>
            @endif
        </div>

        <div class="xl:col-span-3 bg-white rounded-xl border border-gray-200 shadow-sm p-5">
            <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase mb-3">Lampiran Temuan</p>
            @php $attachmentGroups = $finding->attachments->groupBy('finding_section'); @endphp
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                @foreach (Finding::ATTACHMENT_SECTIONS as $section => $meta)
                    <div>
                        <p class="text-xs font-bold text-gray-700 mb-1">{{ $meta['label'] }}</p>
                        @forelse ($attachmentGroups->get($section, collect()) as $attachment)
                            <a href="{{ route('documents.download', $attachment) }}" class="flex items-center gap-2 py-1 text-xs hover:underline">
                                <i class="fa-regular fa-file text-gray-400"></i>
                                <span class="min-w-0 flex-1 truncate text-gray-800">{{ $attachment->file_name }}</span>
                                <span class="text-[10px] text-gray-400 whitespace-nowrap">{{ $attachment->size_label }}</span>
                            </a>
                        @empty
                            <p class="text-xs text-gray-400">Tidak ada lampiran.</p>
                        @endforelse
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <!-- Dokumen terkait (Audit Documents) -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 mb-6">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase">Dokumen Terkait — Tanggapan Manajemen &amp; Bukti Audit</p>
            @can('manage-data')
                <div class="flex gap-3 text-[11px] font-bold">
                    <a href="{{ route('documents.create', ['category' => 'Management Response', 'finding' => $finding->id]) }}" class="text-citilinkDarkGreen hover:underline"><i class="fa-solid fa-cloud-arrow-up"></i> Tanggapan Manajemen</a>
                    <a href="{{ route('documents.create', ['category' => 'Audit Evidence', 'finding' => $finding->id]) }}" class="text-citilinkDarkGreen hover:underline"><i class="fa-solid fa-cloud-arrow-up"></i> Bukti Audit</a>
                </div>
            @endcan
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-2">
            @forelse ($finding->documents as $document)
                <a href="{{ route('documents.show', $document) }}" class="flex items-start gap-2 px-3 py-2 rounded-lg border border-gray-100 hover:border-citilinkGreen text-xs transition">
                    <i class="fa-regular fa-file mt-0.5 text-gray-400"></i>
                    <span class="min-w-0">
                        <span class="block font-semibold text-gray-800 truncate">{{ $document->title }}</span>
                        <span class="block text-[10px] text-gray-400">{{ $document->category }} · {{ $document->version }} · {{ $document->status }}</span>
                    </span>
                </a>
            @empty
                <p class="text-xs text-gray-400">Belum ada dokumen yang diunggah untuk temuan ini.</p>
            @endforelse
        </div>
    </div>
