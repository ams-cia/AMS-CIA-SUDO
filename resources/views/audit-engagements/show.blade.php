@use('App\Models\AuditEngagement')
<x-app-layout>
    @php
        $next = $engagement->nextStage();
        // Audit Program, KKP, DTS, dan Laporan hanya dibuka nama yang ada di SPT-nya
        $canOpenAudit = \App\Support\AuditAccess::canOpenEngagement($engagement, auth()->user());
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
                <form method="POST" action="{{ route('audit-engagements.destroy', $engagement) }}" data-confirm="{{ "Hapus Audit Engagement {$engagement->engagement_code}?" }}">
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

    @php
        $progress = max(0, min(100, (int) $engagement->progress));
        $ringC = 2 * M_PI * 26;
        $stepNo = fn (string $stage) => array_search($stage, array_keys(AuditEngagement::STAGES), true) + 1;
        // done = tahap sudah dilewati, current = tahap aktif, todo = belum
        $stepState = fn (string $stage) => $engagement->stageIndex() > $stepNo($stage) - 1
            ? 'done' : ($engagement->current_stage === $stage ? 'current' : 'todo');
        $stateChip = [
            'done' => ['Selesai', 'fa-solid fa-circle-check'],
            'current' => ['Tahap aktif', 'fa-solid fa-bolt'],
            'todo' => ['Belum', 'fa-regular fa-clock'],
        ];
    @endphp

    <div class="ams-eng3d space-y-6">
    <!-- Lifecycle -->
    <section class="eng-card eng-lifecycle">
        <div class="flex flex-wrap items-center justify-between gap-4 mb-5">
            <div class="flex items-center gap-4 min-w-0">
                <span class="eng-icon eng-tone-brand"><i class="fa-solid fa-route"></i></span>
                <div class="min-w-0">
                    <p class="eng-kicker">Audit Lifecycle</p>
                    <p class="text-base font-black text-gray-900 leading-snug">Current Stage: {{ $stageName($engagement->current_stage) }}</p>
                    <p class="text-xs text-gray-500">{{ $currentMeta['description'] }}</p>
                </div>
            </div>
            <div class="flex items-center gap-4">
                <div class="eng-ring" title="Progress engagement {{ $progress }}%">
                    <svg viewBox="0 0 64 64" class="w-16 h-16 -rotate-90">
                        <circle cx="32" cy="32" r="26" class="eng-ring-track" fill="none" stroke-width="7"></circle>
                        <circle cx="32" cy="32" r="26" class="eng-ring-bar" fill="none" stroke-width="7" stroke-linecap="round"
                            stroke-dasharray="{{ round($ringC, 2) }}" stroke-dashoffset="{{ round($ringC * (1 - $progress / 100), 2) }}"></circle>
                    </svg>
                    <span class="eng-ring-label">{{ $progress }}<small>%</small></span>
                </div>
                <div class="flex flex-col items-start gap-1.5">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Progress Engagement</span>
                    @include('audit-engagements.partials.status-badge', ['status' => $engagement->status])
                </div>
            </div>
        </div>

        <div class="eng-stepper-well">
            @include('audit-engagements.partials.lifecycle', ['engagement' => $engagement, 'large' => true])
        </div>

        <!-- Tahap berjalan otomatis mengikuti modul (tanpa tombol pindah tahap) -->
        @php
            $nextTrigger = [
                'SPT' => 'SPT disetujui Penanggung Jawab.',
                'Audit Program' => 'Audit Program Completed: disetujui Penanggung Jawab dan AP bertanda tangan diunggah Ketua Tim. KKP langsung dapat disusun Anggota Tim.',
                'KKP' => 'seluruh KKP engagement berstatus Reviewed.',
                'DTS' => 'seluruh temuan DTS mencapai tahap Persetujuan, atau LHP mulai disusun.',
                'LHA' => ($exsumApplies ?? false) ? 'LHP disetujui Penanggung Jawab; Penanggung Jawab lalu menyusun EXSUM di menu Laporan Audit.' : 'LHP disetujui Penanggung Jawab (selain PKPT, tahap Executive Summary dilewati).',
                'Executive Summary' => ($exsumApplies ?? false) ? 'EXSUM difinalkan Penanggung Jawab di menu Laporan Audit.' : 'LHP disetujui Penanggung Jawab.',
                'Monitoring Tindak Lanjut' => 'seluruh rekomendasi tindak lanjut berstatus Closed.',
            ][$engagement->current_stage] ?? null;
        @endphp
        <div class="eng-note mt-5 text-xs" data-auto-stage>
            @if ($next)
                <span class="eng-note-icon"><i class="fa-solid fa-wand-magic-sparkles"></i></span>
                <p class="text-gray-600">Tahap berjalan <strong>otomatis</strong>. Engagement masuk tahap <strong>{{ $stageName($next) }}</strong> setelah {{ $nextTrigger }}</p>
            @else
                <span class="eng-note-icon"><i class="fa-solid fa-flag-checkered"></i></span>
                <p class="font-semibold text-green-700">Engagement sudah ditutup.</p>
            @endif
        </div>
    </section>

    <div class="grid grid-cols-1 xl:grid-cols-[1fr_22rem] gap-6 items-start">
        <div class="space-y-6">
            <!-- Informasi engagement -->
            <section class="eng-card">
                <h3 class="eng-title"><span class="eng-icon eng-icon-sm eng-tone-brand"><i class="fa-solid fa-circle-info"></i></span> Informasi Engagement</h3>
                @php
                    try {
                        $periodDays = app(\App\Services\WorkDayCalculator::class)->countBetween($engagement->start_date, $engagement->end_date)['work_days'];
                    } catch (\Throwable $e) {
                        $periodDays = null;
                    }
                @endphp
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
                    <div class="eng-tile">
                        <span class="eng-icon eng-icon-sm eng-tone-slate"><i class="fa-solid fa-hashtag"></i></span>
                        <div class="min-w-0"><dt class="eng-label">Kode Engagement</dt><dd class="font-mono font-bold text-citilinkDarkGreen">{{ $engagement->engagement_code }}</dd></div>
                    </div>
                    <div class="eng-tile">
                        <span class="eng-icon eng-icon-sm eng-tone-blue"><i class="fa-solid fa-building"></i></span>
                        <div class="min-w-0"><dt class="eng-label">Group Divisi</dt><dd class="font-semibold text-gray-900">{{ $engagement->department->name ?? '-' }}</dd></div>
                    </div>
                    <div class="eng-tile">
                        <span class="eng-icon eng-icon-sm eng-tone-violet"><i class="fa-solid fa-user-tie"></i></span>
                        <div class="min-w-0"><dt class="eng-label">Lead Auditor</dt><dd class="font-semibold text-gray-900">{{ $engagement->lead->name ?? '-' }}</dd><dd class="text-[11px] text-gray-500 truncate" title="{{ $engagement->lead->job_title ?? '' }}">{{ $engagement->lead->job_title ?? '' }}</dd></div>
                    </div>
                    <div class="eng-tile">
                        <span class="eng-icon eng-icon-sm eng-tone-orange"><i class="fa-solid fa-calendar-days"></i></span>
                        <div class="min-w-0"><dt class="eng-label">Periode</dt><dd class="font-semibold text-gray-900">{{ $fmt($engagement->start_date) }} — {{ $fmt($engagement->end_date) }}</dd>
                            <dd class="text-[11px] text-gray-500">{{ $periodDays !== null ? $periodDays.' hari kerja (Kalender Kerja)' : 'Kalender kerja belum tersedia' }}{{ $periodDays !== null && $periodDays !== \App\Http\Controllers\AuditEngagementController::DURATION_WORK_DAYS ? ' · diubah dari standar '.\App\Http\Controllers\AuditEngagementController::DURATION_WORK_DAYS.' hari kerja' : '' }}</dd></div>
                    </div>
                </dl>
                <div class="eng-well mt-4">
                    <p class="eng-label mb-1"><i class="fa-solid fa-bullseye mr-1"></i> Tujuan & Ruang Lingkup</p>
                    <p class="text-sm leading-relaxed whitespace-pre-line {{ $engagement->objective ? 'text-gray-700' : 'text-gray-400 italic' }}">{{ $engagement->objective ?: 'Belum diisi.' }}</p>
                </div>
                @if ($engagement->notes)
                    <div class="eng-well mt-3">
                        <p class="eng-label mb-1"><i class="fa-regular fa-note-sticky mr-1"></i> Catatan</p>
                        <p class="text-sm text-gray-700 leading-relaxed whitespace-pre-line">{{ $engagement->notes }}</p>
                    </div>
                @endif
            </section>

            <!-- Modul terkait, berurutan sesuai alur engagement 1–7 -->
            @php
                $procedureTotal = (int) $procedureStats->sum();
                $procedureDone = (int) (($procedureStats['Completed'] ?? 0) + ($procedureStats['Reviewed'] ?? 0));
                $paperTotal = (int) $paperStats->sum();
                $chip = function (string $stage) use ($stepState, $stateChip) {
                    [$label, $icon] = $stateChip[$stepState($stage)];
                    return '<span class="eng-chip eng-chip-'.$stepState($stage).'"><i class="'.$icon.'"></i> '.$label.'</span>';
                };
            @endphp
            <section class="eng-card">
                <h3 class="eng-title"><span class="eng-icon eng-icon-sm eng-tone-brand"><i class="fa-solid fa-diagram-project"></i></span> Keterkaitan dengan Modul Lain</h3>
                <div class="eng-source mb-4 text-sm">
                    <span class="eng-icon eng-icon-sm eng-tone-lime"><i class="fa-solid fa-calendar-check"></i></span>
                    <div class="min-w-0">
                        <p class="eng-label">Sumber · Annual Audit</p>
                        @if ($engagement->auditPlan)
                            <a href="{{ route('audit-plans.show', $engagement->auditPlan) }}" class="font-bold text-citilinkDarkGreen hover:underline">{{ $engagement->auditPlan->nomor_pkpt }}</a>
                            <span class="text-xs text-gray-600">· {{ $engagement->auditPlan->typeLabel() }} · {{ $engagement->auditPlan->status }} · progress {{ $engagement->auditPlan->overall_progress }}%</span>
                        @else
                            <span class="text-xs text-gray-400">Tidak terhubung ke Annual Audit.</span>
                        @endif
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm" data-stage-modules>
                    <div class="eng-module" data-state="{{ $stepState('SPT') }}">
                        <div class="eng-module-head"><span class="eng-step-no">{{ $stepNo('SPT') }}</span>{!! $chip('SPT') !!}</div>
                        <p class="eng-module-name">{{ $stepNo('SPT') }} · Surat Perintah Tugas (SPT)</p>
                        @if ($spt)
                            <a href="{{ route('spt.show', $spt) }}" class="font-bold text-citilinkDarkGreen hover:underline break-all">{{ $spt->nomor_surat }}</a>
                            <p class="text-xs text-gray-600">Status {{ $spt->status }}</p>
                        @else
                            <p class="text-xs text-gray-400">Belum terhubung ke SPT.</p>
                        @endif
                    </div>
                    <div class="eng-module" data-state="{{ $stepState('Audit Program') }}">
                        <div class="eng-module-head"><span class="eng-step-no">{{ $stepNo('Audit Program') }}</span>{!! $chip('Audit Program') !!}</div>
                        <p class="eng-module-name">{{ $stepNo('Audit Program') }} · Audit Program (AP)</p>
                        <p class="font-bold text-gray-900">{{ $procedureTotal }} prosedur · {{ $procedureDone }} selesai</p>
                        <p class="text-xs text-gray-600">{{ $procedureStats['Reviewed'] ?? 0 }} ditinjau · {{ $procedureStats['In Progress'] ?? 0 }} berjalan · {{ $procedureStats['Not Started'] ?? 0 }} belum dimulai</p>
                        <div class="eng-links">
                            @if ($canOpenAudit)
                                <a href="{{ route('audit-programs.index', ['engagement' => $engagement->id]) }}" class="eng-link">Buka Audit Program <i class="fa-solid fa-arrow-right"></i></a>
                            @endif
                            @if (\App\Models\AuditProcedure::canCreateFor($engagement, auth()->user()))
                                <a href="{{ route('audit-programs.create', ['engagement' => $engagement->id]) }}" class="eng-link">+ Tambah Prosedur</a>
                            @endif
                        </div>
                    </div>
                    <div class="eng-module" data-state="{{ $stepState('KKP') }}">
                        <div class="eng-module-head"><span class="eng-step-no">{{ $stepNo('KKP') }}</span>{!! $chip('KKP') !!}</div>
                        <p class="eng-module-name">{{ $stepNo('KKP') }} · Kertas Kerja Pemeriksaan (KKP)</p>
                        <p class="font-bold text-gray-900">{{ $paperTotal }} KKP · {{ $paperStats['Reviewed'] ?? 0 }} reviewed</p>
                        <p class="text-xs text-gray-600">{{ $paperStats['In Review'] ?? 0 }} menunggu ditinjau · {{ $paperStats['In Progress'] ?? 0 }} sedang disusun</p>
                        @if ($canOpenAudit)
                            <div class="eng-links"><a href="{{ route('working-papers.index', ['engagement' => $engagement->id]) }}" class="eng-link">Buka Kertas Kerja Pemeriksaan <i class="fa-solid fa-arrow-right"></i></a></div>
                        @endif
                    </div>
                    <div class="eng-module" data-state="{{ $stepState('DTS') }}">
                        <div class="eng-module-head"><span class="eng-step-no">{{ $stepNo('DTS') }}</span>{!! $chip('DTS') !!}</div>
                        <p class="eng-module-name">{{ $stepNo('DTS') }} · Daftar Temuan Sementara (DTS)</p>
                        <p class="font-bold text-gray-900">{{ (int) ($findingStats->total ?? 0) }} temuan</p>
                        <p class="text-xs text-gray-600">{{ (int) ($findingStats->responded ?? 0) }} ditanggapi Group Divisi · {{ (int) ($findingStats->closed ?? 0) }} closed</p>
                        @if ($canOpenAudit)
                            <div class="eng-links"><a href="{{ route('findings.index') }}" class="eng-link">Buka Daftar Temuan Sementara <i class="fa-solid fa-arrow-right"></i></a></div>
                        @endif
                    </div>
                    <div class="eng-module" data-state="{{ $stepState('LHA') }}">
                        <div class="eng-module-head"><span class="eng-step-no">{{ $stepNo('LHA') }}</span>{!! $chip('LHA') !!}</div>
                        <p class="eng-module-name">{{ $stepNo('LHA') }} · Laporan Hasil Audit (LHA)</p>
                        <p class="font-bold text-gray-900">{{ $spt?->lhps_count ?? 0 }} laporan</p>
                        @if ($canOpenAudit)
                            <div class="eng-links"><a href="{{ route('lhps.index') }}" class="eng-link">Buka Laporan Audit <i class="fa-solid fa-arrow-right"></i></a></div>
                        @endif
                    </div>
                    <div class="eng-module" data-state="{{ $stepState('Executive Summary') }}">
                        <div class="eng-module-head"><span class="eng-step-no">{{ $stepNo('Executive Summary') }}</span>{!! $chip('Executive Summary') !!}</div>
                        <p class="eng-module-name">{{ $stepNo('Executive Summary') }} · Executive Summary (EXSUM)</p>
                        @if ($exsum ?? null)
                            <p class="font-bold text-gray-900">{{ $exsum->nomor }}</p>
                            <p class="text-xs text-gray-600">Status {{ $exsum->statusMeta()['label'] }} · {{ collect($exsum->ratingCounts())->map(fn ($n, $r) => $n.' '.$r)->implode(' · ') }}</p>
                            @if ($canOpenAudit)
                                <div class="eng-links"><a href="{{ route('exsums.show', $exsum) }}" class="eng-link">Buka EXSUM <i class="fa-solid fa-arrow-right"></i></a></div>
                            @endif
                        @elseif ($exsumApplies ?? false)
                            <p class="text-xs text-gray-500">Ringkasan eksekutif PKPT untuk Direktur Utama, disusun Penanggung Jawab di menu Laporan Audit setelah LHP disetujui (rating temuan &amp; lesson learned). Tahap selesai saat EXSUM difinalkan.</p>
                            @if ($canOpenAudit)
                                <div class="eng-links"><a href="{{ route('lhps.index') }}" class="eng-link">Buka Laporan Audit <i class="fa-solid fa-arrow-right"></i></a></div>
                            @endif
                        @else
                            <p class="text-xs text-gray-500">EXSUM hanya untuk audit PKPT. Jenis audit ini melewati tahap Executive Summary; tahap selesai bersama persetujuan LHP.</p>
                        @endif
                    </div>
                    <div class="eng-module sm:col-span-2" data-state="{{ $stepState('Monitoring Tindak Lanjut') }}">
                        <div class="eng-module-head"><span class="eng-step-no">{{ $stepNo('Monitoring Tindak Lanjut') }}</span>{!! $chip('Monitoring Tindak Lanjut') !!}</div>
                        <p class="eng-module-name">{{ $stepNo('Monitoring Tindak Lanjut') }} · Monitoring Tindak Lanjut (MTL)</p>
                        <p class="font-bold text-gray-900">{{ max(0, (int) ($findingStats->total ?? 0) - (int) ($findingStats->closed ?? 0)) }} rekomendasi terbuka</p>
                        <div class="eng-links"><a href="{{ route('tindak-lanjut.index') }}" class="eng-link">Buka Follow Up <i class="fa-solid fa-arrow-right"></i></a></div>
                    </div>
                </div>
            </section>
        </div>

        <!-- Riwayat tahap -->
        <aside class="eng-card">
            <h3 class="eng-title"><span class="eng-icon eng-icon-sm eng-tone-blue"><i class="fa-solid fa-clock-rotate-left"></i></span> Riwayat Tahap</h3>
            <ol class="eng-timeline">
                @forelse (array_reverse($engagement->stage_history ?? []) as $entry)
                    <li class="eng-timeline-item {{ $loop->first ? 'is-latest' : '' }}">
                        <span class="eng-timeline-dot"></span>
                        <p class="text-sm font-bold text-gray-900 leading-snug">{{ $stageName($entry['stage']) }}</p>
                        <p class="text-[11px] text-gray-500 mt-0.5">
                            <i class="fa-regular fa-clock mr-0.5"></i> {{ \Carbon\Carbon::parse($entry['at'])->locale('id')->translatedFormat('d M Y H:i') }}
                            @if (! empty($entry['auto'])) · <span class="text-citilinkDarkGreen font-semibold"><i class="fa-solid fa-wand-magic-sparkles"></i> Otomatis</span>
                            @elseif (! empty($entry['by'])) · {{ $entry['by'] }} @endif
                        </p>
                    </li>
                @empty
                    <li class="text-xs text-gray-400">Belum ada riwayat tahap.</li>
                @endforelse
            </ol>
            <p class="mt-5 pt-3 border-t border-gray-100 text-[11px] text-gray-500">
                <i class="fa-solid fa-user-pen mr-1"></i> Dibuat oleh {{ $engagement->creator->name ?? '-' }} · {{ $fmt($engagement->created_at) }}
            </p>
        </aside>
    </div>
    </div>
</x-app-layout>
