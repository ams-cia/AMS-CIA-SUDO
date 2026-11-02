<x-app-layout>
    <div class="print:hidden">
        <x-feature-banner
            badge="DOKUMEN BERITA ACARA TINDAK LANJUT"
            title="Pratinjau Dokumen BATL"
            icon="fa-solid fa-file-signature"
            description="Pratinjau dan cetak Berita Acara Tindak Lanjut (BATL) atas rekomendasi hasil audit internal PT Citilink Indonesia."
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
                <button onclick="window.print()" class="px-4 py-2 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-1.5">
                    <i class="fa-solid fa-print"></i> Cetak / Save PDF
                </button>
            </x-slot>
        </x-feature-banner>
    </div>

    @include('partials.spt-approval-workflow', ['doc' => $batl, 'name' => 'BATL', 'action' => route('batls.workflow', $batl)])

    <div class="bg-white p-10 rounded-xl shadow-lg border border-gray-200 max-w-4xl mx-auto text-gray-900 font-sans leading-relaxed text-xs">
        <div class="flex justify-between items-center border-b-2 border-citilinkDarkGreen pb-4 mb-6">
            <div>
                <h1 class="text-2xl font-black text-citilinkDarkGreen tracking-wide">Citilink</h1>
                <p class="text-[10px] font-bold tracking-widest text-citilinkGreen uppercase">PT CITILINK INDONESIA - DIVISI INTERNAL AUDIT</p>
            </div>
            <div class="text-right text-xs text-gray-500">
                <p class="font-bold text-gray-800">BERITA ACARA TINDAK LANJUT (BATL)</p>
            </div>
        </div>

        <div class="text-center my-6">
            <h2 class="text-lg font-bold uppercase underline decoration-2 decoration-citilinkDarkGreen">BERITA ACARA TINDAK LANJUT</h2>
            <p class="text-xs font-mono font-bold text-gray-700 mt-1">Nomor: {{ $batl->nomor_batl }}</p>
            <p class="text-xs text-gray-500 mt-0.5">Tanggal: {{ $batl->tanggal_batl->locale('id')->translatedFormat('d F Y') }}</p>
        </div>

        <div class="bg-gray-50 p-4 rounded border-l-4 border-citilinkDarkGreen mb-6 space-y-1">
            <p><strong class="text-gray-800">Judul:</strong> {{ $batl->judul_batl }}</p>
            <p><strong class="text-gray-800">Nomor SPT:</strong> {{ $batl->spt->nomor_surat ?? '-' }}</p>
            <p><strong class="text-gray-800">Group Divisi:</strong> {{ $batl->spt->department->name ?? '-' }}</p>
        </div>

        <div class="space-y-4">
            <div>
                <h3 class="font-bold text-citilinkDarkGreen uppercase border-b pb-1 mb-2">I. Uraian Hasil Tindak Lanjut</h3>
                <p class="text-gray-700 leading-relaxed whitespace-pre-line">{{ $batl->uraian ?: '-' }}</p>
            </div>

            <div>
                <h3 class="font-bold text-citilinkDarkGreen uppercase border-b pb-1 mb-2">II. Rekomendasi &amp; Status Tindak Lanjut</h3>
                <table class="w-full text-left border border-gray-200 mt-2">
                    <thead class="bg-gray-100 font-bold text-gray-700">
                        <tr>
                            <th class="p-2 border-b">No</th>
                            <th class="p-2 border-b">Temuan</th>
                            <th class="p-2 border-b">Rekomendasi</th>
                            <th class="p-2 border-b">PIC</th>
                            <th class="p-2 border-b whitespace-nowrap">Target Waktu</th>
                            <th class="p-2 border-b">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($recommendations as $recommendation)
                            <tr>
                                <td class="p-2 font-bold">{{ $loop->iteration }}</td>
                                <td class="p-2 font-semibold text-gray-900">{{ $recommendation->finding->title ?? '-' }}</td>
                                <td class="p-2 text-gray-700">{{ $recommendation->recommendation }}</td>
                                <td class="p-2">{{ $recommendation->pic }}</td>
                                <td class="p-2 whitespace-nowrap">{{ $recommendation->target_date?->format('d M Y') ?? '-' }}</td>
                                <td class="p-2 font-bold">{{ $recommendation->display_status }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="p-4 text-center text-gray-400">Belum ada rekomendasi pada SPT ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div>
                <h3 class="font-bold text-citilinkDarkGreen uppercase border-b pb-1 mb-2">III. Kesimpulan</h3>
                <p class="text-gray-700 leading-relaxed whitespace-pre-line">{{ $batl->kesimpulan ?: '-' }}</p>
            </div>
        </div>

        <div class="mt-12 pt-6 border-t border-gray-200 flex justify-between items-end">
            <div>
                <p class="text-gray-500">Disusun Oleh (Penyelia):</p>
                <p class="font-bold text-gray-800 mt-8">{{ $batl->creator->name ?? ($batl->spt->penyelia->name ?? '-') }}</p>
            </div>
            <div class="text-center w-64">
                <p class="font-bold text-gray-800 mb-10">Menyetujui,<br>Penanggungjawab</p>
                <p class="font-bold underline text-citilinkDarkGreen">{{ $batl->spt->penanggungjawab->name ?? '-' }}</p>
                @unless ($batl->isApproved())
                    <p class="text-[10px] text-gray-400 mt-1">(belum disetujui)</p>
                @endunless
            </div>
        </div>
    </div>
</x-app-layout>
