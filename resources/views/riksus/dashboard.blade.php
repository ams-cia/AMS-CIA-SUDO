{{-- Dashboard portal Audit Khusus (Riksus): ringkasan SPT, KKP, Laporan Audit Riksus. --}}
<x-app-layout>
    <x-slot name="header">Dashboard Audit Khusus</x-slot>

    <x-feature-banner badge="AUDIT KHUSUS (RIKSUS)" :title="'Selamat datang, ' . Auth::user()->name" icon="fa-solid fa-user-secret">
        <x-slot name="description">
            Portal pemeriksaan khusus. Alur: <strong class="text-white">IOC</strong> → <strong class="text-white">SPT</strong> →
            <strong class="text-white">KKP</strong> → <strong class="text-white">Laporan Audit</strong>.
            Dokumen di portal ini tidak tampil di portal Audit Reguler.
            @if ($pendingTotal)
                Ada <strong class="text-white">{{ $pendingTotal }}</strong> dokumen menunggu persetujuan Anda.
            @endif
        </x-slot>
    </x-feature-banner>

    {{-- Alur proses Riksus --}}
    <div class="mb-6 flex flex-wrap items-center gap-2 text-xs font-bold">
        @foreach ([['IOC', 'fa-solid fa-envelope-open-text', route('riksus.ioc.index')], ['SPT', 'fa-solid fa-file-signature', route('spt.index')], ['KKP', 'fa-regular fa-folder-open', route('working-papers.index')], ['Laporan Audit', 'fa-solid fa-file-contract', route('lhps.index')]] as [$label, $icon, $url])
            <a href="{{ $url }}" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-red-100 text-citilinkDarkGreen shadow-sm hover:shadow-md hover:-translate-y-0.5 transition">
                <span class="w-6 h-6 rounded-lg bg-red-50 flex items-center justify-center"><i class="{{ $icon }}"></i></span> {{ $label }}
            </a>
            @unless ($loop->last)
                <i class="fa-solid fa-chevron-right text-gray-300 text-[10px]"></i>
            @endunless
        @endforeach
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-6">
        @foreach ($modules as $module)
            <a href="{{ $module['url'] }}" class="block bg-white rounded-2xl border border-gray-100 shadow-sm hover:shadow-md transition p-5">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-[10px] uppercase tracking-widest text-gray-500 font-bold mb-1">{{ $module['title'] }}</h3>
                        <div class="text-3xl font-extrabold text-gray-900">{{ $module['total'] }}</div>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-citilinkDarkGreen text-white flex items-center justify-center shadow">
                        <i class="{{ $module['icon'] }}"></i>
                    </div>
                </div>
                <dl class="mt-4 space-y-1.5 text-xs">
                    @foreach ($module['rows'] as $label => $count)
                        <div class="flex items-center justify-between">
                            <dt class="text-gray-500">{{ $label }}</dt>
                            <dd class="font-bold text-gray-800">{{ $count }}</dd>
                        </div>
                    @endforeach
                </dl>
                @if ($module['pending'])
                    <p class="mt-3 inline-flex items-center gap-1.5 text-[11px] font-bold text-red-700 bg-red-50 px-2 py-1 rounded-lg">
                        <i class="fa-solid fa-bell"></i> {{ $module['pending'] }} menunggu persetujuan Anda
                    </p>
                @endif
            </a>
        @endforeach
    </div>

    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
            <h2 class="text-sm font-extrabold text-gray-900">SPT Audit Khusus Terbaru</h2>
            <a href="{{ route('spt.index') }}" class="text-xs font-bold text-citilinkDarkGreen hover:underline">Lihat semua</a>
        </div>
        @if ($recentSpts->isEmpty())
            <p class="px-5 py-10 text-center text-sm text-gray-500">Belum ada SPT Audit Khusus.</p>
        @else
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-[11px] uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-5 py-2.5 text-left">Nomor SPT</th>
                        <th class="px-5 py-2.5 text-left">Perihal</th>
                        <th class="px-5 py-2.5 text-left">Group Divisi</th>
                        <th class="px-5 py-2.5 text-left">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($recentSpts as $spt)
                        <tr class="hover:bg-gray-50">
                            <td class="px-5 py-2.5 font-semibold"><a href="{{ route('spt.show', $spt) }}" class="text-citilinkDarkGreen hover:underline">{{ $spt->nomor_surat }}</a></td>
                            <td class="px-5 py-2.5 text-gray-700">{{ $spt->perihal }}</td>
                            <td class="px-5 py-2.5 text-gray-600">{{ $spt->department?->name ?? '-' }}</td>
                            <td class="px-5 py-2.5"><span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-gray-100 text-gray-700">{{ $spt->status }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-app-layout>
