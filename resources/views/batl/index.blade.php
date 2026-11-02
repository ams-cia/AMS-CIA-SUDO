<x-app-layout>
    <x-feature-banner
        badge="BERITA ACARA TINDAK LANJUT (BATL)"
        icon="fa-solid fa-file-signature"
        title="Berita Acara Tindak Lanjut"
        description="Berita acara hasil pemantauan tindak lanjut rekomendasi audit per Surat Perintah Tugas — Draft disusun Penyelia, disetujui Penanggungjawab."
    >
        @if ($canCreate)
            <x-slot name="actions">
                <a href="{{ route('batls.create') }}" class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                    <i class="fa-solid fa-plus"></i> Buat Draft BATL
                </a>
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
            <h3 class="font-bold text-gray-700 text-sm"><i class="fa-solid fa-file-signature mr-2 text-citilinkDarkGreen"></i> Daftar Berita Acara Tindak Lanjut</h3>
            <span class="text-xs text-gray-500">Total: {{ count($batls) }} BATL</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-gray-100/70 border-b border-gray-200 text-[11px] font-bold text-gray-600 uppercase tracking-wider">
                        <th class="py-3 px-4">No. BATL</th>
                        <th class="py-3 px-4">Judul</th>
                        <th class="py-3 px-4">No. SPT Referensi</th>
                        <th class="py-3 px-4">Tanggal BATL</th>
                        <th class="py-3 px-4">Disusun Oleh</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody data-pager-rows class="divide-y divide-gray-100 text-xs text-gray-700">
                    @forelse ($batls as $batl)
                        <tr class="hover:bg-gray-50 transition">
                            <td class="py-3 px-4 font-mono font-bold text-citilinkDarkGreen">{{ $batl->nomor_batl }}</td>
                            <td class="py-3 px-4 font-semibold text-gray-900">{{ $batl->judul_batl }}</td>
                            <td class="py-3 px-4 font-mono">{{ $batl->spt->nomor_surat ?? '-' }}</td>
                            <td class="py-3 px-4 whitespace-nowrap">{{ $batl->tanggal_batl->format('d M Y') }}</td>
                            <td class="py-3 px-4">{{ $batl->creator->name ?? '-' }}</td>
                            <td class="py-3 px-4">
                                <span class="{{ $batl->status_meta['class'] }} font-bold px-2.5 py-1 rounded-full text-[10px] whitespace-nowrap"><i class="fa-solid {{ $batl->status_meta['icon'] }} mr-1"></i> {{ $batl->status_meta['label'] }}</span>
                            </td>
                            <td class="py-3 px-4 text-center whitespace-nowrap">
                                <a href="{{ route('batls.show', $batl) }}" class="inline-flex items-center gap-1 px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 font-semibold rounded transition text-[11px]">
                                    <i class="fa-solid fa-eye text-blue-600"></i> Lihat BATL
                                </a>
                                @if ($batl->canEdit(auth()->user()))
                                    <a href="{{ route('batls.edit', $batl) }}" class="inline-flex items-center gap-1 px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 font-semibold rounded transition text-[11px]">
                                        <i class="fa-solid fa-pen"></i> Edit
                                    </a>
                                @endif
                                @can('manage-data')
                                    <form method="POST" action="{{ route('batls.destroy', $batl) }}" class="inline" onsubmit="return confirm(@js("Hapus BATL {$batl->nomor_batl}?"))">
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
                                Belum ada Berita Acara Tindak Lanjut (BATL).
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-table-pager items="matches" label="BATL" />
    </div>
</x-app-layout>
