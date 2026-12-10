<x-app-layout>
    {{-- Reports → Grafik: chart & bar otomatis per laporan (App\Support\AuditReportVisuals). Bukan menu baru: dibuka dari tombol "Grafik". --}}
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
    @endphp

    <x-feature-banner
        :badge="'REPORTS · GRAFIK · ' . $year . ' · ' . $departmentName"
        :icon="'fa-solid ' . $report['icon']"
        :title="$report['title']"
        description="Grafik otomatis dari data laporan yang sama dengan tabel laporan, PDF, dan Excel — arahkan kursor ke batang untuk melihat angkanya, atau buka “Lihat tabel data” di tiap grafik."
    >
        <x-slot name="actions">
            <a href="{{ route('reports.show', ['report' => $report['key']] + $query) }}" class="px-4 py-2 bg-white hover:bg-gray-50 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-1.5">
                <i class="fa-regular fa-file-lines"></i> Tabel Laporan
            </a>
            <a href="{{ route('reports.flowchart', $query) }}" class="px-4 py-2 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-1.5">
                <i class="fa-solid fa-diagram-project"></i> Flowchart Alur Audit
            </a>
            <a href="{{ route('reports.index', $query) }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
        </x-slot>
    </x-feature-banner>

    <div class="rc-root space-y-5" data-report-visual="{{ $report['key'] }}">
        @include('reports.partials.filters', ['action' => route('reports.visual', $report['key'])])

        {{-- Pindah ke grafik laporan lain (filter tetap) --}}
        <nav class="rc-switch" aria-label="Grafik laporan lain">
            @foreach ($reports as $key => $item)
                <a href="{{ route('reports.visual', ['report' => $key] + $query) }}" @class(['is-active' => $key === $report['key']]) @if ($key === $report['key']) aria-current="page" @endif>
                    <i class="fa-solid {{ $item['icon'] }}"></i> {{ str_replace(' Report', '', $item['title']) }}
                </a>
            @endforeach
        </nav>

        <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-4">
            @foreach ($report['summary'] as [$label, $value, $tone])
                <div class="bg-white rounded-xl border border-gray-200 border-t-4 {{ $tones[$tone] ?? $tones['dark'] }} shadow-sm px-5 py-4">
                    <p class="text-2xl font-black">{{ $value }}</p>
                    <p class="text-xs text-gray-500 mt-1">{{ $label }}</p>
                </div>
            @endforeach
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
            @foreach ($report['charts'] as $chart)
                @include('reports.partials.chart-panel', ['chart' => $chart])
            @endforeach
        </div>

        <p class="text-[11px] text-gray-400"><i class="fa-solid fa-circle-info mr-1"></i>
            Sumber: {{ $report['source'] }}. Kategori di luar 8 teratas digabung menjadi “Lainnya”. Warna sudah diuji agar tetap terbedakan bagi pembaca buta warna.</p>
    </div>
</x-app-layout>
