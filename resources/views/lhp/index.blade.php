<x-app-layout>
    <x-feature-banner
        badge="LAPORAN HASIL PEMERIKSAAN (LHP)"
        icon="fa-solid fa-file-contract"
        title="Laporan Audit"
        description="Penerbitan, konsolidasi, dan dokumentasi resmi laporan akhir audit internal PT Citilink Indonesia sesuai pedoman Standar IAM 2023 Bab 6."
    >
        @if ($canCreate)
            <x-slot name="actions">
                <a href="{{ route('lhps.create') }}" class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                    <i class="fa-solid fa-plus"></i> Buat Draft LHP
                </a>
            </x-slot>
        @elseif ($allDrafted)
            {{-- Satu Laporan per SPT: seluruh SPT Penyelia ini sudah dibuatkan Laporan --}}
            <x-slot name="actions">
                <span class="px-4 py-2.5 bg-white/10 text-white/60 border border-white/20 text-xs font-black rounded-xl flex items-center gap-2 cursor-not-allowed select-none"
                    aria-disabled="true" title="Laporan untuk SPT Anda sudah dibuat — satu SPT hanya memiliki satu Laporan." data-lhp-create-disabled>
                    <i class="fa-solid fa-plus"></i> Buat Draft LHP
                </span>
            </x-slot>
        @endif
    </x-feature-banner>

    @if (session('status'))
        <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2">
            <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
        </div>
    @endif

    <div x-data="amsRowTable()" class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="p-4 border-b border-gray-100 bg-gray-50 flex justify-between items-center">
            <h3 class="font-bold text-gray-700 text-sm"><i class="fa-solid fa-file-contract mr-2 text-citilinkDarkGreen"></i> Daftar Laporan Hasil Pemeriksaan</h3>
            <span class="text-xs text-gray-500">Total: {{ count($lhps) }} LHP</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-gray-100/70 border-b border-gray-200 text-[11px] font-bold text-gray-600 uppercase tracking-wider">
                        <th class="py-3 px-4">No. LHP</th>
                        <th class="py-3 px-4">Judul Laporan</th>
                        <th class="py-3 px-4">No. SPT Referensi</th>
                        <th class="py-3 px-4">Tanggal LHP</th>
                        <th class="py-3 px-4">Disusun Oleh</th>
                        <th class="py-3 px-4">Status LHP</th>
                        <th class="py-3 px-4 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody data-pager-rows class="divide-y divide-gray-100 text-xs text-gray-700">
                    @forelse($lhps as $lhp)
                        <tr class="hover:bg-gray-50 transition">
                            <td class="py-3 px-4 font-mono font-bold text-citilinkDarkGreen">{{ $lhp->nomor_lhp }}</td>
                            <td class="py-3 px-4 font-semibold text-gray-900">{{ $lhp->judul_lhp }}</td>
                            <td class="py-3 px-4 font-mono">{{ $lhp->spt->nomor_surat ?? '-' }}</td>
                            <td class="py-3 px-4 whitespace-nowrap">
                                {{ \Carbon\Carbon::parse($lhp->tanggal_lhp)->format('d M Y') }}
                            </td>
                            <td class="py-3 px-4">{{ $lhp->creator->name ?? '-' }}</td>
                            <td class="py-3 px-4">
                                <span class="{{ $lhp->status_meta['class'] }} font-bold px-2.5 py-1 rounded-full text-[10px] whitespace-nowrap"><i class="fa-solid {{ $lhp->status_meta['icon'] }} mr-1"></i> {{ $lhp->status_meta['label'] }}</span>
                                @if ($lhp->isCompleted())
                                    {{-- Laporan bertanda tangan sudah diunggah (isi MTL sudah masuk menu Recommendations) --}}
                                    <span class="mt-1 inline-flex items-center gap-1 bg-green-50 text-green-700 border border-green-200 font-bold px-2 py-0.5 rounded-full text-[10px] whitespace-nowrap" title="Laporan bertanda tangan sudah diunggah"><i class="fa-solid fa-flag-checkered"></i> Completed</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-center whitespace-nowrap">
                                <a href="{{ route('lhps.show', $lhp->id) }}" class="inline-flex items-center gap-1 px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 font-semibold rounded transition text-[11px]">
                                    <i class="fa-solid fa-eye text-blue-600"></i> Lihat LHP Dokumen
                                </a>
                                @if ($lhp->canEdit(auth()->user()))
                                    <a href="{{ route('lhps.edit', $lhp) }}" class="inline-flex items-center gap-1 px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 font-semibold rounded transition text-[11px]">
                                        <i class="fa-solid fa-pen"></i> Edit
                                    </a>
                                @endif
                                @can('manage-data')
                                    <form method="POST" action="{{ route('lhps.destroy', $lhp) }}" class="inline" data-confirm="{{ "Hapus LHP {$lhp->nomor_lhp}?" }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="inline-flex items-center gap-1 px-3 py-1.5 bg-white border border-red-200 hover:bg-red-50 text-red-600 font-semibold rounded transition text-[11px]">
                                            <i class="fa-solid fa-trash-can"></i> Hapus
                                        </button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr data-pager-skip>
                            <td colspan="7" class="text-center py-8 text-gray-400">
                                <i class="fa-regular fa-folder-open text-3xl mb-2 block"></i>
                                Belum ada Laporan Hasil Pemeriksaan (LHP). Yang tampil di sini hanya dokumen dari SPT yang mencantumkan nama Anda.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-table-pager items="matches" label="LHP" />
    </div>
</x-app-layout>
