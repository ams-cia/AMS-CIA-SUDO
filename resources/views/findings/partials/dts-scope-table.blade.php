{{-- Tab "Status Semua Temuan" pada mode DTS (Lihat DTS). Variabel dari findings/show: $documentFindings --}}
@php
    // Status Persetujuan per temuan (Finding::approvalStatus): hijau bila sudah disetujui, merah bila ditolak, kuning bila masih menunggu
    $approvalLabel = function ($item) {
        [$label, $done, $rejected] = $item->approvalStatus() + [2 => false];

        return [$label, $rejected ? 'bg-red-50 text-red-700' : ($done ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-100 text-amber-800')];
    };
@endphp

<!-- Status seluruh temuan -->
<div class="overflow-x-auto">
    <table class="w-full text-left text-xs" data-dts-scope-table>
        <thead class="bg-gray-50 text-[10px] font-bold uppercase tracking-wider text-gray-500">
            <tr>
                <th class="py-2 px-3 w-10">No</th>
                <th class="py-2 px-3 w-40">Kode Temuan</th>
                <th class="py-2 px-3">Judul Temuan</th>
                <th class="py-2 px-3 w-64">Status Persetujuan</th>
                <th class="py-2 px-3 w-32">Tahap DTS</th>
                <th class="py-2 px-3 w-20"></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @foreach ($documentFindings->values() as $index => $item)
                @php [$label, $class] = $approvalLabel($item); @endphp
                <tr>
                    <td class="py-2 px-3 font-bold text-gray-500">{{ $index + 1 }}</td>
                    <td class="py-2 px-3 font-mono font-bold text-citilinkDarkGreen whitespace-nowrap">{{ $item->nomor_dts }}</td>
                    <td class="py-2 px-3 text-gray-800">{{ $item->title }}</td>
                    <td class="py-2 px-3"><span class="inline-flex px-2 py-0.5 rounded-md text-[11px] font-bold whitespace-nowrap {{ $class }}">{{ $label }}</span></td>
                    <td class="py-2 px-3 text-gray-600 whitespace-nowrap">{{ $item->dts_stage }}</td>
                    <td class="py-2 px-3 text-right"><a href="{{ route('findings.show', $item) }}" class="px-2.5 py-1 bg-white border border-gray-200 hover:border-citilinkGreen rounded-lg text-[11px] font-semibold text-gray-700">View</a></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
