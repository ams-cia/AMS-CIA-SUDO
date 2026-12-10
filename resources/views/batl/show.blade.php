<x-app-layout>
    <x-feature-banner
        badge="DOKUMEN BERITA ACARA TINDAK LANJUT"
        title="Pratinjau Dokumen BATL"
        icon="fa-solid fa-file-signature"
        description="Pratinjau Berita Acara Tindak Lanjut (BATL) format resmi: para pihak, rujukan LHP, Matriks Tindak Lanjut beserta status & keterangan, dan tanda tangan."
    >
        <x-slot name="actions">
            <a href="{{ route('batls.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Daftar BATL
            </a>
            @if ($canEdit)
                <a href="{{ route('batls.edit', $batl) }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                    <i class="fa-solid fa-pen"></i> Edit
                </a>
            @endif
            <a href="{{ route('batls.print', $batl) }}" target="_blank" class="px-4 py-2 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-1.5">
                <i class="fa-solid fa-print"></i> Cetak / Save BATL PDF
            </a>
        </x-slot>
    </x-feature-banner>

    @include('partials.spt-approval-workflow', ['doc' => $batl, 'name' => 'BATL', 'action' => route('batls.workflow', $batl)])

    @php
        $total = $batl->items->count();
        $closed = $batl->items->where('status', 'Closed')->count();
        $missing = $batl->incompleteRows();
    @endphp
    <div class="max-w-4xl mx-auto mb-6 grid grid-cols-2 sm:grid-cols-4 gap-3" data-batl-summary>
        @foreach ([
            ['Temuan', $total, 'fa-list-check', 'text-citilinkDarkGreen'],
            ['Closed', $closed, 'fa-circle-check', 'text-emerald-600'],
            ['Open / In Progress', $batl->items->whereIn('status', ['Open', 'In Progress'])->count(), 'fa-hourglass-half', 'text-amber-600'],
            ['Belum lengkap', count($missing), 'fa-triangle-exclamation', count($missing) ? 'text-red-600' : 'text-gray-400'],
        ] as [$label, $value, $icon, $color])
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm px-4 py-3">
                <p class="text-[10px] font-bold uppercase tracking-wider text-gray-500"><i class="fa-solid {{ $icon }} mr-1 {{ $color }}"></i> {{ $label }}</p>
                <p class="mt-1 text-2xl font-black {{ $color }}">{{ $value }}</p>
            </div>
        @endforeach
    </div>
    @if ($missing && ! $batl->isApproved())
        <p class="max-w-4xl mx-auto -mt-3 mb-6 text-[11px] text-red-600"><i class="fa-solid fa-circle-info mr-1"></i> Status & Keterangan Tindak Lanjut baris No. {{ implode(', ', $missing) }} belum diisi — lengkapi sebelum diajukan.</p>
    @endif
    @if ($batl->isApproved())
        <p class="max-w-4xl mx-auto -mt-3 mb-6 text-[11px] text-gray-500"><i class="fa-solid fa-rotate mr-1 text-citilinkDarkGreen"></i> Status & Keterangan BATL ini telah diterapkan ke rekomendasi di menu <a href="{{ route('tindak-lanjut.index') }}" class="font-bold text-citilinkDarkGreen hover:underline">Follow Up (MTL)</a>.</p>
    @endif

    <div class="overflow-x-auto pb-6">
        @include('batl.document')
    </div>
</x-app-layout>
