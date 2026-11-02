<x-app-layout>
    <x-feature-banner
        badge="DOKUMEN LAPORAN HASIL PEMERIKSAAN"
        title="Pratinjau Dokumen LHP"
        icon="fa-solid fa-file-contract"
        description="Pratinjau Laporan Hasil Pemeriksaan (LHP) format resmi: sampul, daftar isi, Kesimpulan dan Rekomendasi, Hasil Pemeriksaan, serta Lampiran (SPT, Surat Kuasa, Matriks Tindak Lanjut)."
    >
        <x-slot name="actions">
            <a href="{{ route('lhps.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Daftar LHP
            </a>
            @if ($canEdit)
                <a href="{{ route('lhps.edit', $lhp) }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                    <i class="fa-solid fa-pen"></i> Edit
                </a>
            @endif
            <a href="{{ route('lhps.print', $lhp) }}" target="_blank" class="px-4 py-2 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-1.5">
                <i class="fa-solid fa-print"></i> Cetak / Save LHP PDF
            </a>
        </x-slot>
    </x-feature-banner>

    @include('partials.spt-approval-workflow', ['doc' => $lhp, 'name' => 'LHP & MTL', 'action' => route('lhps.workflow', $lhp)])

    @if ($canManageMtl)
        <p class="max-w-4xl mx-auto -mt-3 mb-6 text-[11px] text-gray-500">
            Matriks Tindak Lanjut (lampiran) disusun Penyelia bersama Draft LHP dan ikut disetujui saat LHP disetujui.
            <a href="{{ route('recommendations.index') }}" class="font-bold text-citilinkDarkGreen hover:underline">Kelola rekomendasi (MTL)</a>
        </p>
    @endif

    <div class="overflow-x-auto pb-6">
        @include('lhp.document')
    </div>
</x-app-layout>
