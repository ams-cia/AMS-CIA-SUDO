@use('App\Models\AuditEngagement')
<x-app-layout>
    @php
        $next = $engagement->nextStage();
        $currentMeta = AuditEngagement::stageMeta($engagement->current_stage);
        // "3. Kertas Kerja Pemeriksaan (KKP)"; Closed = engagement ditutup; nama lain ditampilkan apa adanya
        $stageName = fn (?string $stage) => match (true) {
            isset(AuditEngagement::STAGES[$stage]) => (array_search($stage, array_keys(AuditEngagement::STAGES), true) + 1).'. '.AuditEngagement::STAGES[$stage]['label'].' ('.AuditEngagement::STAGES[$stage]['code'].')',
            $stage === AuditEngagement::CLOSED => 'Closed — engagement ditutup',
            default => (string) $stage,
        };
        $fmt = fn ($date) => $date ? \Carbon\Carbon::parse($date)->locale('id')->translatedFormat('d M Y') : '-';
    @endphp

    <x-feature-banner
        :badge="'AUDIT ENGAGEMENT · ' . $engagement->engagement_code"
        icon="fa-solid fa-handshake"
        :title="$engagement->title"
        :description="'Group Divisi: ' . ($engagement->department->name ?? '-') . ' · Lead: ' . ($engagement->lead->name ?? '-') . ' · Periode ' . $fmt($engagement->start_date) . ' — ' . $fmt($engagement->end_date)"
    >
        <x-slot name="actions">
            <a href="{{ route('audit-engagements.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
            @can('manage-data')
                <a href="{{ route('audit-engagements.edit', $engagement) }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                    <i class="fa-solid fa-pen"></i> Edit
                </a>
                <form method="POST" action="{{ route('audit-engagements.destroy', $engagement) }}" onsubmit="return confirm(@js("Hapus Audit Engagement {$engagement->engagement_code}?"))">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5">
                        <i class="fa-solid fa-trash-can"></i> Hapus
                    </button>
                </form>
            @endcan
        </x-slot>
    </x-feature-banner>

    @if (session('status'))
        <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2 text-sm">
            <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
        </div>
    @endif
    @if (session('error'))
        <div class="mb-6 bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 font-medium flex items-center gap-2 text-sm">
            <i class="fa-solid fa-circle-exclamation"></i> {{ session('error') }}
        </div>
    @endif

    <!-- Lifecycle -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 mb-6">
        <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
            <div>
                <p class="text-[10px] font-bold tracking-wider text-gray-400 uppercase">Audit Lifecycle</p>
                <p class="text-sm font-black text-gray-900 mt-0.5">Current Stage: {{ $stageName($engagement->current_stage) }}</p>
                <p class="text-xs text-gray-500">{{ $currentMeta['description'] }}</p>
            </div>
            <div class="flex items-center gap-3">
                <span class="text-xs text-gray-500">Progress <strong class="text-gray-800">{{ $engagement->progress }}%</strong></span>
                @include('audit-engagements.partials.status-badge', ['status' => $engagement->status])
            </div>
        </div>
        @include('audit-engagements.partials.lifecycle', ['engagement' => $engagement, 'large' => true])

        <!-- Pindah tahap -->
        <div class="mt-6 pt-4 border-t border-gray-100 flex flex-wrap items-center gap-3">
            @if ($next)
                <form method="POST" action="{{ route('audit-engagements.stage', $engagement) }}">
                    @csrf @method('PATCH')
                    <input type="hidden" name="current_stage" value="{{ $next }}">
                    <button class="px-4 py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg inline-flex items-center gap-2">
                        @if ($next === AuditEngagement::CLOSED)
                            <i class="fa-solid fa-flag-checkered text-[10px]"></i> Tutup Engagement (Closed)
                        @else
                            Lanjut ke tahap <strong>{{ $stageName($next) }}</strong> <i class="fa-solid fa-arrow-right text-[10px]"></i>
                        @endif
                    </button>
                </form>
            @else
                <span class="text-xs font-semibold text-green-700"><i class="fa-solid fa-flag-checkered"></i> Engagement sudah ditutup.</span>
            @endif
            <form method="POST" action="{{ route('audit-engagements.stage', $engagement) }}" class="flex items-center gap-2 ml-auto">
                @csrf @method('PATCH')
                <label for="current_stage" class="text-xs text-gray-500">Ubah tahap ke</label>
                <select id="current_stage" name="current_stage" class="border-gray-300 rounded-lg text-xs focus:border-citilinkGreen focus:ring-citilinkGreen">
                    @foreach (AuditEngagement::stageOptions() as $stage)
                        <option value="{{ $stage }}" @selected($stage === $engagement->current_stage)>{{ $stageName($stage) }}</option>
                    @endforeach
                </select>
                <button class="px-3 py-2 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 text-xs font-bold rounded-lg">Simpan</button>
            </form>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-[1fr_22rem] gap-6 items-start">
        <div class="space-y-6">
            <!-- Informasi engagement -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6">
                <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2 mb-4"><i class="fa-solid fa-circle-info mr-2"></i> Informasi Engagement</h3>
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                    <div><dt class="text-xs text-gray-500">Kode Engagement</dt><dd class="font-mono font-bold text-citilinkDarkGreen">{{ $engagement->engagement_code }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Group Divisi</dt><dd class="font-semibold text-gray-900">{{ $engagement->department->name ?? '-' }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Lead Auditor</dt><dd class="font-semibold text-gray-900">{{ $engagement->lead->name ?? '-' }}</dd><dd class="text-[11px] text-gray-500">{{ $engagement->lead->job_title ?? '' }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Periode</dt><dd class="font-semibold text-gray-900">{{ $fmt($engagement->start_date) }} — {{ $fmt($engagement->end_date) }}</dd>@php
                        try {
                            $periodDays = app(\App\Services\WorkDayCalculator::class)->countBetween($engagement->start_date, $engagement->end_date)['work_days'];
                        } catch (\Throwable $e) {
                            $periodDays = null;
                        }
                    @endphp
                    <dd class="text-[11px] text-gray-500">{{ $periodDays !== null ? $periodDays.' hari kerja (Kalender Kerja)' : 'Kalender kerja belum tersedia' }}{{ $periodDays !== null && $periodDays !== \App\Http\Controllers\AuditEngagementController::DURATION_WORK_DAYS ? ' · diubah dari standar '.\App\Http\Controllers\AuditEngagementController::DURATION_WORK_DAYS.' hari kerja' : '' }}</dd></div>
                </dl>
                <div class="mt-5">
                    <p class="text-xs text-gray-500 mb-1">Tujuan & Ruang Lingkup</p>
                    <p class="text-sm text-gray-700 leading-relaxed whitespace-pre-line">{{ $engagement->objective ?: 'Belum diisi.' }}</p>
                </div>
                @if ($engagement->notes)
                    <div class="mt-4">
                        <p class="text-xs text-gray-500 mb-1">Catatan</p>
                        <p class="text-sm text-gray-700 leading-relaxed whitespace-pre-line">{{ $engagement->notes }}</p>
                    </div>
                @endif
            </div>

            <!-- Modul terkait, berurutan sesuai alur engagement 1–7 -->
            @php
                $procedureTotal = (int) $procedureStats->sum();
                $procedureDone = (int) (($procedureStats['Completed'] ?? 0) + ($procedureStats['Reviewed'] ?? 0));
                $paperTotal = (int) $paperStats->sum();
                $stepNo = fn (string $stage) => array_search($stage, array_keys(AuditEngagement::STAGES), true) + 1;
                // Tahap selesai = hijau muda, tahap aktif = garis hijau tua
                $stepClass = fn (string $stage) => $engagement->stageIndex() > $stepNo($stage) - 1
                    ? 'border-green-200 bg-green-50/40'
                    : ($engagement->current_stage === $stage ? 'border-citilinkDarkGreen ring-2 ring-citilinkDarkGreen/10' : 'border-gray-200');
            @endphp
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6">
                <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2 mb-4"><i class="fa-solid fa-diagram-project mr-2"></i> Keterkaitan dengan Modul Lain</h3>
                <div class="rounded-lg border border-dashed border-gray-200 p-3.5 mb-3 text-sm">
                    <p class="text-[11px] font-bold uppercase text-gray-400">Sumber · Annual Audit</p>
                    @if ($engagement->auditPlan)
                        <a href="{{ route('audit-plans.show', $engagement->auditPlan) }}" class="font-bold text-citilinkDarkGreen hover:underline">{{ $engagement->auditPlan->nomor_pkpt }}</a>
                        <span class="text-xs text-gray-600">· {{ $engagement->auditPlan->typeLabel() }} · {{ $engagement->auditPlan->status }} · progress {{ $engagement->auditPlan->overall_progress }}%</span>
                    @else
                        <span class="text-xs text-gray-400">Tidak terhubung ke Annual Audit.</span>
                    @endif
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm" data-stage-modules>
                    <div class="rounded-lg border p-3.5 {{ $stepClass('SPT') }}">
                        <p class="text-[11px] font-bold uppercase text-gray-400">{{ $stepNo('SPT') }} · Surat Perintah Tugas (SPT)</p>
                        @if ($spt)
                            <a href="{{ route('spt.show', $spt) }}" class="font-bold text-citilinkDarkGreen hover:underline">{{ $spt->nomor_surat }}</a>
                            <p class="text-xs text-gray-600">Status {{ $spt->status }}</p>
                        @else
                            <p class="text-xs text-gray-400">Belum terhubung ke SPT.</p>
                        @endif
                    </div>
                    <div class="rounded-lg border p-3.5 {{ $stepClass('Audit Program') }}">
                        <p class="text-[11px] font-bold uppercase text-gray-400">{{ $stepNo('Audit Program') }} · Audit Program (AP)</p>
                        <p class="font-bold text-gray-900">{{ $procedureTotal }} prosedur · {{ $procedureDone }} selesai</p>
                        <p class="text-xs text-gray-600">{{ $procedureStats['Reviewed'] ?? 0 }} direviu · {{ $procedureStats['In Progress'] ?? 0 }} berjalan · {{ $procedureStats['Not Started'] ?? 0 }} belum dimulai</p>
                        <a href="{{ route('audit-programs.index', ['engagement' => $engagement->id]) }}" class="text-xs text-citilinkDarkGreen hover:underline">Buka Audit Program</a>
                        @if (\App\Models\AuditProcedure::canCreateFor($engagement, auth()->user()))
                            <span class="text-gray-300">·</span>
                            <a href="{{ route('audit-programs.create', ['engagement' => $engagement->id]) }}" class="text-xs text-citilinkDarkGreen hover:underline">+ Tambah Prosedur</a>
                        @endif
                    </div>
                    <div class="rounded-lg border p-3.5 {{ $stepClass('KKP') }}">
                        <p class="text-[11px] font-bold uppercase text-gray-400">{{ $stepNo('KKP') }} · Kertas Kerja Pemeriksaan (KKP)</p>
                        <p class="font-bold text-gray-900">{{ $paperTotal }} KKP · {{ $paperStats['Reviewed'] ?? 0 }} reviewed</p>
                        <p class="text-xs text-gray-600">{{ $paperStats['In Review'] ?? 0 }} menunggu reviu · {{ $paperStats['In Progress'] ?? 0 }} sedang disusun</p>
                        <a href="{{ route('working-papers.index', ['engagement' => $engagement->id]) }}" class="text-xs text-citilinkDarkGreen hover:underline">Buka Kertas Kerja Pemeriksaan</a>
                    </div>
                    <div class="rounded-lg border p-3.5 {{ $stepClass('DTS') }}">
                        <p class="text-[11px] font-bold uppercase text-gray-400">{{ $stepNo('DTS') }} · Daftar Temuan Sementara (DTS)</p>
                        <p class="font-bold text-gray-900">{{ (int) ($findingStats->total ?? 0) }} temuan</p>
                        <p class="text-xs text-gray-600">{{ (int) ($findingStats->responded ?? 0) }} ditanggapi Group Divisi · {{ (int) ($findingStats->closed ?? 0) }} closed</p>
                        @if ($engagement && \App\Models\Finding::canCreateFor($engagement, auth()->user()))
                            <a href="{{ route('findings.create', ['engagement' => $engagement->id]) }}" class="text-xs text-citilinkDarkGreen hover:underline">+ Catat Temuan</a> ·
                        @endif
                        <a href="{{ route('findings.index') }}" class="text-xs text-citilinkDarkGreen hover:underline">Buka Daftar Temuan Sementara</a>
                    </div>
                    <div class="rounded-lg border p-3.5 {{ $stepClass('LHA') }}">
                        <p class="text-[11px] font-bold uppercase text-gray-400">{{ $stepNo('LHA') }} · Laporan Hasil Audit (LHA)</p>
                        <p class="font-bold text-gray-900">{{ $spt?->lhps_count ?? 0 }} laporan</p>
                        <a href="{{ route('lhps.index') }}" class="text-xs text-citilinkDarkGreen hover:underline">Buka Laporan Audit</a>
                    </div>
                    <div class="rounded-lg border p-3.5 {{ $stepClass('Executive Summary') }}">
                        <p class="text-[11px] font-bold uppercase text-gray-400">{{ $stepNo('Executive Summary') }} · Executive Summary (EXSUM)</p>
                        <p class="text-xs text-gray-500">Ringkasan eksekutif hasil audit untuk manajemen. Belum ada modul khusus; tandai tahap ini selesai melalui tombol tahap di atas.</p>
                    </div>
                    <div class="rounded-lg border p-3.5 {{ $stepClass('Monitoring Tindak Lanjut') }}">
                        <p class="text-[11px] font-bold uppercase text-gray-400">{{ $stepNo('Monitoring Tindak Lanjut') }} · Monitoring Tindak Lanjut (MTL)</p>
                        <p class="font-bold text-gray-900">{{ max(0, (int) ($findingStats->total ?? 0) - (int) ($findingStats->closed ?? 0)) }} rekomendasi terbuka</p>
                        <a href="{{ route('tindak-lanjut.index') }}" class="text-xs text-citilinkDarkGreen hover:underline">Buka Follow Up</a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Riwayat tahap -->
        <aside class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
            <h3 class="text-sm font-black text-gray-900 mb-4">Riwayat Tahap</h3>
            <ol class="relative border-l-2 border-gray-100 ml-2 space-y-4">
                @foreach (array_reverse($engagement->stage_history ?? []) as $entry)
                    <li class="ml-4">
                        <span class="absolute -left-[7px] mt-1 w-3 h-3 rounded-full {{ $loop->first ? 'bg-citilinkDarkGreen' : 'bg-green-500' }}"></span>
                        <p class="text-sm font-bold text-gray-900">{{ $stageName($entry['stage']) }}</p>
                        <p class="text-[11px] text-gray-500">
                            {{ \Carbon\Carbon::parse($entry['at'])->locale('id')->translatedFormat('d M Y H:i') }}
                            @if (! empty($entry['by'])) · {{ $entry['by'] }} @endif
                        </p>
                    </li>
                @endforeach
            </ol>
            <p class="mt-5 pt-3 border-t border-gray-100 text-[11px] text-gray-500">
                Dibuat oleh {{ $engagement->creator->name ?? '-' }} · {{ $fmt($engagement->created_at) }}
            </p>
        </aside>
    </div>
</x-app-layout>
