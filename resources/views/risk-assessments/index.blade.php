@use('App\Support\Risk\RiskAccess')
@use('App\Support\Risk\RiskFilters')
@use('App\Support\Risk\RiskPalette')
<x-app-layout>
    <x-feature-banner
        badge="RISK ASSESSMENT"
        icon="fa-solid fa-shield-halved"
        title="Risk Assessment List"
        description="Seluruh risiko setiap Group Divisi. Risk Score dihitung otomatis dari Likelihood × Impact."
    >
        <x-slot name="actions">
            @can('risk.import')
                <a href="{{ route('risk-assessments.import.create') }}" class="px-4 py-2.5 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-2 border border-white/20">
                    <i class="fa-solid fa-file-import"></i> Import Risk Assessment
                </a>
            @endcan
            @can('risk.create')
                <a href="{{ route('risk-assessments.create') }}" class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                    <i class="fa-solid fa-plus"></i> Add Risk Assessment
                </a>
            @endcan
        </x-slot>
    </x-feature-banner>

    @include('risk-assessments.partials.nav')

    <div class="space-y-4">
        @include('risk-assessments.partials.filters', [
            'action' => route('risk-assessments.index'),
            'showSearch' => true,
            'showCategory' => true,
            'sorts' => $sorts,
        ])

        <div class="flex flex-wrap items-center gap-3 text-xs text-gray-500">
            <span>
                @if ($risks->total())
                    Menampilkan {{ $risks->firstItem() }}–{{ $risks->lastItem() }} dari {{ $risks->total() }} risiko
                @else
                    0 risiko
                @endif
            </span>
            @can('risk.export')
                <a href="{{ route('risk-assessments.export', RiskFilters::active($filters) + ['sort' => $sort]) }}"
                    class="ml-auto px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen hover:text-citilinkDarkGreen text-gray-700 font-semibold rounded-lg transition inline-flex items-center gap-1.5">
                    <i class="fa-solid fa-file-excel"></i> Export Excel
                </a>
            @endcan
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-[13px]">
                    <thead class="bg-gray-50 border-b border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                        <tr>
                            <th class="py-3 px-3">No</th>
                            <th class="py-3 px-3">Group Divisi</th>
                            <th class="py-3 px-3">Aktivitas/Proses</th>
                            <th class="py-3 px-3">Risiko</th>
                            <th class="py-3 px-3 text-center">Likelihood</th>
                            <th class="py-3 px-3 text-center">Impact</th>
                            <th class="py-3 px-3 text-center whitespace-nowrap">Risk Score</th>
                            <th class="py-3 px-3 whitespace-nowrap">Risk Level</th>
                            <th class="py-3 px-3">Mitigasi</th>
                            <th class="py-3 px-3">PIC</th>
                            <th class="py-3 px-3">Target</th>
                            <th class="py-3 px-3">Status</th>
                            <th class="py-3 px-3 text-right sticky right-0 bg-gray-50 shadow-[-8px_0_8px_-8px_rgba(0,0,0,0.12)]">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($risks as $risk)
                            <tr class="hover:bg-gray-50/80 transition align-top">
                                <td class="py-3 px-3 text-gray-500">{{ $risks->firstItem() + $loop->index }}</td>
                                <td class="py-3 px-3 min-w-[8.5rem]">
                                    <p class="font-bold text-gray-900">{{ $risk->division_name }}</p>
                                    <p class="text-[11px] text-gray-500">{{ $risk->unit_name ?: ($risk->department?->code ?? '') }}</p>
                                </td>
                                <td class="py-3 px-3 min-w-[9rem] text-gray-700">{{ $risk->process ?: '-' }}</td>
                                <td class="py-3 px-3 min-w-[13rem]">
                                    <p class="font-medium text-gray-900">{{ $risk->title }}</p>
                                    <p class="font-mono text-[11px] text-citilinkDarkGreen font-bold">{{ $risk->risk_code }} · {{ $risk->year }}</p>
                                </td>
                                <td class="py-3 px-3 text-center">
                                    <p class="text-lg font-black text-gray-900 leading-none">{{ $risk->likelihood }}</p>
                                    <p class="text-[10px] text-gray-500 mt-1 whitespace-nowrap">{{ $risk->likelihood_label }}</p>
                                </td>
                                <td class="py-3 px-3 text-center">
                                    <p class="text-lg font-black text-gray-900 leading-none">{{ $risk->impact }}</p>
                                    <p class="text-[10px] text-gray-500 mt-1 whitespace-nowrap">{{ $risk->impact_label }}</p>
                                </td>
                                <td class="py-3 px-3">
                                    <span class="mx-auto w-9 h-9 rounded-full border-2 flex items-center justify-center text-sm font-black {{ RiskPalette::level($risk->risk_level)['circle'] }}">{{ $risk->risk_score }}</span>
                                </td>
                                <td class="py-3 px-3">@include('risk-assessments.partials.level-badge', ['level' => $risk->risk_level])</td>
                                <td class="py-3 px-3 min-w-[9rem] max-w-[13rem]">
                                    <p class="text-xs text-gray-700 line-clamp-3" title="{{ $risk->mitigation }}">{{ $risk->mitigation ?: '-' }}</p>
                                </td>
                                <td class="py-3 px-3 text-xs text-gray-700 min-w-[7rem]">{{ $risk->pic ?: '-' }}</td>
                                <td class="py-3 px-3 text-xs text-gray-700 whitespace-nowrap">{{ $risk->target_date?->format('d-m-Y') ?? '-' }}</td>
                                <td class="py-3 px-3">@include('risk-assessments.partials.status-badge', ['risk' => $risk])</td>
                                {{-- Kolom aksi tetap terlihat saat tabel digulir ke samping --}}
                                <td class="py-3 px-3 sticky right-0 bg-white shadow-[-8px_0_8px_-8px_rgba(0,0,0,0.12)]">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <a href="{{ route('risk-assessments.show', $risk) }}" class="px-2.5 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen hover:text-citilinkDarkGreen text-gray-700 text-xs font-semibold rounded-lg transition">Detail</a>
                                        @if (RiskAccess::canOn(auth()->user(), 'edit', $risk))
                                            <a href="{{ route('risk-assessments.edit', $risk) }}" class="px-2.5 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen hover:text-citilinkDarkGreen text-gray-700 text-xs font-semibold rounded-lg transition">Edit</a>
                                        @endif
                                        @if (RiskAccess::canOn(auth()->user(), 'delete', $risk))
                                            <form method="POST" action="{{ route('risk-assessments.destroy', $risk) }}"
                                                onsubmit="return confirm('Hapus risk assessment {{ $risk->risk_code }}? Penghapusan dicatat pada audit trail.')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="px-2.5 py-1.5 bg-white border border-red-200 hover:bg-red-50 text-red-600 text-xs font-semibold rounded-lg transition">Delete</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="13" class="py-14 text-center text-gray-400 text-sm">
                                    <i class="fa-regular fa-folder-open text-2xl mb-2 block"></i>
                                    {{ RiskFilters::active($filters) ? 'Tidak ada risiko yang cocok dengan filter.' : 'Belum ada risk assessment.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $risks->links(null, ['label' => 'risiko']) }}
        </div>
    </div>
</x-app-layout>
