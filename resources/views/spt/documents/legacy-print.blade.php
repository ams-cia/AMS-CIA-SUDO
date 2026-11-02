{{-- Dokumen cetak SPT format lama (Desk Audit / Special Audit) --}}
    <!-- Official Document Paper Container -->
    <div class="bg-white p-12 max-w-4xl mx-auto text-gray-900 shadow-xl border border-gray-200 print:shadow-none print:border-none print:p-0">
        
        <!-- Header Kop Citilink -->
        <div class="border-b-2 border-gray-900 pb-3 mb-8 flex justify-between items-end">
            <div>
                <h1 class="text-3xl font-black text-emerald-800 tracking-tight italic font-sans">Citilink</h1>
                <p class="text-[10px] font-bold tracking-widest text-gray-700 uppercase font-sans">PT CITILINK INDONESIA - DIVISI INTERNAL AUDIT</p>
            </div>
            <div class="text-right text-xs font-sans text-gray-600">
                <span class="px-2 py-0.5 border border-gray-400 font-mono font-bold text-[10px]">
                    {{ $spt->tipe_spt ?? 'DA-001SPT' }}
                </span>
            </div>
        </div>

        <!-- Title & Nomor -->
        <div class="text-center my-8">
            <h2 class="text-xl font-bold uppercase tracking-widest font-sans underline underline-offset-4 decoration-2">SURAT PERINTAH TUGAS</h2>
            <p class="text-sm font-mono font-bold text-gray-800 mt-2">Nomor: {{ $spt->nomor_surat }}</p>
        </div>

        <!-- Document Body -->
        <div class="space-y-6 text-sm text-gray-900">
            <!-- Menimbang -->
            <div class="flex gap-4">
                <div class="w-32 font-bold shrink-0 font-sans">Menimbang</div>
                <div class="shrink-0 font-bold">:</div>
                <div class="flex-1 whitespace-pre-line text-justify leading-relaxed">
                    {{ $spt->menimbang }}
                </div>
            </div>

            <!-- Memperhatikan / Mengingat -->
            <div class="flex gap-4">
                <div class="w-32 font-bold shrink-0 font-sans">Memperhatikan</div>
                <div class="shrink-0 font-bold">:</div>
                <div class="flex-1 whitespace-pre-line text-justify leading-relaxed">
                    {{ $spt->mengingat }}
                </div>
            </div>

            <!-- MENUGASKAN -->
            <div class="text-center font-bold tracking-widest my-6 text-base font-sans uppercase">
                MENUGASKAN
            </div>

            <!-- Kepada -->
            <div class="flex gap-4">
                <div class="w-32 font-bold shrink-0 font-sans">Kepada</div>
                <div class="shrink-0 font-bold">:</div>
                <div class="flex-1">
                    <table class="w-full text-xs font-sans border-collapse border border-gray-400">
                        <tbody>
                            <tr class="border-b border-gray-300">
                                <td class="p-2 font-bold w-40 bg-gray-50 border-r border-gray-300">Penanggungjawab</td>
                                <td class="p-2 font-bold text-gray-900">{{ $spt->penanggungjawab->formatted_name ?? $spt->penanggungjawab->name ?? '-' }}</td>
                            </tr>
                            <tr class="border-b border-gray-300">
                                <td class="p-2 font-bold bg-gray-50 border-r border-gray-300 align-top">Penyelia</td>
                                <td class="p-2 font-bold text-gray-900">
                                    {{ $spt->penyelia->formatted_name ?? ($spt->penyelia_id ? (\App\Models\User::find($spt->penyelia_id)->formatted_name ?? '-') : '-') }}
                                </td>
                            </tr>
                            <tr class="border-b border-gray-300">
                                <td class="p-2 font-bold bg-gray-50 border-r border-gray-300 align-top">Ketua Tim</td>
                                <td class="p-2 font-bold text-gray-900">
                                    {{ $spt->ketuaTim->formatted_name ?? ($spt->ketua_tim_id ? (\App\Models\User::find($spt->ketua_tim_id)->formatted_name ?? '-') : '-') }}
                                </td>
                            </tr>
                            <tr>
                                <td class="p-2 font-bold bg-gray-50 border-r border-gray-300 align-top">Anggota Tim</td>
                                <td class="p-2 text-gray-900">
                                    @if($spt->anggotaTim && $spt->anggotaTim->count() > 0)
                                        <ol class="list-decimal pl-4 space-y-1">
                                            @foreach($spt->anggotaTim as $anggota)
                                                <li>{{ $anggota->formatted_name }}</li>
                                            @endforeach
                                        </ol>
                                    @else
                                        <span class="text-gray-500 italic">Tidak ada anggota tim</span>
                                    @endif
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Untuk -->
            <div class="flex gap-4 pt-2">
                <div class="w-32 font-bold shrink-0 font-sans">Untuk</div>
                <div class="shrink-0 font-bold">:</div>
                <div class="flex-1 whitespace-pre-line text-justify leading-relaxed">
                    {{ $spt->memutuskan }}
                </div>
            </div>
        </div>

        <!-- Signature Footer -->
        <div class="mt-16 pt-8 flex justify-end text-sm font-sans">
            <div class="text-left w-72 space-y-1 text-xs">
                <p><span class="font-bold">Dikeluarkan di</span>: {{ $spt->lokasi ?? 'Tangerang' }}</p>
                <p><span class="font-bold">Pada tanggal</span>: {{ \Carbon\Carbon::parse($spt->tanggal_surat)->format('d F Y') }}</p>
                <div class="pt-4 font-bold uppercase tracking-wider text-gray-900">
                    PT CITILINK INDONESIA
                </div>
                <div class="h-24 flex items-end">
                    <div class="border-b border-gray-900 w-full font-bold text-sm uppercase text-gray-900">
                        {{ $spt->ditugaskan_oleh ?: ($spt->penanggungjawab->name ?? 'DIREKTUR UTAMA') }}
                    </div>
                </div>
                <p class="font-bold text-xs uppercase text-gray-700">DIREKTUR UTAMA</p>
            </div>
        </div>

    </div>
