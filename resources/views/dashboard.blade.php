@use('App\Models\RiskAssessment')
@use('App\Support\Risk\RiskPalette')
{{-- Dashboard bergaya "bento" (kartu lembut bersudut besar, angka besar tipis, pil progres, kartu gelap untuk tugas).
     Isi & data tetap dari DashboardController; hanya tampilan yang dirancang ulang. CSS: blok "DASHBOARD BENTO" di app.css --}}
<x-app-layout>
    <x-slot name="header">Dashboard</x-slot>

    @php
        // Daftar Annual Audit dibuka dengan tahun yang sama seperti dashboard (Semua Tahun bila belum dipilih)
        $planUrl = fn (?string $status = null) => route('audit-plans.index', array_filter(['status' => $status]) + ['year' => $year ?? \App\Http\Controllers\AuditPlanController::ALL_YEARS]);
        $pct = fn ($part, $whole) => $whole ? (int) round($part / $whole * 100) : 0;
        $user = Auth::user();
        $pendingTotal = $pendingList['total'] ?? 0;

        // [judul, nilai, warna (dash-*), ikon, keterangan kiri, keterangan kanan, tautan, indikator [jenis, persen, label]]
        $planCards = [
            ['TOTAL AUDIT PLAN', $totalPlans, 'slate', 'fa-solid fa-calendar-check',
                $year ? 'FY '.$year : 'Semua tahun', 'Lihat semua', $planUrl(), null],
            ['COMPLETED AUDIT', $completedPlans, 'green', 'fa-solid fa-circle-check',
                $completionRate.'% completion rate', 'Completed', $planUrl('Completed'), ['ring', $completionRate]],
            ['ONGOING AUDIT', $ongoingPlans, 'blue', 'fa-regular fa-clock',
                'Rata-rata progress '.$ongoingProgress.'% (tahap engagement)', 'In Progress', $planUrl('In Progress'), ['bar', $ongoingProgress, 'Progress']],
            ['PLANNED AUDIT', $plannedPlans, 'violet', 'fa-regular fa-calendar-plus',
                'Belum ada engagement berjalan', 'Belum berjalan', $planUrl('Planned'), ['bar', $pct($plannedPlans, $totalPlans), 'Dari total']],
        ];
        $findingCards = [
            ['OPEN FINDINGS', $openFindings, 'blue', 'fa-solid fa-magnifying-glass-chart',
                'Belum closed, dari '.$totalFindings.' temuan', null, route('findings.index'), ['bar', $pct($openFindings, $totalFindings), 'Dari total']],
            ['HIGH RISK FINDINGS', $highCriticalFindings, 'orange', 'fa-solid fa-triangle-exclamation',
                'High risk yang belum closed', $highCriticalOverdue.' overdue', route('findings.index'), ['bar', $pct($highCriticalFindings, $openFindings), 'Dari open']],
            ['OVERDUE FINDINGS', $overdueFindings, 'red', 'fa-solid fa-circle-exclamation',
                'Melewati target penyelesaian', $overdueFindings ? 'Perlu tindakan' : 'Tidak ada', route('tindak-lanjut.index'), ['bar', $pct($overdueFindings, $openFindings), 'Dari open']],
            ['FINDINGS CLOSED', $closedFindings, 'green', 'fa-solid fa-rotate-right',
                $closureRate.'% closure rate', null, route('findings.index'), ['ring', $closureRate]],
        ];

        // Cincin progres SVG kecil (gradien sesuai warna kartu)
        $ring = function (int $percent, string $tone, int $size = 52, int $stroke = 6, bool $label = true) {
            $r = ($size - $stroke) / 2;
            $c = 2 * M_PI * $r;
            $offset = $c * (1 - max(0, min(100, $percent)) / 100);
            $id = 'ring-'.$tone.'-'.uniqid();

            return '<svg class="dash-ring" width="'.$size.'" height="'.$size.'" viewBox="0 0 '.$size.' '.$size.'" role="img" aria-label="'.$percent.'%">'
                .'<defs><linearGradient id="'.$id.'" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" class="dash-stop-a dash-'.$tone.'"/><stop offset="100%" class="dash-stop-b dash-'.$tone.'"/></linearGradient></defs>'
                .'<circle cx="'.($size / 2).'" cy="'.($size / 2).'" r="'.$r.'" class="dash-ring-track" stroke-width="'.$stroke.'" fill="none"/>'
                .'<circle cx="'.($size / 2).'" cy="'.($size / 2).'" r="'.$r.'" stroke="url(#'.$id.')" stroke-width="'.$stroke.'" fill="none" stroke-linecap="round"'
                .' stroke-dasharray="'.round($c, 2).'" stroke-dashoffset="'.round($offset, 2).'" transform="rotate(-90 '.($size / 2).' '.($size / 2).')" class="dash-ring-value"/>'
                .($label ? '<text x="50%" y="50%" dominant-baseline="central" text-anchor="middle" class="dash-ring-text">'.$percent.'%</text>' : '')
                .'</svg>';
        };

        // Angka besar di header (kanan) & baris pil progres (bawah)
        $bigNumbers = [
            ['Annual Audit', $totalPlans, 'fa-solid fa-calendar-check', $planUrl(), false],
            ['Temuan Terbuka', $openFindings, 'fa-solid fa-magnifying-glass-chart', route('findings.index'), false],
            ['Engagement', $pipeline['total'], 'fa-solid fa-diagram-project', route('audit-engagements.index'), false],
            ['Menunggu Anda', $pendingTotal, 'fa-solid fa-bell', '#dash-pending', $pendingTotal > 0],
        ];
        $pills = [
            ['Audit Completion Rate', $completionRate.'%', 'is-solid', max(14, $completionRate)],
            ['Rata-rata Progress', $averageProgress.'%', 'is-lime', max(14, $averageProgress)],
            ['Closure Temuan', $closureRate.'%', 'is-sky', max(14, $closureRate)],
            ['Overdue', $overdueFindings.' temuan', $overdueFindings ? 'is-alert' : 'is-outline', 12],
        ];

        // Tindak lanjut temuan: segmen pil per status (urutan & warna tetap)
        $followSegments = [
            ['Closed', $statusChart['Closed'] ?? 0, 'is-solid'],
            ['In Progress', $statusChart['In Progress'] ?? 0, 'is-lime'],
            ['Open', $statusChart['Open'] ?? 0, 'is-sky'],
            ['Overdue', $statusChart['Overdue'] ?? 0, 'is-alert'],
        ];

        // Cincin besar bergaris (tick) untuk Audit Completion Rate
        $ticks = 60;
        $tickOn = (int) round($completionRate / 100 * $ticks);
    @endphp

    <div class="ams-dashboard">
        <span class="dash-blob dash-blob-a" aria-hidden="true"></span>
        <span class="dash-blob dash-blob-b" aria-hidden="true"></span>

        {{-- ================= Header: sapaan, angka besar, pil progres & filter tahun ================= --}}
        <section class="dash-hero" aria-label="Ringkasan dashboard">
            <div class="flex flex-wrap items-start justify-between gap-x-8 gap-y-5">
                <div class="min-w-0 max-w-2xl">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                        <p class="dash-eyebrow"><i class="fa-solid fa-chart-line"></i> Internal Audit Dashboard</p>
                        {{-- Jam langsung (waktu perangkat pengguna); teks awal WIB dari server --}}
                        <span class="dash-clock" x-data="{ t: '' }" x-init="const tick = () => t = new Date().toLocaleString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' }); tick(); setInterval(tick, 15000)">
                            <span class="dash-clock-dot" aria-hidden="true"></span>
                            <span x-text="t">{{ now()->setTimezone('Asia/Jakarta')->locale('id')->translatedFormat('l, j F Y H.i') }}</span>
                        </span>
                    </div>
                    <h1 class="dash-hello">Selamat datang, <span>{{ $user->name }}</span></h1>
                    <p class="dash-hello-sub">
                        @if ($totalPlans)
                            @if ($ownOnly)
                                {{ ucfirst($yearLabel) }}, Anda terlibat di <strong>{{ $totalPlans }}</strong> Annual Audit,
                                <strong>{{ $completedPlans }}</strong> di antaranya sudah selesai.
                            @else
                                {{ ucfirst($yearLabel) }}, Internal Audit menyelesaikan <strong>{{ $completedPlans }}</strong> dari
                                <strong>{{ $totalPlans }}</strong> Annual Audit.
                            @endif
                        @else
                            Belum ada Annual Audit untuk {{ $yearLabel }}.
                        @endif
                        Saat ini ada <strong>{{ $openFindings }}</strong> temuan yang belum closed,
                        <strong>{{ $overdueFindings }}</strong> di antaranya melewati target.
                    </p>
                    <a href="#dash-pending" class="dash-chip {{ $pendingTotal ? 'dash-chip-alert' : '' }}">
                        <i class="fa-solid fa-bell"></i> {{ $pendingTotal }} menunggu persetujuan Anda
                    </a>
                </div>

                <div class="dash-bignums">
                    @foreach ($bigNumbers as [$label, $value, $icon, $url, $alert])
                        <a href="{{ $url }}" class="dash-bignum {{ $alert ? 'is-alert' : '' }}" style="animation-delay: {{ $loop->index * 60 }}ms">
                            <span class="dash-bignum-label"><i class="{{ $icon }}"></i> {{ $label }}</span>
                            <span class="dash-bignum-value" data-countup="{{ (int) $value }}">{{ $value }}</span>
                        </a>
                    @endforeach
                </div>
            </div>

            <div class="mt-6 flex flex-col xl:flex-row xl:items-end gap-4">
                <div class="dash-pills flex-1 min-w-0">
                    @foreach ($pills as [$label, $value, $style, $grow])
                        <div class="dash-pill-item" style="flex-grow: {{ $grow }}">
                            <span class="dash-pill-label">{{ $label }}</span>
                            <span class="dash-pill {{ $style }}">{{ $value }}</span>
                        </div>
                    @endforeach
                </div>
                {{-- Default semua tahun; memilih tahun memfilter angka & grafik Annual Audit serta heatmap risiko --}}
                <form method="GET" action="{{ route('dashboard') }}" class="dash-filter self-start xl:self-auto">
                    <i class="fa-regular fa-calendar"></i>
                    <label for="dashboard-year">Tahun Annual Audit</label>
                    <select id="dashboard-year" name="year" onchange="this.form.submit()">
                        <option value="" @selected($year === null)>Semua Tahun</option>
                        @foreach ($years as $option)
                            <option value="{{ $option }}" @selected($option === $year)>{{ $option }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
        </section>

        {{-- ================= Bento A: profil, pipeline, completion, tindak lanjut ================= --}}
        <div class="grid grid-cols-1 md:grid-cols-2 2xl:grid-cols-4 gap-5 mb-5">
            {{-- Profil pengguna --}}
            <div class="dash-card dash-profile" style="animation-delay: 40ms">
                <x-user-avatar :user="$user" class="dash-profile-photo" />
                <a href="{{ route('audit-bank.index') }}" class="dash-round dash-round-glass" title="Buka Audit Bank" aria-label="Buka Audit Bank"><i class="fa-solid fa-arrow-right dash-ne"></i></a>
                <div class="dash-profile-info">
                    <div class="min-w-0">
                        <p class="dash-profile-name">{{ $user->name }}</p>
                        <p class="dash-profile-role">{{ $user->job_title ?: ($user->getRoleNames()->first() ?? 'Internal Audit') }}</p>
                    </div>
                    <a href="#dash-pending" class="dash-profile-badge {{ $pendingTotal ? 'is-alert' : '' }}" title="Dokumen yang menunggu persetujuan Anda">
                        <i class="fa-solid fa-bell"></i> {{ $pendingTotal }}
                    </a>
                </div>
            </div>

            {{-- Audit Pipeline: batang tipis bertitik per tahap --}}
            <div class="dash-card dash-panel" data-dash-pipeline style="animation-delay: 90ms">
                <div class="dash-card-head">
                    <h3>Audit Pipeline</h3>
                    <a href="{{ route('audit-engagements.index') }}" class="dash-round" title="Audit Engagement" aria-label="Buka Audit Engagement"><i class="fa-solid fa-arrow-right dash-ne"></i></a>
                </div>
                <div class="flex items-end gap-2">
                    <span class="dash-big" data-countup="{{ $pipeline['total'] }}">{{ $pipeline['total'] }}</span>
                    <span class="dash-big-unit">engagement{{ $ownOnly ? ' di SPT Anda' : '' }}<br>sudah mencapai tiap tahap{{ $year ? ' · '.$year : '' }}</span>
                </div>
                <div class="dash-stages">
                    @foreach ($pipeline['stages'] as $stage)
                        @php
                            $height = $stage['count'] ? max(16, (int) round($stage['count'] / $pipeline['max'] * 100)) : 8;
                            // Sorot tahap tempat engagement paling banyak berada saat ini
                            $peak = $stage['current'] && $stage['current'] === $pipeline['maxCurrent'];
                        @endphp
                        <div class="dash-stage {{ $peak ? 'is-peak' : '' }} {{ $stage['count'] ? '' : 'is-empty' }}" title="{{ $stage['label'] }}: {{ $stage['count'] }} engagement sudah mencapai · {{ $stage['current'] }} saat ini di tahap ini">
                            <div class="dash-stage-track">
                                <span style="height: {{ $height }}%">
                                    @if ($peak)
                                        <em class="dash-stage-tag" title="saat ini di tahap ini">{{ $stage['current'] }}</em>
                                    @endif
                                </span>
                            </div>
                            <span class="dash-stage-code">{{ $stage['code'] }}</span>
                            <span class="dash-stage-count">{{ $stage['count'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Audit Completion Rate: cincin bergaris --}}
            <div class="dash-card dash-panel" style="animation-delay: 140ms">
                <div class="dash-card-head">
                    <h3>Audit Completion Rate</h3>
                    <a href="{{ $planUrl() }}" class="dash-round" title="Annual Audit" aria-label="Buka Annual Audit"><i class="fa-solid fa-arrow-right dash-ne"></i></a>
                </div>
                <div class="dash-dial" role="img" aria-label="Audit Completion Rate {{ $completionRate }}%">
                    <svg viewBox="0 0 160 160" aria-hidden="true">
                        @for ($i = 0; $i < $ticks; $i++)
                            <line x1="80" y1="8" x2="80" y2="{{ $i % 5 === 0 ? 22 : 18 }}" transform="rotate({{ $i * 6 }} 80 80)" class="{{ $i < $tickOn ? 'is-on' : '' }}" style="--t: {{ $i }}" />
                        @endfor
                        <circle cx="80" cy="80" r="50" class="dash-dial-face" />
                    </svg>
                    <span class="dash-dial-label">
                        <strong>{{ $completionRate }}%</strong>
                        <small>Completion</small>
                    </span>
                </div>
                <div class="flex items-center justify-center gap-2 mt-1">
                    <a href="{{ $planUrl('Completed') }}" class="dash-mini-btn is-solid"><i class="fa-solid fa-check"></i> {{ $completedPlans }} Completed</a>
                    <a href="{{ $planUrl('In Progress') }}" class="dash-mini-btn"><i class="fa-regular fa-clock"></i> {{ $ongoingPlans }} In Progress</a>
                </div>
            </div>

            {{-- Tindak lanjut temuan: pil tersegmen per status --}}
            <div class="dash-card dash-panel" style="animation-delay: 190ms">
                <div class="dash-card-head">
                    <h3>Tindak Lanjut Temuan</h3>
                    <span class="dash-big dash-big-sm">{{ $closureRate }}%</span>
                </div>
                <p class="text-[11px] text-gray-500 -mt-1 mb-4">{{ $closedFindings }} dari {{ $totalFindings }} temuan Closed</p>
                @if ($totalFindings)
                    <div class="dash-segments">
                        @foreach ($followSegments as [$label, $count, $style])
                            <div class="dash-segment" style="flex-grow: {{ max(1, $count) }}">
                                <span class="dash-segment-pct">{{ $pct($count, $totalFindings) }}%</span>
                                <span class="dash-pill {{ $style }}" title="{{ $label }}: {{ $count }}">{{ $count ?: '' }}</span>
                            </div>
                        @endforeach
                    </div>
                    <dl class="mt-4 grid grid-cols-2 gap-x-4 gap-y-1.5 text-[11px]">
                        @foreach ($followSegments as [$label, $count, $style])
                            <div class="flex items-center justify-between gap-2">
                                <dt class="flex items-center gap-1.5 text-gray-500"><span class="dash-dot {{ $style }}"></span>{{ $label }}</dt>
                                <dd class="font-bold text-gray-800 tabular-nums">{{ $count }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @else
                    <p class="py-6 text-center text-xs text-gray-400">Belum ada temuan untuk dipantau.</p>
                @endif
                <a href="{{ route('tindak-lanjut.index') }}" class="dash-link mt-4">Follow Up (MTL) <i class="fa-solid fa-arrow-right"></i></a>
            </div>
        </div>

        {{-- ================= KPI Annual Audit & Temuan ================= --}}
        @foreach ([$planCards, $findingCards] as $cards)
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 {{ $loop->last ? 'mb-5' : 'mb-4' }}">
                @foreach ($cards as [$title, $value, $tone, $icon, $left, $right, $url, $meter])
                    <a href="{{ $url }}" class="dash-card dash-kpi dash-{{ $tone }} group" style="animation-delay: {{ 220 + ($loop->parent->index * 4 + $loop->index) * 40 }}ms">
                        <div class="flex justify-between items-start gap-3">
                            <div class="min-w-0">
                                <h3 class="dash-kpi-title"><span class="dash-kpi-icon"><i class="{{ $icon }}"></i></span>{{ $title }}</h3>
                                <div class="dash-value" data-countup="{{ (int) $value }}">{{ $value }}</div>
                            </div>
                            @if (($meter[0] ?? null) === 'ring')
                                {!! $ring((int) $meter[1], $tone) !!}
                            @else
                                <span class="dash-round dash-round-sm" aria-hidden="true"><i class="fa-solid fa-arrow-right dash-ne"></i></span>
                            @endif
                        </div>
                        @if (($meter[0] ?? null) === 'bar')
                            <div class="mt-3">
                                <div class="flex justify-between text-[10px] font-semibold text-gray-400 mb-1"><span>{{ $meter[2] }}</span><span>{{ $meter[1] }}%</span></div>
                                <div class="dash-bar"><span style="width: {{ max(0, min(100, $meter[1])) }}%"></span></div>
                            </div>
                        @endif
                        <div class="mt-3 flex justify-between items-center gap-2 text-[11px]">
                            <span class="text-gray-500 font-medium">{{ $left }}</span>
                            @if ($right)
                                <span class="dash-tag">{{ $right }}</span>
                            @endif
                        </div>
                    </a>
                @endforeach
            </div>
        @endforeach

        {{-- ================= Bento B: overdue, upcoming, menunggu persetujuan ================= --}}
        <div class="grid grid-cols-1 md:grid-cols-2 2xl:grid-cols-4 gap-5 mb-5">
            {{-- Temuan yang melewati target --}}
            <div class="dash-card dash-panel flex flex-col">
                <div class="dash-card-head">
                    <div>
                        <h3>Overdue Action Plans</h3>
                        <p>Temuan yang melewati target penyelesaian</p>
                    </div>
                    <a href="{{ route('tindak-lanjut.index') }}" class="dash-round" title="Lihat semua" aria-label="Lihat semua temuan overdue"><i class="fa-solid fa-arrow-right dash-ne"></i></a>
                </div>
                <div class="flex-1 flex flex-col">
                    @forelse ($overdueList as $finding)
                        @php $late = $finding->target_selesai ? \App\Support\Overdue::late($finding->target_selesai) : null; @endphp
                        <a href="{{ route('findings.show', $finding) }}" class="dash-acc-row group">
                            <span class="dash-acc-icon"><i class="fa-solid fa-triangle-exclamation"></i></span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-xs font-bold text-gray-900 group-hover:text-red-700 transition truncate">{{ $finding->title }}</span>
                                <span class="block text-[10px] text-gray-500">{{ $finding->department->name ?? '-' }} · {{ $finding->risk_level }}</span>
                                <span class="dash-late">{{ $late !== null ? 'Lewat '.$late : 'Overdue' }}</span>
                            </span>
                            <i class="fa-solid fa-chevron-right text-[10px] text-gray-400 group-hover:translate-x-0.5 transition"></i>
                        </a>
                    @empty
                        <div class="my-auto py-8 text-center">
                            <span class="dash-empty-check"><i class="fa-regular fa-circle-check"></i></span>
                            <p class="mt-3 text-sm text-gray-400">Tidak ada temuan yang melewati target.</p>
                        </div>
                    @endforelse
                </div>
            </div>

            {{-- Annual Audit yang akan dimulai: strip tanggal + agenda --}}
            <div class="dash-card dash-panel md:col-span-2 md:order-first 2xl:order-none flex flex-col">
                <div class="dash-card-head">
                    <div>
                        <h3>Upcoming Audits</h3>
                        <p>Annual Audit terdekat yang akan dimulai</p>
                    </div>
                    <div class="flex items-center gap-2">
                        @if ($upcomingPlans->isNotEmpty())
                            <span class="dash-tag">{{ $upcomingPlans->first()->start_date->locale('id')->translatedFormat('F Y') }}</span>
                        @endif
                        <a href="{{ route('audit-plans.index') }}" class="dash-round" title="Lihat semua" aria-label="Lihat semua Annual Audit"><i class="fa-solid fa-arrow-right dash-ne"></i></a>
                    </div>
                </div>
                @if ($upcomingPlans->isNotEmpty())
                    <div class="dash-days">
                        @foreach ($upcomingPlans as $plan)
                            <span class="dash-day {{ $loop->first ? 'is-active' : '' }}">
                                <small>{{ $plan->start_date->locale('id')->translatedFormat('D') }}</small>
                                <strong>{{ $plan->start_date->format('d') }}</strong>
                            </span>
                        @endforeach
                    </div>
                @endif
                <div class="flex-1 flex flex-col">
                    @forelse ($upcomingPlans as $plan)
                        <a href="{{ route('audit-plans.index', ['detail' => $plan->id]) }}" class="dash-agenda group">
                            <span class="dash-agenda-time">{{ $plan->start_date->locale('id')->translatedFormat('d M Y') }}</span>
                            <span class="dash-agenda-card {{ $loop->first ? 'is-dark' : '' }}">
                                <span class="min-w-0 flex-1">
                                    <span class="block text-[10px] font-mono font-bold dash-agenda-code">{{ $plan->nomor_pkpt }}</span>
                                    <span class="block text-xs font-bold truncate">{{ $plan->title }}</span>
                                    <span class="block text-[10px] dash-agenda-meta">{{ $plan->division->name ?? '-' }} · {{ $plan->status }}</span>
                                </span>
                                <i class="fa-solid fa-arrow-right text-[10px] opacity-60 group-hover:translate-x-0.5 transition"></i>
                            </span>
                        </a>
                    @empty
                        <div class="my-auto py-8 text-center">
                            <span class="dash-empty-check dash-empty-slate"><i class="fa-regular fa-calendar"></i></span>
                            <p class="mt-3 text-sm text-gray-400">Tidak ada Annual Audit yang akan dimulai.</p>
                        </div>
                    @endforelse
                </div>
            </div>

            {{-- Dokumen yang menunggu persetujuan Anda (kartu gelap) --}}
            <div id="dash-pending" class="dash-card dash-dark flex flex-col" data-dash-pending>
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3>Menunggu Persetujuan Anda</h3>
                        <p>Dokumen yang menunggu tinjauan / persetujuan sesuai peran Anda di SPT</p>
                    </div>
                    <span class="dash-dark-count {{ $pendingTotal ? 'is-alert' : '' }}">{{ $pendingTotal }}</span>
                </div>
                <div class="mt-4 flex-1 flex flex-col gap-1.5">
                    @forelse ($pendingList['items'] as $item)
                        <a href="{{ $item['url'] }}" class="dash-task group">
                            <span class="dash-task-icon"><i class="{{ $item['icon'] }}"></i></span>
                            <span class="flex-1 min-w-0">
                                <span class="block text-xs font-bold text-white truncate">{{ $item['menu'] }}</span>
                                <span class="block text-[10px] text-emerald-100/70">{{ $item['count'] }} {{ $item['unit'] }} menunggu Anda</span>
                            </span>
                            <span class="dash-task-check">{{ $item['count'] }}</span>
                        </a>
                    @empty
                        <div class="my-auto py-8 text-center">
                            <span class="dash-task-done"><i class="fa-solid fa-check"></i></span>
                            <p class="mt-3 text-sm text-emerald-100/80">Tidak ada dokumen yang menunggu persetujuan Anda.</p>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- ================= Grafik & risiko ================= --}}
        @php $donutWide = (bool) $risk; @endphp
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-5">
            <div class="dash-card dash-panel md:col-span-2 flex flex-col min-h-[360px]">
                <div class="dash-card-head">
                    <div>
                        @if ($year)
                            <h3>Annual Audit per Bulan &mdash; {{ $year }}</h3>
                            <p>Jumlah Annual Audit menurut bulan rencana mulai dan statusnya</p>
                        @else
                            <h3>Annual Audit per Tahun</h3>
                            <p>Jumlah Annual Audit menurut tahun dan statusnya</p>
                        @endif
                    </div>
                    <span class="dash-tag">{{ $year ? 'FY '.$year : 'Semua Tahun' }}</span>
                </div>
                @if ($totalPlans)
                    <div class="flex-1 min-h-[16rem] w-full relative"><canvas id="auditProgressChart" role="img" aria-label="Jumlah Annual Audit per {{ $year ? 'bulan' : 'tahun' }} menurut status"></canvas></div>
                @else
                    <p class="flex-1 flex items-center justify-center text-sm text-gray-400">Belum ada Annual Audit untuk {{ $yearLabel }}.</p>
                @endif
            </div>

            @if ($risk)
                {{-- Risk Heatmap: jumlah risiko Risk Assessment per sel Likelihood × Impact --}}
                <div class="dash-card dash-panel md:col-span-2 flex flex-col">
                    <div class="dash-card-head">
                        <div>
                            <h3>Risk Heatmap {{ $year ?? 'Semua Tahun' }}</h3>
                            <p>{{ $risk['total'] }} risiko. Angka besar = Risk Score, angka dalam lingkaran = jumlah risiko.</p>
                        </div>
                        <a href="{{ route('risk-assessments.dashboard', array_filter(['year' => $year])) }}" class="dash-round" title="Dashboard Risk" aria-label="Buka Dashboard Risk"><i class="fa-solid fa-arrow-right dash-ne"></i></a>
                    </div>

                    <div class="grid grid-cols-[auto_repeat(5,minmax(0,1fr))] gap-1.5 items-center flex-1">
                        @foreach (array_reverse(RiskAssessment::LIKELIHOOD, true) as $l => $likelihood)
                            <span class="text-[10px] text-gray-500 text-right pr-1">{{ $l }}</span>
                            @foreach (RiskAssessment::IMPACT as $i => $impact)
                                @php
                                    $score = $l * $i;
                                    $cellLevel = RiskAssessment::levelForScore($score);
                                    $cellCount = $risk['cells'][$l][$i] ?? 0;
                                @endphp
                                <span title="{{ $likelihood['label'] }} × {{ $impact['label'] }} = {{ $score }} ({{ $cellLevel }}) — {{ $cellCount }} risiko"
                                    class="dash-heat-cell h-10 border flex flex-col items-center justify-center text-xs font-bold {{ RiskPalette::level($cellLevel)['cell'] }}">
                                    <span>{{ $score }}</span>
                                    @if ($cellCount)
                                        <span class="min-w-[1rem] h-4 px-1 rounded-full bg-white border border-current text-[9px] leading-none flex items-center justify-center">{{ $cellCount }}</span>
                                    @endif
                                </span>
                            @endforeach
                        @endforeach
                        <span></span>
                        @foreach (RiskAssessment::IMPACT as $i => $impact)
                            <span class="text-[10px] text-gray-500 text-center">{{ $i }}</span>
                        @endforeach
                    </div>
                    <p class="mt-1 text-[10px] text-gray-400 text-center">Baris = Likelihood, kolom = Impact</p>

                    <div class="flex flex-wrap text-[10px] gap-x-3 gap-y-1 mt-3 text-gray-600 font-bold">
                        @foreach ($risk['levels'] as $level => $range)
                            <span class="dash-tag !normal-case"><span class="w-2.5 h-2.5 rounded-full {{ RiskPalette::level($level)['dot'] }}"></span>{{ $level }} {{ $range['min'] }}–{{ $range['max'] }}</span>
                        @endforeach
                    </div>
                </div>
            @endif

            @foreach ([
                ['riskLevelChart', 'Temuan per Risk Level', 'Sebaran seluruh temuan menurut tingkat risiko', $severityChart, ['#dc2626', '#f97316', '#eab308', '#22c55e']],
                ['statusChart', 'Temuan per Status', 'Status tindak lanjut seluruh temuan', $statusChart, ['#38bdf8', '#a3e635', '#ef4444', '#047857']],
            ] as [$canvas, $title, $subtitle, $data, $colors])
                <div class="dash-card dash-panel flex flex-col {{ $donutWide ? 'md:col-span-1 xl:col-span-2' : '' }}">
                    <div class="dash-card-head">
                        <div>
                            <h3>{{ $title }}</h3>
                            <p>{{ $subtitle }}</p>
                        </div>
                    </div>
                    @if ($totalFindings)
                        <div class="flex-1 flex {{ $donutWide ? 'flex-col 2xl:flex-row' : 'flex-col' }} items-center gap-5">
                            <div class="h-44 w-44 shrink-0 relative"><canvas id="{{ $canvas }}" role="img" aria-label="{{ $title }}"></canvas></div>
                            {{-- Angka tiap kategori ditulis juga sebagai teks, tidak hanya warna --}}
                            <dl class="w-full flex-1 grid grid-cols-2 {{ $donutWide ? '2xl:grid-cols-1' : '' }} gap-2 text-xs">
                                @foreach ($data as $label => $count)
                                    <div class="dash-legend-item">
                                        <dt class="flex items-center gap-1.5 text-gray-600"><span class="w-2.5 h-2.5 rounded-full" style="background: {{ $colors[$loop->index] ?? '#94a3b8' }}"></span>{{ $label }}</dt>
                                        <dd class="font-black text-gray-900 tabular-nums">{{ $count }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        </div>
                    @else
                        <p class="flex-1 flex items-center justify-center text-sm text-gray-400 py-10">Belum ada temuan.</p>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof Chart === 'undefined') return;

            const dark = document.documentElement.classList.contains('dark');
            const ink = dark ? '#cbd5e1' : '#475569';
            const legend = { position: 'bottom', labels: { boxWidth: 8, boxHeight: 8, usePointStyle: true, pointStyle: 'circle', color: ink, font: { size: 11, family: 'Inter' } } };
            const tooltip = { backgroundColor: dark ? '#0f172a' : '#0b3b35', padding: 10, cornerRadius: 12, titleFont: { weight: '700' }, boxPadding: 4 };
            const monthly = @js($planChart); // per bulan (satu tahun) atau per tahun (semua tahun)
            const severity = @js($severityChart);
            const status = @js($statusChart);

            // Batang ramping bersudut penuh (gaya bento): hijau tua = Completed, lime = In Progress, abu = Planned
            const progress = document.getElementById('auditProgressChart');
            if (progress) {
                const bar = { borderRadius: 999, borderSkipped: false, maxBarThickness: 12, barPercentage: 0.7, categoryPercentage: 0.62 };
                new Chart(progress, {
                    type: 'bar',
                    data: {
                        labels: monthly.labels,
                        datasets: [
                            { label: 'Completed', data: monthly.completed, backgroundColor: dark ? '#34d399' : '#0b5d4f', ...bar },
                            { label: 'In Progress', data: monthly.in_progress, backgroundColor: '#a3e635', ...bar },
                            { label: 'Planned', data: monthly.planned, backgroundColor: dark ? '#475569' : '#cbd5e1', ...bar },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            x: { grid: { display: false }, border: { display: false }, ticks: { color: ink } },
                            y: { beginAtZero: true, ticks: { precision: 0, color: ink }, grid: { color: dark ? 'rgba(148,163,184,.12)' : 'rgba(15,23,42,.05)' }, border: { display: false, dash: [4, 4] } },
                        },
                        plugins: { legend, tooltip },
                    },
                });
            }

            // Donut tipis dengan jumlah total di tengah
            const centerText = {
                id: 'amsCenterText',
                afterDraw(chart) {
                    const total = chart.data.datasets[0].data.reduce((a, b) => a + b, 0);
                    const meta = chart.getDatasetMeta(0).data[0];
                    if (!meta) return;
                    const { ctx } = chart;
                    ctx.save();
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';
                    ctx.fillStyle = dark ? '#f1f5f9' : '#0f172a';
                    ctx.font = '300 28px Inter, sans-serif';
                    ctx.fillText(total, meta.x, meta.y - 6);
                    ctx.fillStyle = dark ? '#94a3b8' : '#64748b';
                    ctx.font = '600 10px Inter, sans-serif';
                    ctx.fillText('temuan', meta.x, meta.y + 14);
                    ctx.restore();
                },
            };
            const donut = (id, data, colors) => {
                const canvas = document.getElementById(id);
                if (!canvas) return;

                new Chart(canvas, {
                    type: 'doughnut',
                    data: {
                        labels: Object.keys(data),
                        datasets: [{ data: Object.values(data), backgroundColor: colors, borderWidth: 4, borderColor: dark ? '#1e293b' : '#ffffff', hoverOffset: 8, borderRadius: 999, spacing: 2 }],
                    },
                    options: { responsive: true, maintainAspectRatio: false, cutout: '78%', layout: { padding: 6 }, plugins: { legend: { display: false }, tooltip } },
                    plugins: [centerText],
                });
            };

            donut('riskLevelChart', severity, ['#dc2626', '#f97316', '#eab308', '#22c55e']);
            donut('statusChart', status, ['#38bdf8', '#a3e635', '#ef4444', '#047857']);
        });
    </script>
</x-app-layout>
