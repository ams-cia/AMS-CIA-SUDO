{{-- Keterkaitan dengan Modul Lain: alur dokumen Annual Audit → SPT → … → MTL. Isi tiap baris: App\Support\EngagementModules. --}}
@php
    $plan = $engagement->auditPlan;
    $planProgress = (int) ($plan?->display_progress ?? 0);
    $attention = $modules->where('attention', true);
    $states = [
        'done' => ['Selesai', 'fa-solid fa-circle-check'],
        'current' => ['Tahap aktif', 'fa-solid fa-bolt'],
        'todo' => ['Belum', 'fa-regular fa-clock'],
        'attention' => ['Belum tuntas', 'fa-solid fa-triangle-exclamation'],
        'skipped' => ['Dilewati', 'fa-solid fa-forward'],
    ];
    // Hubungan antarmodul: apa yang diteruskan ke modul berikutnya
    $handover = [
        'SPT' => 'SPT yang disetujui membuka Audit Program',
        'Audit Program' => 'Sasaran dan prosedur Audit Program menjadi dasar KKP',
        'KKP' => 'Setiap Judul KKP menjadi temuan di DTS',
        'DTS' => 'Temuan yang disetujui Penyelia diuraikan di Laporan',
        'LHA' => $exsumApplies ? 'Laporan yang disetujui diringkas untuk Direktur Utama' : 'Laporan yang disetujui langsung menuju tindak lanjut',
        'Executive Summary' => 'Rekomendasi di Laporan bertanda tangan dipantau sampai Closed',
    ];
@endphp
<section class="eng-card">
    <div class="eng-title eng-title-split">
        <h3 class="flex items-center gap-2.5"><span class="eng-icon eng-icon-sm eng-tone-brand"><i class="fa-solid fa-diagram-project"></i></span> Keterkaitan dengan Modul Lain</h3>
        <div class="eng-summary">
            <span class="eng-chip eng-chip-done"><i class="fa-solid fa-circle-check"></i> {{ $modules->where('state', 'done')->count() }} dari {{ $modules->count() }} tahap dilewati</span>
            @if ($attention->isNotEmpty())
                <span class="eng-chip eng-chip-attention" title="Tahap sudah dilewati, tetapi dokumennya belum tuntas: {{ $attention->pluck('code')->implode(', ') }}"><i class="fa-solid fa-triangle-exclamation"></i> {{ $attention->count() }} belum tuntas</span>
            @endif
        </div>
    </div>

    <div class="eng-flow" data-stage-modules>
        <!-- Sumber -->
        <div class="eng-flow-item">
            <span class="eng-node eng-node-source"><i class="fa-solid fa-calendar-check"></i></span>
            <div class="eng-source eng-flow-source">
                <div class="min-w-0 flex-1">
                    <p class="eng-label">Sumber · Annual Audit</p>
                    @if ($plan)
                        <p class="text-sm"><a href="{{ route('audit-plans.show', $plan) }}" class="font-bold text-citilinkDarkGreen hover:underline">{{ $plan->nomor_pkpt }}</a>
                            <span class="text-xs text-gray-600">· {{ $plan->typeLabel() }} · {{ $plan->status }}</span></p>
                    @else
                        <p class="text-xs text-gray-500">Tidak terhubung ke Annual Audit.</p>
                    @endif
                </div>
                @if ($plan)
                    <div class="eng-flow-progress">
                        <span class="eng-label">Progress Annual Audit</span>
                        <div class="eng-meter" role="img" aria-label="Progress Annual Audit {{ $planProgress }}%"><span style="width: {{ $planProgress }}%"></span></div>
                        <span class="eng-meter-value">{{ $planProgress }}%</span>
                    </div>
                @endif
            </div>
        </div>
        <p class="eng-handover {{ $plan ? 'is-passed' : '' }}"><i class="fa-solid fa-arrow-down"></i> Rencana audit menjadi dasar penerbitan SPT</p>

        @foreach ($modules as $module)
            @php
                $chipKey = $module['skipped'] ? 'skipped' : ($module['attention'] ? 'attention' : $module['state']);
                [$chipLabel, $chipIcon] = $states[$chipKey];
            @endphp
            <div class="eng-flow-item">
                <span class="eng-node" data-state="{{ $module['skipped'] ? 'skipped' : $module['state'] }}" aria-hidden="true">
                    @if ($module['state'] === 'done' && ! $module['skipped'] && ! $module['attention']) <i class="fa-solid fa-check"></i> @else {{ $module['no'] }} @endif
                </span>
                <article class="eng-module" data-module="{{ $module['code'] }}" data-state="{{ $module['state'] }}" @if ($module['attention']) data-attention @endif @if ($module['skipped']) data-skipped @endif>
                    <!-- Identitas & angka utama -->
                    <div class="eng-module-id">
                        <span class="eng-module-icon"><i class="fa-solid {{ $module['icon'] }}"></i></span>
                        <div class="min-w-0">
                            <p class="eng-module-name">{{ $module['no'] }} · {{ $module['label'] }} ({{ $module['code'] }})</p>
                            @if ($module['href'])
                                <a href="{{ $module['href'] }}" class="eng-module-headline text-citilinkDarkGreen hover:underline">{{ $module['headline'] }}</a>
                            @else
                                <p class="eng-module-headline text-gray-900">{{ $module['headline'] }}</p>
                            @endif
                            @if ($module['sub'])
                                <p class="text-xs text-gray-600">{{ $module['sub'] }}</p>
                            @endif
                            @if ($module['period'])
                                <p class="eng-module-period"><i class="fa-regular fa-calendar"></i>
                                    @if ($module['period']['to'])
                                        {{ $module['period']['from'] }} – {{ $module['period']['to'] }} · {{ $module['period']['days'] ? $module['period']['days'].' hari' : 'hari yang sama' }}
                                    @else
                                        Sejak {{ $module['period']['from'] }} · {{ $module['period']['days'] ? 'sudah '.$module['period']['days'].' hari' : 'mulai hari ini' }}
                                    @endif
                                </p>
                            @endif
                        </div>
                    </div>

                    <!-- Progres dokumen -->
                    <div class="eng-module-progress">
                        @if ($module['steps'])
                            <ol class="eng-steps" style="--steps: {{ count($module['steps']) }}">
                                @foreach ($module['steps'] as $index => $step)
                                    @php $stepState = $index < $module['step'] ? 'done' : ($index === $module['step'] && $module['state'] !== 'todo' ? 'now' : 'todo'); @endphp
                                    <li data-step="{{ $stepState }}" @if ($stepState === 'now') aria-current="step" @endif><span></span>{{ $step }}</li>
                                @endforeach
                            </ol>
                        @elseif ($module['meter'])
                            @php
                                [$done, $total, $unit] = $module['meter'];
                                $percent = $total ? (int) round($done / $total * 100) : 0;
                            @endphp
                            <div class="eng-meter-head"><span><strong>{{ $done }}</strong> dari {{ $total }} {{ $unit }}</span><span class="eng-meter-value">{{ $percent }}%</span></div>
                            <div class="eng-meter" role="img" aria-label="{{ $done }} dari {{ $total }} {{ $unit }}"><span style="width: {{ $percent }}%"></span></div>
                        @endif
                        @if ($module['facts'])
                            <ul class="eng-facts">
                                @foreach ($module['facts'] as [$label, $value, $tone])
                                    <li><span class="eng-dot eng-dot-{{ $tone }}"></span><strong>{{ $value }}</strong> {{ $label }}</li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($module['team'])
                            <div class="eng-team">
                                <span class="eng-avatars">
                                    @foreach ($module['team']->take(5) as $member)
                                        <x-user-avatar :user="$member" class="h-6 w-6 rounded-full text-[9px]" title="{{ $member->name }}" />
                                    @endforeach
                                </span>
                                <span class="text-[11px] text-gray-600">{{ $module['team']->count() }} orang di tim SPT</span>
                            </div>
                        @endif
                    </div>

                    <!-- Status, yang ditunggu & tautan -->
                    <div class="eng-module-next">
                        <div class="eng-module-bar">
                            <span class="eng-chip eng-chip-{{ $chipKey }}"><i class="{{ $chipIcon }}"></i> {{ $chipLabel }}</span>
                            @if ($module['links'])
                                <div class="eng-links">
                                    @foreach ($module['links'] as [$label, $url])
                                        <a href="{{ $url }}" class="eng-link">{{ $label }} @unless (str_starts_with($label, '+'))<i class="fa-solid fa-arrow-right"></i>@endunless</a>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                        @if ($module['action'])
                            <div class="eng-wait {{ $module['mine'] ? 'is-mine' : '' }} {{ $module['late'] ? 'is-late' : '' }}">
                                @if ($module['waiting'])
                                    <x-user-avatar :user="$module['waiting']->first()" class="h-7 w-7 rounded-full text-[10px]" />
                                @else
                                    <span class="eng-wait-icon"><i class="fa-solid {{ $module['late'] ? 'fa-triangle-exclamation' : ($module['complete'] ? 'fa-check' : 'fa-circle-info') }}"></i></span>
                                @endif
                                <p class="min-w-0 text-[11px] leading-snug text-gray-600">
                                    @if ($module['waiting'])
                                        <strong class="text-gray-900">{{ $module['mine'] ? 'Giliran Anda' : $module['waiting']->first()->name }}</strong>
                                        @if (! $module['mine'] && $module['waiting']->count() > 1) <span title="{{ $module['waiting']->pluck('name')->implode(', ') }}">+{{ $module['waiting']->count() - 1 }}</span> @endif
                                        <span class="text-gray-500">({{ $module['role'] }})</span><br>
                                    @endif
                                    {{ $module['action'] }}
                                </p>
                            </div>
                        @endif
                    </div>
                </article>
            </div>
            @if (isset($handover[$module['stage']]))
                <p class="eng-handover {{ $module['state'] === 'done' ? 'is-passed' : '' }}"><i class="fa-solid fa-arrow-down"></i> {{ $handover[$module['stage']] }}</p>
            @endif
        @endforeach
    </div>
</section>
