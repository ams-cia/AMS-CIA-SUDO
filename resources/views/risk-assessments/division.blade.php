@use('App\Support\Risk\RiskFilters')
@use('App\Support\Risk\RiskPalette')
<x-app-layout>
    @php
        $carry = array_diff_key(RiskFilters::active($filters), ['department' => true, 'q' => true]);
        $format = fn ($value) => is_float($value) ? number_format($value, 2, ',', '.') : number_format($value, 0, ',', '.');
    @endphp

    <x-feature-banner
        badge="DASHBOARD RISK · DRILL DOWN"
        icon="fa-solid fa-chart-column"
        :title="$divisionName"
        :description="'Daftar risiko Group Divisi ini, diurutkan dari Risk Score tertinggi.' . ($carry ? ' Mengikuti filter dashboard yang aktif.' : '')"
    >
        <x-slot name="actions">
            <a href="{{ route('risk-assessments.dashboard', $carry) }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Dashboard
            </a>
        </x-slot>
    </x-feature-banner>

    @include('risk-assessments.partials.nav')

    <div class="space-y-6">
        <div class="grid grid-cols-2 lg:grid-cols-3 gap-4">
            <div class="bg-white rounded-xl border border-gray-200 border-l-4 border-l-citilinkDarkGreen shadow-sm px-5 py-4">
                <p class="text-3xl font-black text-gray-900">{{ $format($total) }}</p>
                <p class="text-xs text-gray-500 mt-1">Total Risk</p>
            </div>
            <div class="bg-white rounded-xl border border-gray-200 border-l-4 border-l-citilinkDarkGreen shadow-sm px-5 py-4">
                <p class="text-3xl font-black text-gray-900">{{ $format($totalScore) }}</p>
                <p class="text-xs text-gray-500 mt-1">Total Score</p>
            </div>
            <div class="bg-white rounded-xl border border-gray-200 border-l-4 border-l-citilinkDarkGreen shadow-sm px-5 py-4">
                <p class="text-3xl font-black text-gray-900">{{ $format($average) }}</p>
                <p class="text-xs text-gray-500 mt-1">Average Score</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @foreach ($levelCounts as $level => $count)
                <span class="inline-flex items-center gap-2 bg-white border border-gray-200 rounded-lg px-3 py-1.5 text-xs">
                    @include('risk-assessments.partials.level-badge', ['level' => $level])
                    <strong class="text-gray-900 tabular-nums">{{ $count }}</strong>
                </span>
            @endforeach
        </div>

        <div x-data="amsRowTable()" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-[13px]">
                    <thead class="bg-gray-50 border-b border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                        <tr>
                            <th class="py-3 px-4">No</th>
                            <th class="py-3 px-4">Risiko</th>
                            <th class="py-3 px-4">Aktivitas/Proses</th>
                            <th class="py-3 px-4 text-center">Score</th>
                            <th class="py-3 px-4">Level</th>
                            <th class="py-3 px-4">PIC</th>
                            <th class="py-3 px-4">Target</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4"></th>
                        </tr>
                    </thead>
                    <tbody data-pager-rows class="divide-y divide-gray-100">
                        @forelse ($risks as $risk)
                            <tr class="hover:bg-gray-50/80 transition align-top">
                                <td class="py-3 px-4 text-gray-500">{{ $loop->iteration }}</td>
                                <td class="py-3 px-4 min-w-[14rem]">
                                    <p class="font-medium text-gray-900">{{ $risk->title }}</p>
                                    <p class="font-mono text-[11px] text-citilinkDarkGreen font-bold">{{ $risk->risk_code }} · {{ $risk->year }}</p>
                                </td>
                                <td class="py-3 px-4 text-gray-700 min-w-[9rem]">{{ $risk->process ?: '-' }}</td>
                                <td class="py-3 px-4">
                                    <span class="mx-auto w-9 h-9 rounded-full border-2 flex items-center justify-center text-sm font-black {{ RiskPalette::level($risk->risk_level)['circle'] }}">{{ $risk->risk_score }}</span>
                                </td>
                                <td class="py-3 px-4">@include('risk-assessments.partials.level-badge', ['level' => $risk->risk_level])</td>
                                <td class="py-3 px-4 text-xs text-gray-700">{{ $risk->pic ?: '-' }}</td>
                                <td class="py-3 px-4 text-xs text-gray-700 whitespace-nowrap">{{ $risk->target_date?->format('d-m-Y') ?? '-' }}</td>
                                <td class="py-3 px-4">@include('risk-assessments.partials.status-badge', ['risk' => $risk])</td>
                                <td class="py-3 px-4 text-right">
                                    @can('risk.view')
                                        <a href="{{ route('risk-assessments.show', $risk) }}" class="px-2.5 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen hover:text-citilinkDarkGreen text-gray-700 text-xs font-semibold rounded-lg transition">Detail</a>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr data-pager-skip>
                                <td colspan="9" class="py-14 text-center text-gray-400 text-sm">
                                    <i class="fa-regular fa-folder-open text-2xl mb-2 block"></i>
                                    Tidak ada risiko pada Group Divisi ini untuk filter yang aktif.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <x-table-pager items="matches" label="risiko" />
        </div>
    </div>
</x-app-layout>
