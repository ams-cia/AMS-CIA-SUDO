{{-- Backend · Perubahan Format Surat (Super Admin): ringkasan seluruh jenis surat --}}
<x-app-layout>
    <x-feature-banner
        badge="BACKEND · PERUBAHAN FORMAT SURAT"
        icon="fa-solid fa-file-pen"
        title="Perubahan Format Surat"
        description="Ubah format kertas Surat Perintah Tugas, Audit Program, KKP, DTS, dan Laporan. Setelah format baru diaktifkan, dokumen di front end ikut berubah."
    />

    @include('backend.formats.flash')

    <div class="mb-6 bg-white rounded-xl border border-gray-200 shadow-sm p-5 text-sm text-gray-600">
        <h3 class="text-sm font-black text-gray-900 mb-2"><i class="fa-solid fa-circle-info text-citilinkDarkGreen mr-1.5"></i> Cara mengganti format</h3>
        <ol class="list-decimal pl-5 space-y-1">
            <li>Pilih jenis surat, lalu <strong>Buat Format Baru</strong> (salinan format sekarang) — atau import file Word format baru di dalam editor.</li>
            <li>Edit seperti di Word: teks, tabel, logo, font, margin, ukuran kertas. Isi dari sistem berupa <strong>kotak data</strong> biru yang dapat dipindah.</li>
            <li>Lihat <strong>Pratinjau</strong> dengan dokumen nyata, lalu <strong>Aktifkan</strong>.</li>
        </ol>
        <p class="mt-3 text-xs bg-amber-50 border border-amber-200 text-amber-900 rounded-lg px-3 py-2"><i class="fa-solid fa-shield-halved mr-1"></i>
            Dokumen yang <strong>sudah disetujui</strong> tetap memakai format saat disetujui. Format baru berlaku untuk dokumen draft, dalam review, dan dokumen baru.</p>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
        @foreach ($groups as $group)
            <a href="{{ route('backend.formats.group', $group['key']) }}" class="block bg-white rounded-xl border border-gray-200 hover:border-citilinkGreen shadow-sm p-5 transition" data-format-group="{{ $group['key'] }}">
                <div class="flex items-center gap-3">
                    <span class="w-11 h-11 rounded-xl bg-emerald-50 text-citilinkDarkGreen flex items-center justify-center text-lg shrink-0"><i class="fa-solid {{ $group['icon'] }}"></i></span>
                    <h3 class="text-base font-black text-gray-900">{{ $group['label'] }}</h3>
                    <i class="fa-solid fa-chevron-right text-gray-300 ml-auto"></i>
                </div>
                <ul class="mt-4 space-y-2">
                    @foreach ($group['types'] as $item)
                        <li class="flex items-center justify-between gap-3 text-xs">
                            <span class="text-gray-600 min-w-0 truncate">{{ $item['type']->label() }}</span>
                            <span class="flex items-center gap-1.5 shrink-0">
                                @if ($item['draft'])<span class="px-2 py-0.5 rounded-md bg-amber-50 text-amber-800 border border-amber-200 font-bold">Draft</span>@endif
                                <span class="px-2 py-0.5 rounded-md font-bold {{ $item['active'] ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-600' }}">{{ $item['active'] ? 'Versi '.$item['active']->version : 'Bawaan' }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            </a>
        @endforeach
    </div>
</x-app-layout>
