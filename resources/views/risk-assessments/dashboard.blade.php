@use('App\Models\RiskAssessment')
@use('App\Models\RiskLevel')
@use('App\Support\Risk\RiskFilters')
@use('App\Support\Risk\RiskPalette')
<x-app-layout>
    @php
        $active = RiskFilters::active($filters);
        // Filter yang ikut dibawa saat drill down atau pindah ke daftar (divisi ditentukan oleh tujuan tautan)
        $carry = array_diff_key($active, ['department' => true, 'q' => true]);
        $rankLabel = $rankOptions[$rankBy];
        $format = fn ($value) => is_float($value) ? number_format($value, 2, ',', '.') : number_format($value, 0, ',', '.');
        $top = $ranking[0] ?? null;
    @endphp

    <x-feature-banner
        badge="RISK ASSESSMENT"
        icon="fa-solid fa-chart-column"
        title="Dashboard Risk"
        description="Ringkasan risiko, sebaran Risk Level, dan ranking Group Divisi untuk menentukan prioritas mitigasi."
    />

    @include('risk-assessments.partials.nav')

    <div class="space-y-6">
        @include('risk-assessments.partials.filters', [
            'action' => route('risk-assessments.dashboard'),
            'showCategory' => true,
        ])

        <!-- KPI: total & sebaran Risk Level -->
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
            <div class="bg-white rounded-xl border border-gray-200 border-l-4 border-l-citilinkDarkGreen shadow-sm px-5 py-4">
                <p class="text-3xl font-black text-gray-900">{{ $format($total) }}</p>
                <p class="text-xs text-gray-500 mt-1">Total Risk</p>
            </div>
            @foreach ($levelCounts as $level => $count)
                @php $style = RiskPalette::level($level); @endphp
                @can('risk.view')
                    <a href="{{ route('risk-assessments.index', ['level' => $level] + $active) }}" title="Lihat daftar risiko {{ $level }}"
                        class="block bg-white rounded-xl border border-gray-200 border-l-4 {{ $style['card'] }} shadow-sm px-5 py-4 hover:shadow-md transition">
                        <p class="text-3xl font-black text-gray-900">{{ $format($count) }}</p>
                        <p class="text-xs text-gray-500 mt-1 flex items-center gap-1.5"><span class="w-2 h-2 rounded-full {{ $style['dot'] }}"></span>{{ $level }}</p>
                    </a>
                @else
                    <div class="bg-white rounded-xl border border-gray-200 border-l-4 {{ $style['card'] }} shadow-sm px-5 py-4">
                        <p class="text-3xl font-black text-gray-900">{{ $format($count) }}</p>
                        <p class="text-xs text-gray-500 mt-1 flex items-center gap-1.5"><span class="w-2 h-2 rounded-full {{ $style['dot'] }}"></span>{{ $level }}</p>
                    </div>
                @endcan
            @endforeach
        </div>

        @if ($total === 0)
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm py-14 text-center text-gray-400 text-sm">
                <i class="fa-regular fa-folder-open text-2xl mb-2 block"></i>
                {{ $active ? 'Tidak ada risiko yang cocok dengan filter.' : 'Belum ada risk assessment.' }}
            </div>
        @else
            <!-- Ranking divisi: horizontal bar chart -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
                    <div>
                        <h3 class="text-sm font-black text-gray-900">Ranking Risk per Group Divisi</h3>
                        <p class="text-xs text-gray-500">Berdasarkan {{ $rankLabel }}, dari tertinggi ke terendah. Klik Group Divisi untuk melihat daftar risikonya.</p>
                    </div>
                    @if ($top)
                        <p class="text-xs text-gray-600 bg-gray-50 border border-gray-200 rounded-lg px-3 py-2">
                            Risiko tertinggi: <strong class="text-gray-900">{{ $top['name'] }}</strong>
                            ({{ $rankLabel }} {{ $format($top[$rankBy]) }})
                        </p>
                    @endif
                </div>

                <ol class="space-y-1" aria-label="Ranking risk per Group Divisi berdasarkan {{ $rankLabel }}">
                    @foreach ($ranking as $row)
                        @php
                            $width = $rankMax > 0 ? max(round($row[$rankBy] / $rankMax * 100, 1), 0.5) : 0;
                            $tooltip = "{$row['name']}: {$row['count']} risiko, total skor {$row['total_score']}, rata-rata ".$format($row['average']);
                        @endphp
                        <li>
                            <a href="{{ route('risk-assessments.dashboard.division', ['division' => $row['key']] + $carry) }}" title="{{ $tooltip }}"
                                class="group grid grid-cols-[1.5rem_minmax(8rem,16rem)_1fr_4rem] items-center gap-3 px-2 py-1.5 rounded-lg hover:bg-gray-50 focus:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-citilinkGreen/40 transition">
                                <span class="text-xs font-bold text-gray-400 text-right">{{ $row['rank'] }}</span>
                                <span class="text-sm font-semibold text-gray-800 truncate group-hover:text-citilinkDarkGreen group-hover:underline">{{ $row['name'] }}</span>
                                <span class="block h-3 bg-gray-100 rounded-r" aria-hidden="true">
                                    <span class="block h-3 bg-citilinkDarkGreen rounded-r group-hover:bg-emerald-700 transition" style="width: {{ $width }}%"></span>
                                </span>
                                <span class="text-sm font-black text-gray-900 text-right tabular-nums">{{ $format($row[$rankBy]) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ol>
            </div>

            <!-- Ranking divisi: tabel seluruh indikator -->
            <div x-data="amsRowTable()" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="px-5 pt-5 pb-3">
                    <h3 class="text-sm font-black text-gray-900">Ranking Group Divisi</h3>
                    <p class="text-xs text-gray-500">Seluruh indikator per Group Divisi, pada urutan yang sama dengan grafik.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-[13px]">
                        <thead class="bg-gray-50 border-y border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                            <tr>
                                <th class="py-3 px-4">Rank</th>
                                <th class="py-3 px-4">Group Divisi</th>
                                <th class="py-3 px-4 text-right">Total Risk</th>
                                <th class="py-3 px-4 text-right">Total Score</th>
                                <th class="py-3 px-4 text-right">Average</th>
                                @foreach (array_keys($levelCounts) as $level)
                                    <th class="py-3 px-4 text-right">{{ $level }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody data-pager-rows class="divide-y divide-gray-100">
                            @foreach ($ranking as $row)
                                <tr class="hover:bg-gray-50/80 transition">
                                    <td class="py-2.5 px-4 font-bold text-gray-500">{{ $row['rank'] }}</td>
                                    <td class="py-2.5 px-4">
                                        <a href="{{ route('risk-assessments.dashboard.division', ['division' => $row['key']] + $carry) }}" class="font-bold text-gray-900 hover:text-citilinkDarkGreen hover:underline">{{ $row['name'] }}</a>
                                        @if ($row['code'])
                                            <span class="text-[11px] text-gray-500">({{ $row['code'] }})</span>
                                        @endif
                                    </td>
                                    <td class="py-2.5 px-4 text-right tabular-nums">{{ $format($row['count']) }}</td>
                                    <td class="py-2.5 px-4 text-right tabular-nums font-bold text-gray-900">{{ $format($row['total_score']) }}</td>
                                    <td class="py-2.5 px-4 text-right tabular-nums">{{ $format($row['average']) }}</td>
                                    @foreach ($row['levels'] as $count)
                                        <td class="py-2.5 px-4 text-right tabular-nums {{ $count ? 'text-gray-900' : 'text-gray-300' }}">{{ $count }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <x-table-pager items="matches" label="Group Divisi" />
            </div>

            <!-- Heatmap 5×5 -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <h3 class="text-sm font-black text-gray-900">Risk Heatmap — 5×5 Matrix</h3>
                <p class="text-xs text-gray-500 mb-4">Angka besar adalah Risk Score sel. Angka dalam lingkaran adalah jumlah risiko pada sel tersebut.</p>

                <div class="flex flex-wrap items-start gap-8">
                    <div class="overflow-x-auto">
                        <div class="grid grid-cols-[6.5rem_repeat(5,3.25rem)] gap-1.5 items-center">
                            @foreach (array_reverse(RiskAssessment::LIKELIHOOD, true) as $l => $likelihood)
                                <span class="text-[11px] text-gray-500 text-right pr-2">{{ $likelihood['label'] }}</span>
                                @foreach (RiskAssessment::IMPACT as $i => $impact)
                                    @php
                                        $score = $l * $i;
                                        $cellLevel = RiskAssessment::levelForScore($score);
                                        $cellCount = $heatmap[$l][$i] ?? 0;
                                    @endphp
                                    <span title="{{ $likelihood['label'] }} × {{ $impact['label'] }} = {{ $score }} ({{ $cellLevel }}) — {{ $cellCount }} risiko"
                                        class="h-12 rounded-md border flex flex-col items-center justify-center text-xs font-bold {{ RiskPalette::level($cellLevel)['cell'] }}">
                                        <span>{{ $score }}</span>
                                        @if ($cellCount)
                                            <span class="mt-0.5 min-w-[1.1rem] h-[1.1rem] px-1 rounded-full bg-white border border-current text-[9px] leading-none flex items-center justify-center">{{ $cellCount }}</span>
                                        @endif
                                    </span>
                                @endforeach
                            @endforeach
                            <span></span>
                            @foreach (RiskAssessment::IMPACT as $impact)
                                <span class="text-[10px] text-gray-500 text-center leading-tight">{{ $impact['label'] }}</span>
                            @endforeach
                        </div>
                        <p class="text-[10px] font-semibold tracking-wider text-gray-400 text-center mt-1 pl-[6.5rem]">IMPACT →</p>
                    </div>

                    <div>
                        <p class="text-xs font-bold text-gray-600 mb-3">Risk Level</p>
                        <ul class="space-y-3">
                            @foreach (RiskLevel::map() as $level => $range)
                                <li class="flex items-start gap-2.5">
                                    <span class="mt-0.5 w-7 h-5 rounded border {{ RiskPalette::level($level)['legend'] }}"></span>
                                    <div>
                                        <p class="text-xs font-bold text-gray-800">{{ $level }}</p>
                                        <p class="text-[11px] text-gray-500">Skor {{ $range['min'] }}–{{ $range['max'] }}</p>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        @endif
    </div>
</x-app-layout>
