<x-app-layout>
    @php
        $query = array_filter(['year' => $year, 'department' => $departmentId]);
        $tones = [
            'dark' => 'text-citilinkDarkGreen border-t-citilinkDarkGreen',
            'blue' => 'text-blue-600 border-t-blue-600',
            'violet' => 'text-violet-600 border-t-violet-600',
            'orange' => 'text-orange-600 border-t-orange-500',
            'amber' => 'text-amber-600 border-t-amber-500',
            'red' => 'text-red-600 border-t-red-600',
            'green' => 'text-green-600 border-t-green-600',
            'gray' => 'text-gray-500 border-t-gray-400',
        ];
        $badge = [
            'Extreme' => 'bg-red-100 text-red-700', 'High' => 'bg-orange-50 text-orange-700', 'Medium' => 'bg-amber-100 text-amber-800', 'Low' => 'bg-green-50 text-green-700',
            // Rating temuan EXSUM
            'Moderate' => 'bg-amber-100 text-amber-800',
            'Overdue' => 'bg-red-50 text-red-700', 'Closed' => 'bg-green-50 text-green-700', 'Open' => 'bg-blue-50 text-blue-700', 'In Progress' => 'bg-indigo-50 text-indigo-700',
        ];
    @endphp

    <x-feature-banner
        :badge="'AUDIT REPORT · ' . $year . ' · ' . $departmentName"
        :icon="'fa-solid ' . $report['icon']"
        :title="$report['title']"
        :description="$report['description']"
    >
        <x-slot name="actions">
            <a href="{{ route('reports.visual', ['report' => $report['key']] + $query) }}" class="px-4 py-2 bg-white hover:bg-gray-50 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-1.5">
                <i class="fa-solid fa-chart-column"></i> Grafik
            </a>
            <a href="{{ route('reports.pdf', ['report' => $report['key']] + $query) }}" class="px-4 py-2 bg-white hover:bg-gray-50 text-red-600 text-xs font-black rounded-xl shadow-md transition flex items-center gap-1.5">
                <i class="fa-regular fa-file-pdf"></i> PDF
            </a>
            <a href="{{ route('reports.excel', ['report' => $report['key']] + $query) }}" class="px-4 py-2 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-1.5">
                <i class="fa-regular fa-file-excel"></i> Excel
            </a>
            <a href="{{ route('reports.index', $query) }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
        </x-slot>
    </x-feature-banner>

    <div class="space-y-5">
        @include('reports.partials.filters', ['action' => route('reports.show', $report['key'])])

        <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-4">
            @foreach ($report['summary'] as [$label, $value, $tone])
                <div class="bg-white rounded-xl border border-gray-200 border-t-4 {{ $tones[$tone] ?? $tones['dark'] }} shadow-sm px-5 py-4">
                    <p class="text-2xl font-black">{{ $value }}</p>
                    <p class="text-xs text-gray-500 mt-1">{{ $label }}</p>
                </div>
            @endforeach
        </div>

        @if (! empty($report['note']))
            <p class="text-xs text-amber-800 bg-amber-50 border border-amber-100 rounded-lg px-4 py-2.5"><i class="fa-solid fa-circle-info mr-1"></i> {{ $report['note'] }}</p>
        @endif

        @foreach ($report['sections'] as $section)
            <div x-data="amsRowTable()" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between gap-3">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen">{{ $section['title'] }}</h3>
                    <span class="text-[11px] text-gray-400">{{ count($section['rows']) }} baris</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-[12px]">
                        <thead class="bg-gray-50 border-b border-gray-200 text-[10px] font-bold uppercase tracking-wider text-gray-600">
                            <tr>
                                <th class="py-2.5 px-3 w-10">No</th>
                                @foreach ($section['columns'] as $column)
                                    <th class="py-2.5 px-3 whitespace-nowrap">{{ $column }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody data-pager-rows class="divide-y divide-gray-100">
                            @forelse ($section['rows'] as $row)
                                <tr class="hover:bg-gray-50/80 align-top">
                                    <td class="py-2.5 px-3 text-gray-400">{{ $loop->iteration }}</td>
                                    @foreach ($row as $index => $cell)
                                        <td class="py-2.5 px-3 {{ $index === 0 ? 'font-mono font-bold text-citilinkDarkGreen whitespace-nowrap' : 'text-gray-700' }} {{ mb_strlen((string) $cell) > 60 ? 'min-w-[16rem]' : '' }}">
                                            @if (is_string($cell) && isset($badge[$cell]))
                                                <span class="inline-flex px-1.5 py-0.5 rounded text-[10px] font-bold whitespace-nowrap {{ $badge[$cell] }}">{{ $cell }}</span>
                                            @else
                                                {{ $cell }}
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @empty
                                <tr data-pager-skip><td colspan="{{ count($section['columns']) + 1 }}" class="py-10 text-center text-gray-400">Tidak ada data untuk filter ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <x-table-pager items="matches" label="baris" />
            </div>
        @endforeach
    </div>
</x-app-layout>
