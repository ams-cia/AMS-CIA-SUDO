<x-app-layout>
    @php
        $query = array_filter(['year' => $year, 'department' => $departmentId]);
    @endphp

    <x-feature-banner
        badge="REPORTS · EKSPOR DATA AUDIT"
        icon="fa-solid fa-file-export"
        title="Audit Reports"
        description="Buat dan ekspor laporan audit dalam format PDF atau Excel, lihat grafik otomatis per laporan, atau flowchart alur audit — data diambil langsung dari Annual Audit, Engagement, Audit Program, Kertas Kerja Pemeriksaan, Daftar Temuan Sementara, Recommendations, dan Risk Assessment."
    >
        <x-slot name="actions">
            <a href="{{ route('reports.flowchart', $query) }}" class="px-4 py-2 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-1.5" data-report-flowchart-link>
                <i class="fa-solid fa-diagram-project"></i> Flowchart Alur Audit
            </a>
            <a href="{{ route('lhps.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-file-contract"></i> Laporan Audit (LHP)
            </a>
        </x-slot>
    </x-feature-banner>

    <div class="space-y-5">
        @include('reports.partials.filters', ['action' => route('reports.index')])

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            @foreach ($reports as $key => $report)
                @php $last = $lastGenerated[$key] ?? null; @endphp
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 hover:shadow-md transition">
                    <div class="flex items-start gap-4">
                        <span class="w-11 h-11 shrink-0 rounded-lg bg-emerald-50 border border-emerald-100 text-citilinkDarkGreen flex items-center justify-center">
                            <i class="fa-solid {{ $report['icon'] }}"></i>
                        </span>
                        <div class="min-w-0">
                            <h3 class="text-sm font-bold text-gray-900">{{ $report['title'] }}</h3>
                            <p class="text-xs text-gray-600 mt-0.5 leading-relaxed">{{ $report['description'] }}</p>
                            <p class="text-[11px] text-gray-400 mt-1">
                                Last generated: {{ $last ? \Carbon\Carbon::parse($last)->format('Y-m-d H:i') : 'belum pernah' }}
                                <span class="mx-1">·</span> Sumber: {{ $report['source'] }}
                            </p>
                        </div>
                    </div>
                    <div class="mt-4 grid grid-cols-[1.6fr_1.3fr_1fr_1fr] gap-2">
                        <a href="{{ route('reports.show', ['report' => $key] + $query) }}" class="py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg flex items-center justify-center gap-2 transition">
                            <i class="fa-regular fa-file-lines"></i> View Report
                        </a>
                        <a href="{{ route('reports.visual', ['report' => $key] + $query) }}" class="py-2 bg-emerald-50 border border-emerald-200 hover:border-citilinkGreen hover:bg-emerald-100 text-citilinkDarkGreen text-xs font-bold rounded-lg flex items-center justify-center gap-2 transition" data-report-chart-link="{{ $key }}">
                            <i class="fa-solid fa-chart-column"></i> Grafik
                        </a>
                        <a href="{{ route('reports.pdf', ['report' => $key] + $query) }}" class="py-2 bg-white border border-gray-200 hover:border-red-300 text-gray-700 text-xs font-bold rounded-lg flex items-center justify-center gap-2 transition">
                            <i class="fa-regular fa-file-pdf text-red-600"></i> PDF
                        </a>
                        <a href="{{ route('reports.excel', ['report' => $key] + $query) }}" class="py-2 bg-white border border-gray-200 hover:border-green-300 text-green-700 text-xs font-bold rounded-lg flex items-center justify-center gap-2 transition">
                            <i class="fa-regular fa-file-excel"></i> Excel
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</x-app-layout>
