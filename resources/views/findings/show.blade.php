@use('App\Models\Finding')
<x-app-layout>
    @php
        $engagement = $finding->engagement;
        $stages = array_keys(Finding::STAGES);
        $currentIndex = $finding->stageIndex();
        $stageInfo = Finding::STAGES[$finding->dts_stage];
        $fmt = fn ($date) => $date ? $date->locale('id')->translatedFormat('d M Y H:i') : null;
        $status = $finding->follow_up_status;
        $statusClasses = ['Open' => 'bg-blue-50 text-blue-700', 'In Progress' => 'bg-indigo-50 text-indigo-700', 'Overdue' => 'bg-red-50 text-red-700', 'Closed' => 'bg-green-50 text-green-700'];
        $levelClasses = ['Critical' => 'bg-red-100 text-red-700', 'High' => 'bg-orange-50 text-orange-700', 'Medium' => 'bg-amber-100 text-amber-800', 'Low' => 'bg-green-50 text-green-700'];
        $holderNames = [
            'Anggota Tim' => $finding->assignedTo?->name ?? $finding->createdBy?->name,
            'Ketua Tim' => $holders['Ketua Tim']?->name,
            'Penyelia' => $holders['Penyelia']?->name,
            'Penanggungjawab' => $holders['Penanggungjawab']?->name,
        ];
        // Tanda persetujuan per peran pada tahap berjalan
        $signoffs = [
            'DTS' => ['Ketua Tim' => [$finding->ketuaValidator?->name, $finding->ketua_validated_at]],
            'Persetujuan DTS' => [
                'Ketua Tim' => [$finding->ketuaValidator?->name, $finding->ketua_validated_at],
                'Penyelia' => [$finding->penyeliaApprover?->name, $finding->penyelia_approved_at],
            ],
            'Persetujuan' => [
                'Ketua Tim' => [$finding->ketuaValidator?->name, $finding->ketua_validated_at],
                'Penyelia' => [$finding->penyeliaApprover?->name, $finding->penyelia_approved_at],
                'Penanggungjawab' => [$finding->finalApprover?->name, $finding->final_approved_at],
            ],
        ][$finding->dts_stage] ?? [];
        $has = fn ($role) => in_array($role, $roles, true);
        $btn = 'px-4 py-2 text-white text-xs font-bold rounded-lg inline-flex items-center gap-2';
    @endphp

    <x-feature-banner
        :badge="'AUDIT FINDING · ' . $finding->nomor_dts"
        icon="fa-solid fa-magnifying-glass-chart"
        :title="$finding->title"
        :description="($engagement->engagement_code ?? '-') . ' — ' . ($engagement->title ?? '-') . ' · ' . ($finding->department->name ?? '-') . ' · PIC: ' . ($finding->pic ?: '-')"
    >
        <x-slot name="actions">
            <a href="{{ route('findings.print', $finding) }}" target="_blank" class="px-4 py-2 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-1.5">
                <i class="fa-solid fa-print"></i> Cetak DTS
            </a>
            <a href="{{ route('findings.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
        </x-slot>
    </x-feature-banner>

    @if (session('status'))
        <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2 text-sm">
            <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
        </div>
    @endif
    @if ($errors->any())
        <div class="mb-6 bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 text-sm">
            @foreach ($errors->all() as $error)
                <p><i class="fa-solid fa-circle-exclamation mr-1"></i> {{ $error }}</p>
            @endforeach
        </div>
    @endif

    <!-- Tahapan dokumen DTS -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 mb-6">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
            <div>
                <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase">Tahapan Dokumen DTS</p>
                <p class="text-sm text-gray-700 mt-0.5"><strong>{{ $finding->dts_stage }}</strong> — {{ $stageInfo['description'] }}</p>
            </div>
            <div class="flex items-center gap-2">
                @if ($canEdit)
                    <a href="{{ route('findings.edit', $finding) }}" class="px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 text-xs font-bold rounded-lg inline-flex items-center gap-1.5">
                        <i class="fa-solid fa-pen"></i> Edit DTS
                    </a>
                @endif
                @can('manage-data')
                    <form method="POST" action="{{ route('findings.destroy', $finding) }}" onsubmit="return confirm('Hapus temuan ini beserta rekomendasinya?')">
                        @csrf @method('DELETE')
                        <button class="px-3 py-1.5 bg-white border border-gray-200 hover:border-red-300 text-red-600 text-xs font-bold rounded-lg inline-flex items-center gap-1.5">
                            <i class="fa-regular fa-trash-can"></i> Hapus
                        </button>
                    </form>
                @endcan
            </div>
        </div>

        <ol class="flex items-start">
            @foreach ($stages as $index => $stage)
                @php $state = $index < $currentIndex || ($stage === 'Persetujuan' && $index === $currentIndex) ? 'done' : ($index === $currentIndex ? 'current' : 'todo'); @endphp
                <li class="relative flex-1 flex flex-col items-center text-center">
                    @if (! $loop->last)
                        <span class="absolute top-4 left-1/2 w-full h-0.5 {{ $index < $currentIndex ? 'bg-green-600' : 'bg-gray-200' }}"></span>
                    @endif
                    <span class="relative z-10 w-8 h-8 rounded-full border-2 flex items-center justify-center
                        {{ $state === 'done' ? 'bg-green-600 border-green-600 text-white' : ($state === 'current' ? 'bg-citilinkDarkGreen border-citilinkDarkGreen text-white ring-4 ring-citilinkDarkGreen/15' : 'bg-gray-50 border-gray-200 text-gray-300') }}">
                        @if ($state === 'done') <i class="fa-solid fa-check text-xs"></i> @else <span class="text-[11px] font-bold">{{ $index + 1 }}</span> @endif
                    </span>
                    <span class="mt-1.5 text-[11px] {{ $index === $currentIndex ? 'font-bold text-gray-900' : 'text-gray-500' }}">{{ $stage }}</span>
                </li>
            @endforeach
        </ol>

        <!-- Tanggung jawab per peran pada tahap berjalan -->
        <div class="mt-6 overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-gray-50 text-[10px] font-bold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="py-2 px-3 w-36">Peran</th>
                        <th class="py-2 px-3 w-48">Pejabat</th>
                        <th class="py-2 px-3">Tanggung Jawab pada Tahap {{ $finding->dts_stage }}</th>
                        <th class="py-2 px-3 w-56">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($stageInfo['roles'] as $role => $task)
                        <tr class="{{ $has($role) ? 'bg-emerald-50/60' : '' }}">
                            <td class="py-2.5 px-3 font-semibold text-gray-800">{{ $role }} @if ($has($role)) <span class="ml-1 text-[9px] font-bold text-emerald-700 bg-emerald-100 px-1.5 py-0.5 rounded">ANDA</span> @endif</td>
                            <td class="py-2.5 px-3 text-gray-700">{{ $holderNames[$role] ?? '-' }}</td>
                            <td class="py-2.5 px-3 text-gray-600 leading-relaxed">{{ $task }}</td>
                            <td class="py-2.5 px-3">
                                @if (isset($signoffs[$role]) && $signoffs[$role][1])
                                    <span class="text-green-700 font-semibold"><i class="fa-solid fa-circle-check"></i> {{ $fmt($signoffs[$role][1]) }}</span>
                                @elseif ($task === '-')
                                    <span class="text-gray-300">—</span>
                                @else
                                    <span class="text-gray-400"><i class="fa-regular fa-clock"></i> Menunggu</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <!-- Aksi sesuai peran -->
        @if ($finding->dts_stage !== 'Persetujuan' && $roles !== [])
            @php
                // Syarat pengajuan persetujuan (sama dengan validasi submit_approval di FindingController::workflow)
                $submitBlocker = ! $finding->ketua_validated_at
                    ? 'menunggu validasi Ketua Tim.'
                    : (! $finding->target_selesai ? 'TARGET WAKTU (kesepakatan saat exit meeting) belum diisi. Ketua Tim / Anggota Tim perlu mengisinya melalui Edit DTS.' : null);
            @endphp
            <form method="POST" action="{{ route('findings.workflow', $finding) }}" class="mt-5 pt-5 border-t border-gray-100 space-y-3">
                @csrf @method('PATCH')
                <label for="note" class="block text-xs font-semibold text-gray-700">Catatan Review / Arahan</label>
                <textarea id="note" name="note" rows="2" maxlength="3000" class="w-full border-gray-300 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen"
                    placeholder="Opsional saat menyetujui; wajib diisi saat mengembalikan DTS atau memberi arahan.">{{ old('note') }}</textarea>
                <div class="flex flex-wrap gap-2">
                    @if ($finding->dts_stage === 'Draft DTS' && $has('Ketua Tim'))
                        <button name="action" value="to_dts" class="{{ $btn }} bg-sky-600 hover:bg-sky-700"><i class="fa-solid fa-magnifying-glass"></i> Review Awal Selesai → DTS</button>
                    @endif
                    @if ($finding->dts_stage === 'DTS' && $has('Ketua Tim') && ! $finding->ketua_validated_at)
                        <button name="action" value="validate" class="{{ $btn }} bg-sky-600 hover:bg-sky-700"><i class="fa-solid fa-clipboard-check"></i> Validasi DTS (Ketua Tim)</button>
                    @endif
                    @if ($finding->dts_stage === 'DTS' && $has('Penyelia'))
                        <button name="action" value="submit_approval" class="{{ $btn }} bg-amber-500 hover:bg-amber-600 disabled:opacity-50 disabled:cursor-not-allowed" @disabled($submitBlocker)
                            title="{{ $submitBlocker }}"><i class="fa-solid fa-paper-plane"></i> Review Lanjutan Selesai → Ajukan Persetujuan</button>
                    @endif
                    @if ($finding->dts_stage === 'Persetujuan DTS' && $has('Penyelia') && ! $finding->penyelia_approved_at)
                        <button name="action" value="approve_penyelia" class="{{ $btn }} bg-emerald-600 hover:bg-emerald-700"><i class="fa-solid fa-thumbs-up"></i> Setujui / Rekomendasikan (Penyelia)</button>
                    @endif
                    @if ($finding->dts_stage === 'Persetujuan DTS' && $has('Penanggungjawab'))
                        <button name="action" value="approve_final" class="{{ $btn }} bg-citilinkDarkGreen hover:bg-emerald-800" @disabled(! $finding->penyelia_approved_at)
                            title="{{ $finding->penyelia_approved_at ? '' : 'Menunggu persetujuan Penyelia' }}"><i class="fa-solid fa-check-double"></i> Persetujuan Akhir (Penanggungjawab)</button>
                    @endif
                    @if (in_array($finding->dts_stage, ['DTS', 'Persetujuan DTS'], true) && array_intersect($roles, ['Ketua Tim', 'Penyelia', 'Penanggungjawab']))
                        <button name="action" value="return" class="px-4 py-2 bg-white border border-amber-300 text-amber-700 hover:bg-amber-50 text-xs font-bold rounded-lg inline-flex items-center gap-2"><i class="fa-solid fa-rotate-left"></i> Kembalikan ke Draft DTS</button>
                    @endif
                    <button name="action" value="note" class="px-4 py-2 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 text-xs font-bold rounded-lg inline-flex items-center gap-2"><i class="fa-regular fa-comment"></i> Simpan Catatan</button>
                </div>
                @if ($finding->dts_stage === 'DTS' && $has('Penyelia') && $submitBlocker)
                    <p class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2"><i class="fa-solid fa-circle-info mr-1"></i> Belum dapat diajukan untuk persetujuan: {{ $submitBlocker }}</p>
                @endif
                @error('action')
                    <p class="text-xs text-red-700 bg-red-50 border border-red-200 rounded-lg px-3 py-2"><i class="fa-solid fa-circle-exclamation mr-1"></i> {{ $message }}</p>
                @enderror
            </form>
        @elseif ($finding->dts_stage === 'Persetujuan')
            <p class="mt-5 pt-5 border-t border-gray-100 text-xs text-green-700 font-semibold"><i class="fa-solid fa-circle-check"></i> DTS disetujui oleh {{ $finding->finalApprover->name ?? '-' }} pada {{ $fmt($finding->final_approved_at) }}. Rekomendasi masuk pemantauan di menu Recommendations.</p>
        @endif
    </div>

    <!-- Ringkasan & keterkaitan -->
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 text-sm space-y-2.5">
            <div class="flex justify-between"><span class="text-xs text-gray-500">Finding ID</span><span class="font-mono font-bold text-citilinkDarkGreen">{{ $finding->nomor_dts }}</span></div>
            <div class="flex justify-between"><span class="text-xs text-gray-500">Risk Level</span><span class="px-1.5 py-0.5 rounded text-[11px] font-bold {{ $levelClasses[$finding->risk_level] }}">{{ $finding->risk_level }}</span></div>
            <div class="flex justify-between"><span class="text-xs text-gray-500">Status</span><span class="px-1.5 py-0.5 rounded text-[11px] font-bold {{ $statusClasses[$status] }}">{{ $status === 'In Progress' ? 'Action In Progress' : $status }}</span></div>
            <div class="flex justify-between"><span class="text-xs text-gray-500">Due Date</span><span class="font-mono text-xs {{ $status === 'Overdue' ? 'text-red-600 font-bold' : 'text-gray-700' }}">{{ $finding->target_selesai?->toDateString() ?? '—' }}</span></div>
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
            @if ($finding->workingPaper)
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
                <p class="text-xs text-gray-400">Rekomendasi dibuat otomatis setelah DTS mendapat Persetujuan.</p>
            @endforelse
        </div>
    </div>

    <!-- Klasifikasi, keterkaitan unit & lampiran temuan -->
    <div class="grid grid-cols-1 xl:grid-cols-5 gap-4 mb-6">
        <div class="xl:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm p-5 text-sm space-y-2.5">
            <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase mb-1">Klasifikasi &amp; Unit Terkait</p>
            <div class="flex justify-between gap-3"><span class="text-xs text-gray-500">Klasifikasi Temuan</span><span class="text-gray-800 text-right font-semibold">{{ $finding->classification ?: '-' }}</span></div>
            <div class="flex justify-between gap-3"><span class="text-xs text-gray-500">Direktorat</span><span class="text-gray-800 text-right">{{ $finding->directorate->label ?? '-' }}</span></div>
            <div class="flex justify-between gap-3"><span class="text-xs text-gray-500 shrink-0">Group Divisi Terkait</span><span class="text-gray-800 text-right">{{ $finding->division_names ?: '-' }}</span></div>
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

    <!-- Dokumen DTS (format DA-006DTS) -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm mb-6">
        <div class="flex flex-wrap items-center justify-between gap-2 px-5 py-3 border-b border-gray-100">
            <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen"><i class="fa-solid fa-file-lines mr-2"></i> Daftar Temuan Sementara — {{ $engagement->engagement_code ?? $finding->nomor_dts }}</h3>
            <span class="text-[11px] text-gray-400">{{ $documentFindings->count() }} temuan · temuan ini ditandai kuning (tidak ikut tercetak)</span>
        </div>
        <div class="overflow-x-auto bg-gray-100 p-4 rounded-b-xl">
            <div class="mx-auto w-max [&_.dts-page]:shadow-lg">
                @include('findings.partials.dts-document', ['engagement' => $engagement, 'highlightId' => $finding->id])
            </div>
        </div>
    </div>

    <!-- Riwayat -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6">
        <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2 mb-4"><i class="fa-solid fa-clock-rotate-left mr-2"></i> Riwayat DTS</h3>
        <ol class="space-y-3">
            @forelse (array_reverse($finding->dts_history ?? []) as $entry)
                <li class="flex gap-3 text-xs">
                    <span class="mt-1 w-2 h-2 rounded-full bg-citilinkDarkGreen shrink-0"></span>
                    <div>
                        <p class="text-gray-800"><strong>{{ $entry['action'] }}</strong> · <span class="text-gray-500">{{ $entry['stage'] }}</span></p>
                        <p class="text-gray-400">{{ $entry['by'] ?? '-' }} · {{ \Carbon\Carbon::parse($entry['at'])->locale('id')->translatedFormat('d M Y H:i') }}</p>
                        @if (! empty($entry['note']))
                            <p class="mt-1 text-gray-700 bg-amber-50 border border-amber-100 rounded-lg px-2.5 py-1.5 whitespace-pre-line">{{ $entry['note'] }}</p>
                        @endif
                    </div>
                </li>
            @empty
                <li class="text-xs text-gray-400">Belum ada riwayat.</li>
            @endforelse
        </ol>
    </div>
</x-app-layout>
