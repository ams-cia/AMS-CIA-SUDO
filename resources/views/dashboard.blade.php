@use('App\Models\RiskAssessment')
@use('App\Support\Risk\RiskPalette')
<x-app-layout>
    <x-slot name="header">Dashboard</x-slot>

    @php
        $cardClass = 'group bg-white rounded-2xl p-5 border border-gray-200/80 shadow-xs hover:shadow-xl hover:-translate-y-1.5 transition-all duration-300 flex flex-col justify-between';
        // Daftar Annual Audit dibuka dengan tahun yang sama seperti dashboard (Semua Tahun bila belum dipilih)
        $planUrl = fn (?string $status = null) => route('audit-plans.index', array_filter(['status' => $status]) + ['year' => $year ?? \App\Http\Controllers\AuditPlanController::ALL_YEARS]);

        // [judul, nilai, warna angka, ikon, kelas ikon, keterangan kiri, keterangan kanan, tautan]
        $planCards = [
            ['TOTAL AUDIT PLAN', $totalPlans, 'text-gray-900', 'fa-solid fa-calendar-check', 'bg-gray-50 text-citilinkDarkGreen border-gray-100',
                $year ? 'FY '.$year : 'Semua tahun', 'Lihat semua →', $planUrl()],
            ['COMPLETED AUDIT', $completedPlans, 'text-green-600', 'fa-solid fa-circle-check', 'bg-green-50 text-green-600 border-green-100',
                $completionRate.'% completion rate', 'Completed', $planUrl('Completed')],
            ['ONGOING AUDIT', $ongoingPlans, 'text-blue-600', 'fa-regular fa-clock', 'bg-blue-50 text-blue-600 border-blue-100',
                'Rata-rata progress '.$averageProgress.'%', 'In Progress', $planUrl('In Progress')],
            ['PLANNED AUDIT', $plannedPlans, 'text-purple-600', 'fa-regular fa-calendar-plus', 'bg-purple-50 text-purple-600 border-purple-100',
                'Draft, Proposed, Approved, Planned', 'Belum berjalan', $planUrl()],
        ];
        $findingCards = [
            ['OPEN FINDINGS', $openFindings, 'text-blue-600', 'fa-solid fa-magnifying-glass-chart', 'bg-blue-50 text-blue-600 border-blue-100',
                'Belum closed, dari '.$totalFindings.' temuan', null, route('findings.index')],
            ['HIGH/CRITICAL FINDINGS', $highCriticalFindings, 'text-orange-600', 'fa-solid fa-triangle-exclamation', 'bg-orange-50 text-orange-600 border-orange-100',
                'Critical & High yang belum closed', $highCriticalOverdue.' overdue', route('findings.index')],
            ['OVERDUE FINDINGS', $overdueFindings, 'text-red-600', 'fa-solid fa-circle-exclamation', 'bg-red-50 text-red-600 border-red-100',
                'Melewati target penyelesaian', $overdueFindings ? 'Perlu tindakan' : 'Tidak ada', route('tindak-lanjut.index')],
            ['FINDINGS CLOSED', $closedFindings, 'text-citilinkDarkGreen', 'fa-solid fa-rotate-right', 'bg-green-50 text-citilinkDarkGreen border-green-100',
                $closureRate.'% closure rate', null, route('findings.index')],
        ];
    @endphp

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
        </x-slot>
        <x-slot name="rightWidget">
            <div class="text-right">
                <p class="text-[10px] text-gray-300 uppercase tracking-widest font-semibold mb-1">Audit Completion Rate</p>
                <div class="text-4xl font-extrabold text-white tracking-tight mb-0.5">{{ $completionRate }}%</div>
                <p class="text-xs text-emerald-300 font-medium">dari Annual Audit {{ $yearLabel }}</p>
            </div>
        </x-slot>
    </x-feature-banner>

    {{-- Default semua tahun; memilih tahun memfilter seluruh angka & grafik Annual Audit serta heatmap risiko --}}
    <form method="GET" action="{{ route('dashboard') }}" class="mb-4 flex items-center justify-end gap-2 text-xs text-gray-500">
        <label for="dashboard-year" class="font-semibold">Tahun Annual Audit</label>
        <select id="dashboard-year" name="year" onchange="this.form.submit()" class="py-1.5 pl-3 pr-8 border-gray-200 rounded-lg text-sm font-semibold text-gray-800 focus:border-citilinkGreen focus:ring-citilinkGreen">
            <option value="" @selected($year === null)>Semua Tahun</option>
            @foreach ($years as $option)
                <option value="{{ $option }}" @selected($option === $year)>{{ $option }}</option>
            @endforeach
        </select>
    </form>

    <!-- KPI Annual Audit & Temuan -->
    @foreach ([$planCards, $findingCards] as $cards)
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 {{ $loop->last ? 'mb-6' : 'mb-4' }}">
            @foreach ($cards as [$title, $value, $valueClass, $icon, $iconClass, $left, $right, $url])
                <a href="{{ $url }}" class="{{ $cardClass }} hover:border-citilinkGreen/50">
                    <div class="flex justify-between items-start">
                        <div>
                            <h3 class="text-[10px] uppercase tracking-widest text-gray-500 font-bold mb-1">{{ $title }}</h3>
                            <div class="text-3xl font-black {{ $valueClass }}">{{ $value }}</div>
                        </div>
                        <div class="w-10 h-10 rounded-xl flex items-center justify-center text-base font-bold border {{ $iconClass }} group-hover:scale-110 transition-all duration-300">
                            <i class="{{ $icon }}"></i>
                        </div>
                    </div>
                    <div class="mt-4 pt-3 border-t border-gray-50 flex justify-between items-center gap-2 text-[11px]">
                        <span class="text-gray-500 font-semibold">{{ $left }}</span>
                        @if ($right)
                            <span class="text-gray-700 font-bold whitespace-nowrap">{{ $right }}</span>
                        @endif
                    </div>
                </a>
            @endforeach
        </div>
    @endforeach

    <!-- Grafik -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
        <div class="bg-white rounded-2xl shadow-xs border border-gray-200/80 p-6 flex flex-col min-h-[380px]">
            <div class="flex justify-between items-start mb-2">
                <div>
                    @if ($year)
                        <h3 class="text-sm font-extrabold text-gray-900">Annual Audit per Bulan &mdash; {{ $year }}</h3>
                        <p class="text-[11px] text-gray-500">Jumlah Annual Audit menurut bulan rencana mulai dan statusnya</p>
                    @else
                        <h3 class="text-sm font-extrabold text-gray-900">Annual Audit per Tahun</h3>
                        <p class="text-[11px] text-gray-500">Jumlah Annual Audit menurut tahun dan statusnya</p>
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
            ['riskLevelChart', 'Temuan per Risk Level', 'Sebaran seluruh temuan menurut tingkat risiko', $severityChart],
            ['statusChart', 'Temuan per Status', 'Status tindak lanjut seluruh temuan', $statusChart],
        ] as [$canvas, $title, $subtitle, $data])
            <div class="bg-white rounded-2xl shadow-xs border border-gray-200/80 p-6 flex flex-col min-h-[380px]">
                <div class="mb-2">
                    <h3 class="text-sm font-extrabold text-gray-900">{{ $title }}</h3>
                    <p class="text-[11px] text-gray-500">{{ $subtitle }}</p>
                </div>
                @if ($totalFindings)
                    <div class="h-48 w-full relative"><canvas id="{{ $canvas }}" role="img" aria-label="{{ $title }}"></canvas></div>
                    {{-- Angka tiap kategori ditulis juga sebagai teks, tidak hanya warna --}}
                    <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-1 text-xs">
                        @foreach ($data as $label => $count)
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-gray-600">{{ $label }}</dt>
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
            <div class="bg-white rounded-2xl shadow-xs border border-gray-200/80 p-6 flex flex-col">
                <div class="flex justify-between items-center mb-1">
                    <h3 class="text-sm font-extrabold text-gray-900">Risk Heatmap {{ $year ?? 'Semua Tahun' }}</h3>
                    <a href="{{ route('risk-assessments.dashboard', array_filter(['year' => $year])) }}" class="text-xs font-bold text-citilinkDarkGreen hover:underline">Dashboard Risk &rarr;</a>
                </div>
                <p class="text-[11px] text-gray-500 mb-3">{{ $risk['total'] }} risiko. Angka besar = Risk Score, angka dalam lingkaran = jumlah risiko.</p>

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
                                class="h-11 rounded-lg border flex flex-col items-center justify-center text-xs font-bold {{ RiskPalette::level($cellLevel)['cell'] }}">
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
        <div class="bg-white rounded-2xl shadow-xs border border-gray-200/80 p-6 flex flex-col">
            <div class="flex justify-between items-center mb-4 border-b border-gray-100 pb-3">
                <h3 class="text-sm font-extrabold text-gray-900">Overdue Action Plans</h3>
                <a href="{{ route('tindak-lanjut.index') }}" class="text-xs font-bold text-citilinkDarkGreen hover:underline">Lihat semua &rarr;</a>
            </div>
            <div class="flex flex-col gap-3">
                @forelse ($overdueList as $finding)
                    @php $days = $finding->target_selesai ? (int) abs($finding->target_selesai->diffInDays(today())) : null; @endphp
                    <a href="{{ route('findings.show', $finding) }}" class="p-3.5 bg-red-50/70 border border-red-100 rounded-xl flex justify-between items-center gap-3 hover:shadow-md transition-all duration-200 group">
                        <div class="min-w-0">
                            <h4 class="text-xs font-bold text-gray-900 group-hover:text-red-700 transition truncate">{{ $finding->title }}</h4>
                            <p class="text-[10px] text-gray-500 font-medium">{{ $finding->department->name ?? '-' }} · {{ $finding->risk_level }}</p>
                        </div>
                        <div class="text-[10px] font-bold text-red-700 bg-red-100 px-2.5 py-1 rounded-full whitespace-nowrap">{{ $days !== null ? $days.' hari terlambat' : 'Overdue' }}</div>
                    </a>
                @empty
                    <p class="py-8 text-center text-sm text-gray-400"><i class="fa-regular fa-circle-check text-xl mb-2 block"></i>Tidak ada temuan yang melewati target.</p>
                @endforelse
            </div>
        </div>

        <!-- Annual Audit yang akan dimulai -->
        <div class="bg-white rounded-2xl shadow-xs border border-gray-200/80 p-6 flex flex-col">
            <div class="flex justify-between items-center mb-4 border-b border-gray-100 pb-3">
                <h3 class="text-sm font-extrabold text-gray-900">Upcoming Audits</h3>
                <a href="{{ route('audit-plans.index') }}" class="text-xs font-bold text-citilinkDarkGreen hover:underline">Lihat semua &rarr;</a>
            </div>
            <div class="flex flex-col gap-2">
                @forelse ($upcomingPlans as $plan)
                    <a href="{{ route('audit-plans.index', ['detail' => $plan->id]) }}" class="p-3 border border-gray-100 rounded-xl flex flex-col hover:bg-gray-50/90 hover:shadow-sm transition-all duration-200 group">
                        <div class="flex justify-between items-center mb-1">
                            <span class="text-[10px] font-mono font-bold text-citilinkDarkGreen">{{ $plan->nomor_pkpt }}</span>
                            <span class="text-[10px] text-gray-500 font-medium">{{ $plan->start_date->locale('id')->translatedFormat('d M Y') }}</span>
                        </div>
                        <p class="text-xs font-bold text-gray-800 group-hover:text-citilinkDarkGreen transition">{{ $plan->title }}</p>
                        <p class="text-[10px] text-gray-500 font-medium">{{ $plan->division->name ?? '-' }} · {{ $plan->status }}</p>
                    </a>
                @empty
                    <p class="py-8 text-center text-sm text-gray-400"><i class="fa-regular fa-calendar text-xl mb-2 block"></i>Tidak ada Annual Audit yang akan dimulai.</p>
                @endforelse
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof Chart === 'undefined') return;

            const legend = { position: 'bottom', labels: { boxWidth: 10, usePointStyle: true, font: { size: 11, family: 'Inter' } } };
            const monthly = @js($planChart); // per bulan (satu tahun) atau per tahun (semua tahun)
            const severity = @js($severityChart);
            const status = @js($statusChart);

            const progress = document.getElementById('auditProgressChart');
            if (progress) {
                new Chart(progress, {
                    type: 'bar',
                    data: {
                        labels: monthly.labels,
                        datasets: [
                            { label: 'Completed', data: monthly.completed, backgroundColor: '#16a34a', borderRadius: 4, barPercentage: 0.6 },
                            { label: 'In Progress', data: monthly.in_progress, backgroundColor: '#3b82f6', borderRadius: 4, barPercentage: 0.6 },
                            { label: 'Planned', data: monthly.planned, backgroundColor: '#94a3b8', borderRadius: 4, barPercentage: 0.6 },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            x: { grid: { display: false } },
                            y: { beginAtZero: true, ticks: { precision: 0 } },
                        },
                        plugins: { legend },
                    },
                });
            }

            const donut = (id, data, colors) => {
                const canvas = document.getElementById(id);
                if (!canvas) return;

                new Chart(canvas, {
                    type: 'doughnut',
                    data: {
                        labels: Object.keys(data),
                        datasets: [{ data: Object.values(data), backgroundColor: colors, borderWidth: 2, borderColor: '#ffffff', hoverOffset: 6 }],
                    },
                    options: { responsive: true, maintainAspectRatio: false, cutout: '68%', plugins: { legend } },
                });
            };

            donut('riskLevelChart', severity, ['#dc2626', '#f97316', '#eab308', '#22c55e']);
            donut('statusChart', status, ['#3b82f6', '#8b5cf6', '#dc2626', '#16a34a']);
        });
    </script>
</x-app-layout>
