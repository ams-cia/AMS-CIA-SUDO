@use('App\Models\RiskAssessment')
@use('App\Support\Risk\RiskPalette')
<x-app-layout>
    <x-slot name="header">Dashboard</x-slot>

    @php
        // Daftar Annual Audit dibuka dengan tahun yang sama seperti dashboard (Semua Tahun bila belum dipilih)
        $planUrl = fn (?string $status = null) => route('audit-plans.index', array_filter(['status' => $status]) + ['year' => $year ?? \App\Http\Controllers\AuditPlanController::ALL_YEARS]);
        $pct = fn ($part, $whole) => $whole ? (int) round($part / $whole * 100) : 0;

        // [judul, nilai, warna (dash-*), ikon, keterangan kiri, keterangan kanan, tautan, indikator [jenis, persen, label]]
        $planCards = [
            ['TOTAL AUDIT PLAN', $totalPlans, 'slate', 'fa-solid fa-calendar-check',
                $year ? 'FY '.$year : 'Semua tahun', 'Lihat semua →', $planUrl(), null],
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

        // Cincin progres SVG (gradien sesuai warna kartu)
        $ring = function (int $percent, string $tone, int $size = 56, int $stroke = 6, bool $label = true) {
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
        $pendingTotal = $pendingList['total'] ?? 0;
    @endphp

    <div class="ams-dashboard">
        <x-feature-banner
            badge="INTERNAL AUDIT DASHBOARD"
            :title="'Welcome back, ' . Auth::user()->name"
            icon="fa-solid fa-chart-line"
        >
            <x-slot name="description">
                @if ($totalPlans)
                    {{ ucfirst($yearLabel) }}, Internal Audit menyelesaikan <strong class="text-white font-bold">{{ $completedPlans }}</strong> dari
                    <strong class="text-white font-bold">{{ $totalPlans }}</strong> Annual Audit.
                @else
                    Belum ada Annual Audit untuk {{ $yearLabel }}.
                @endif
                Saat ini ada <strong class="text-white font-bold">{{ $openFindings }}</strong> temuan yang belum closed,
                <strong class="text-white font-bold">{{ $overdueFindings }}</strong> di antaranya melewati target.
                {{-- Ringkasan cepat --}}
                <span class="dash-chips">
                    <span class="dash-chip"><i class="fa-solid fa-calendar-check"></i> {{ $totalPlans }} Annual Audit</span>
                    <span class="dash-chip"><i class="fa-solid fa-magnifying-glass-chart"></i> {{ $openFindings }} temuan terbuka</span>
                    <span class="dash-chip {{ $pendingTotal ? 'dash-chip-alert' : '' }}"><i class="fa-solid fa-bell"></i> {{ $pendingTotal }} menunggu persetujuan Anda</span>
                </span>
            </x-slot>
            <x-slot name="rightWidget">
                <div class="flex items-center gap-4">
                    <div class="text-right">
                        <p class="text-[10px] text-gray-300 uppercase tracking-widest font-semibold mb-1">Audit Completion Rate</p>
                        <div class="text-4xl font-extrabold text-white tracking-tight mb-0.5">{{ $completionRate }}%</div>
                        <p class="text-xs text-emerald-300 font-medium">dari Annual Audit {{ $yearLabel }}</p>
                    </div>
                    <div class="dash-hero-ring">{!! $ring($completionRate, 'lime', 92, 10, false) !!}<i class="fa-solid fa-trophy"></i></div>
                </div>
            </x-slot>
        </x-feature-banner>

        {{-- Judul ringkasan + filter tahun. Default semua tahun; memilih tahun memfilter angka & grafik Annual Audit serta heatmap risiko --}}
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="dash-section-title">Ringkasan Kinerja</h2>
                <p class="text-[11px] text-gray-500">Annual Audit {{ $yearLabel }} · temuan seluruh tahun</p>
            </div>
            <form method="GET" action="{{ route('dashboard') }}" class="dash-filter flex items-center gap-2 text-xs text-gray-500">
                <i class="fa-regular fa-calendar text-citilinkDarkGreen"></i>
                <label for="dashboard-year" class="font-semibold">Tahun Annual Audit</label>
                <select id="dashboard-year" name="year" onchange="this.form.submit()" class="py-1.5 pl-3 pr-8 border-gray-200 rounded-lg text-sm font-semibold text-gray-800 focus:border-citilinkGreen focus:ring-citilinkGreen">
                    <option value="" @selected($year === null)>Semua Tahun</option>
                    @foreach ($years as $option)
                        <option value="{{ $option }}" @selected($option === $year)>{{ $option }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        <!-- KPI Annual Audit & Temuan: kartu kaca 3D + cincin / bar progres -->
        @foreach ([$planCards, $findingCards] as $cards)
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 {{ $loop->last ? 'mb-6' : 'mb-4' }}">
                @foreach ($cards as [$title, $value, $tone, $icon, $left, $right, $url, $meter])
                    <a href="{{ $url }}" class="dash-card dash-kpi dash-{{ $tone }} group" style="animation-delay: {{ ($loop->parent->index * 4 + $loop->index) * 45 }}ms">
                        <span class="dash-shine" aria-hidden="true"></span>
                        <div class="flex justify-between items-start gap-3">
                            <div class="min-w-0">
                                <h3 class="text-[10px] uppercase tracking-widest text-gray-500 font-bold mb-1">{{ $title }}</h3>
                                <div class="dash-value">{{ $value }}</div>
                            </div>
                            @if (($meter[0] ?? null) === 'ring')
                                {!! $ring((int) $meter[1], $tone) !!}
                            @else
                                <div class="dash-icon"><i class="{{ $icon }}"></i></div>
                            @endif
                        </div>
                        @if (($meter[0] ?? null) === 'bar')
                            <div class="mt-3">
                                <div class="flex justify-between text-[10px] font-semibold text-gray-400 mb-1"><span>{{ $meter[2] }}</span><span>{{ $meter[1] }}%</span></div>
                                <div class="dash-bar"><span style="width: {{ max(0, min(100, $meter[1])) }}%"></span></div>
                            </div>
                        @endif
                        <div class="mt-3 pt-3 border-t border-gray-100 flex justify-between items-center gap-2 text-[11px]">
                            <span class="text-gray-500 font-semibold">{{ $left }}</span>
                            @if ($right)
                                <span class="text-gray-700 font-bold whitespace-nowrap">{{ $right }}</span>
                            @endif
                        </div>
                    </a>
                @endforeach
            </div>
        @endforeach

        <!-- Widget: alur engagement & dokumen yang menunggu persetujuan Anda -->
        <div class="grid grid-cols-1 xl:grid-cols-5 gap-6 mb-6">
            <div class="dash-card dash-panel xl:col-span-3" data-dash-pipeline>
                <div class="dash-panel-head">
                    <div>
                        <h3>Audit Pipeline</h3>
                        <p>{{ $pipeline['total'] }} engagement menurut tahap alur audit{{ $year ? ' · Annual Audit '.$year : '' }}</p>
                    </div>
                    <a href="{{ route('audit-engagements.index') }}" class="text-xs font-bold text-citilinkDarkGreen hover:underline">Audit Engagement &rarr;</a>
                </div>
                <div class="grid grid-cols-4 md:grid-cols-8 gap-2.5 items-end">
                    @foreach ($pipeline['stages'] as $stage)
                        @php
                            $height = $stage['count'] ? max(14, (int) round($stage['count'] / $pipeline['max'] * 100)) : 6;
                            $peak = $stage['count'] && $stage['count'] === $pipeline['max'];
                        @endphp
                        <div class="dash-stage {{ $peak ? 'is-peak' : '' }} {{ $stage['count'] ? '' : 'is-empty' }}" title="{{ $stage['label'] }}: {{ $stage['count'] }} engagement">
                            <span class="dash-stage-count">{{ $stage['count'] }}</span>
                            <div class="dash-stage-track"><span style="height: {{ $height }}%"></span></div>
                            <span class="dash-stage-code">{{ $stage['code'] }}</span>
                        </div>
                    @endforeach
                </div>
                <div class="dash-pipeline-line" aria-hidden="true"></div>
            </div>

            <div class="dash-card dash-panel xl:col-span-2" data-dash-pending>
                <div class="dash-panel-head">
                    <div>
                        <h3>Menunggu Persetujuan Anda</h3>
                        <p>Dokumen yang menunggu tinjauan / persetujuan sesuai peran Anda di SPT</p>
                    </div>
                    @if ($pendingTotal)
                        <span class="dash-pill-alert">{{ $pendingTotal }}</span>
                    @endif
                </div>
                <div class="flex flex-col gap-2">
                    @forelse ($pendingList['items'] as $item)
                        <a href="{{ $item['url'] }}" class="dash-pending-row group">
                            <span class="dash-icon dash-icon-sm"><i class="{{ $item['icon'] }}"></i></span>
                            <span class="flex-1 min-w-0">
                                <span class="block text-xs font-bold text-gray-900 group-hover:text-citilinkDarkGreen truncate">{{ $item['menu'] }}</span>
                                <span class="block text-[10px] text-gray-500">{{ $item['count'] }} {{ $item['unit'] }} menunggu Anda</span>
                            </span>
                            <span class="dash-pill-alert">{{ $item['count'] }}</span>
                            <span class="text-[11px] font-bold text-citilinkDarkGreen whitespace-nowrap">Buka &rarr;</span>
                        </a>
                    @empty
                        <div class="py-8 text-center">
                            <span class="dash-empty-check"><i class="fa-solid fa-check"></i></span>
                            <p class="mt-3 text-sm text-gray-500">Tidak ada dokumen yang menunggu persetujuan Anda.</p>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- Grafik -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
            <div class="dash-card dash-panel flex flex-col min-h-[380px]">
                <div class="dash-panel-head">
                    <div>
                        @if ($year)
                            <h3>Annual Audit per Bulan &mdash; {{ $year }}</h3>
                            <p>Jumlah Annual Audit menurut bulan rencana mulai dan statusnya</p>
                        @else
                            <h3>Annual Audit per Tahun</h3>
                            <p>Jumlah Annual Audit menurut tahun dan statusnya</p>
                        @endif
                    </div>
                    <span class="text-xs font-bold text-citilinkDarkGreen bg-citilinkGreen/20 px-2.5 py-0.5 rounded-full shrink-0">{{ $year ? 'FY '.$year : 'Semua Tahun' }}</span>
                </div>
                @if ($totalPlans)
                    <div class="h-64 w-full relative"><canvas id="auditProgressChart" role="img" aria-label="Jumlah Annual Audit per {{ $year ? 'bulan' : 'tahun' }} menurut status"></canvas></div>
                @else
                    <p class="flex-1 flex items-center justify-center text-sm text-gray-400">Belum ada Annual Audit untuk {{ $yearLabel }}.</p>
                @endif
            </div>

            @foreach ([
                ['riskLevelChart', 'Temuan per Risk Level', 'Sebaran seluruh temuan menurut tingkat risiko', $severityChart, ['#dc2626', '#f97316', '#eab308', '#22c55e']],
                ['statusChart', 'Temuan per Status', 'Status tindak lanjut seluruh temuan', $statusChart, ['#3b82f6', '#8b5cf6', '#dc2626', '#16a34a']],
            ] as [$canvas, $title, $subtitle, $data, $colors])
                <div class="dash-card dash-panel flex flex-col min-h-[380px]">
                    <div class="dash-panel-head">
                        <div>
                            <h3>{{ $title }}</h3>
                            <p>{{ $subtitle }}</p>
                        </div>
                    </div>
                    @if ($totalFindings)
                        <div class="h-48 w-full relative"><canvas id="{{ $canvas }}" role="img" aria-label="{{ $title }}"></canvas></div>
                        {{-- Angka tiap kategori ditulis juga sebagai teks, tidak hanya warna --}}
                        <dl class="mt-4 grid grid-cols-2 gap-2 text-xs">
                            @foreach ($data as $label => $count)
                                <div class="dash-legend-item">
                                    <dt class="flex items-center gap-1.5 text-gray-600"><span class="w-2.5 h-2.5 rounded-full" style="background: {{ $colors[$loop->index] ?? '#94a3b8' }}"></span>{{ $label }}</dt>
                                    <dd class="font-black text-gray-900 tabular-nums">{{ $count }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    @else
                        <p class="flex-1 flex items-center justify-center text-sm text-gray-400">Belum ada temuan.</p>
                    @endif
                </div>
            @endforeach
        </div>

        <!-- Widget bawah -->
        <div class="grid grid-cols-1 {{ $risk ? 'lg:grid-cols-3' : 'lg:grid-cols-2' }} gap-6 mb-8">
            @if ($risk)
                <!-- Risk Heatmap: jumlah risiko Risk Assessment per sel Likelihood × Impact -->
                <div class="dash-card dash-panel flex flex-col">
                    <div class="dash-panel-head">
                        <div>
                            <h3>Risk Heatmap {{ $year ?? 'Semua Tahun' }}</h3>
                            <p>{{ $risk['total'] }} risiko. Angka besar = Risk Score, angka dalam lingkaran = jumlah risiko.</p>
                        </div>
                        <a href="{{ route('risk-assessments.dashboard', array_filter(['year' => $year])) }}" class="text-xs font-bold text-citilinkDarkGreen hover:underline whitespace-nowrap">Dashboard Risk &rarr;</a>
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
                                    class="dash-heat-cell h-11 rounded-lg border flex flex-col items-center justify-center text-xs font-bold {{ RiskPalette::level($cellLevel)['cell'] }}">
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

                    <div class="flex flex-wrap text-[10px] gap-x-3 gap-y-1 mt-3 text-gray-600 font-bold border-t border-gray-100 pt-3">
                        @foreach ($risk['levels'] as $level => $range)
                            <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm {{ RiskPalette::level($level)['dot'] }}"></span>{{ $level }} {{ $range['min'] }}–{{ $range['max'] }}</span>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- Temuan yang melewati target -->
            <div class="dash-card dash-panel flex flex-col">
                <div class="dash-panel-head">
                    <div>
                        <h3>Overdue Action Plans</h3>
                        <p>Temuan yang melewati target penyelesaian</p>
                    </div>
                    <a href="{{ route('tindak-lanjut.index') }}" class="text-xs font-bold text-citilinkDarkGreen hover:underline whitespace-nowrap">Lihat semua &rarr;</a>
                </div>
                <div class="flex flex-col gap-2.5">
                    @forelse ($overdueList as $finding)
                        @php $late = $finding->target_selesai ? \App\Support\Overdue::late($finding->target_selesai) : null; @endphp
                        <a href="{{ route('findings.show', $finding) }}" class="dash-overdue-row group">
                            <div class="min-w-0">
                                <h4 class="text-xs font-bold text-gray-900 group-hover:text-red-700 transition truncate">{{ $finding->title }}</h4>
                                <p class="text-[10px] text-gray-500 font-medium">{{ $finding->department->name ?? '-' }} · {{ $finding->risk_level }}</p>
                            </div>
                            <div class="text-[10px] font-bold text-red-700 bg-red-100 px-2.5 py-1 rounded-full whitespace-nowrap shadow-sm">{{ $late !== null ? 'Lewat '.$late : 'Overdue' }}</div>
                        </a>
                    @empty
                        <div class="py-8 text-center">
                            <span class="dash-empty-check"><i class="fa-regular fa-circle-check"></i></span>
                            <p class="mt-3 text-sm text-gray-400">Tidak ada temuan yang melewati target.</p>
                        </div>
                    @endforelse
                </div>
            </div>

            <!-- Annual Audit yang akan dimulai -->
            <div class="dash-card dash-panel flex flex-col">
                <div class="dash-panel-head">
                    <div>
                        <h3>Upcoming Audits</h3>
                        <p>Annual Audit terdekat yang akan dimulai</p>
                    </div>
                    <a href="{{ route('audit-plans.index') }}" class="text-xs font-bold text-citilinkDarkGreen hover:underline whitespace-nowrap">Lihat semua &rarr;</a>
                </div>
                <div class="flex flex-col gap-2.5">
                    @forelse ($upcomingPlans as $plan)
                        <a href="{{ route('audit-plans.index', ['detail' => $plan->id]) }}" class="dash-upcoming-row group">
                            <span class="dash-date">
                                <span class="text-base font-black leading-none">{{ $plan->start_date->format('d') }}</span>
                                <span class="text-[9px] font-bold uppercase">{{ $plan->start_date->locale('id')->translatedFormat('M') }}</span>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="flex justify-between items-center gap-2 mb-0.5">
                                    <span class="text-[10px] font-mono font-bold text-citilinkDarkGreen">{{ $plan->nomor_pkpt }}</span>
                                    <span class="text-[10px] text-gray-500 font-medium">{{ $plan->start_date->locale('id')->translatedFormat('d M Y') }}</span>
                                </span>
                                <span class="block text-xs font-bold text-gray-800 group-hover:text-citilinkDarkGreen transition">{{ $plan->title }}</span>
                                <span class="block text-[10px] text-gray-500 font-medium">{{ $plan->division->name ?? '-' }} · {{ $plan->status }}</span>
                            </span>
                        </a>
                    @empty
                        <div class="py-8 text-center">
                            <span class="dash-empty-check dash-empty-slate"><i class="fa-regular fa-calendar"></i></span>
                            <p class="mt-3 text-sm text-gray-400">Tidak ada Annual Audit yang akan dimulai.</p>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof Chart === 'undefined') return;

            const dark = document.documentElement.classList.contains('dark');
            const legend = { position: 'bottom', labels: { boxWidth: 10, usePointStyle: true, font: { size: 11, family: 'Inter' } } };
            const tooltip = { backgroundColor: dark ? '#0f172a' : '#0b3b35', padding: 10, cornerRadius: 10, titleFont: { weight: '700' }, boxPadding: 4 };
            const monthly = @js($planChart); // per bulan (satu tahun) atau per tahun (semua tahun)
            const severity = @js($severityChart);
            const status = @js($statusChart);

            // Bayangan lembut di bawah batang / irisan grafik (kesan 3D)
            const shadow = {
                id: 'amsShadow',
                beforeDatasetsDraw(chart) { const c = chart.ctx; c.save(); c.shadowColor = 'rgba(0, 40, 34, 0.28)'; c.shadowBlur = 10; c.shadowOffsetY = 5; },
                afterDatasetsDraw(chart) { chart.ctx.restore(); },
            };
            // Gradien vertikal per batang
            const gradient = (top, bottom) => (context) => {
                const { chart } = context;
                if (!chart.chartArea) return bottom;
                const g = chart.ctx.createLinearGradient(0, chart.chartArea.top, 0, chart.chartArea.bottom);
                g.addColorStop(0, top);
                g.addColorStop(1, bottom);
                return g;
            };

            const progress = document.getElementById('auditProgressChart');
            if (progress) {
                const bar = { borderRadius: 6, borderSkipped: false, barPercentage: 0.62, categoryPercentage: 0.7 };
                new Chart(progress, {
                    type: 'bar',
                    data: {
                        labels: monthly.labels,
                        datasets: [
                            { label: 'Completed', data: monthly.completed, backgroundColor: gradient('#4ade80', '#15803d'), ...bar },
                            { label: 'In Progress', data: monthly.in_progress, backgroundColor: gradient('#60a5fa', '#1d4ed8'), ...bar },
                            { label: 'Planned', data: monthly.planned, backgroundColor: gradient('#cbd5e1', '#64748b'), ...bar },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            x: { grid: { display: false } },
                            y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: dark ? 'rgba(148,163,184,.12)' : 'rgba(15,23,42,.06)' }, border: { display: false } },
                        },
                        plugins: { legend, tooltip },
                    },
                    plugins: [shadow],
                });
            }

            // Donut 3D: bayangan + jumlah total di tengah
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
                    ctx.font = '800 22px Inter, sans-serif';
                    ctx.fillText(total, meta.x, meta.y - 6);
                    ctx.fillStyle = dark ? '#94a3b8' : '#64748b';
                    ctx.font = '600 10px Inter, sans-serif';
                    ctx.fillText('temuan', meta.x, meta.y + 12);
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
                        datasets: [{ data: Object.values(data), backgroundColor: colors, borderWidth: 3, borderColor: dark ? '#1e293b' : '#ffffff', hoverOffset: 10, borderRadius: 4 }],
                    },
                    options: { responsive: true, maintainAspectRatio: false, cutout: '70%', layout: { padding: 8 }, plugins: { legend: { display: false }, tooltip } },
                    plugins: [shadow, centerText],
                });
            };

            donut('riskLevelChart', severity, ['#dc2626', '#f97316', '#eab308', '#22c55e']);
            donut('statusChart', status, ['#3b82f6', '#8b5cf6', '#dc2626', '#16a34a']);
        });
    </script>
</x-app-layout>
