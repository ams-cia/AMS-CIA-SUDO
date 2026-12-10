{{-- Dokumen SPT format lama (Desk Audit / Special Audit) — akan diganti template resmi masing-masing --}}
            <!-- Official Document Paper Container (A4 Printable Style) -->
            <div x-ref="doc" @mouseup="captureSelection()" @keyup.shift="captureSelection()" @click="onDocClick($event)"
                class="spt-legacy bg-white p-12 rounded-xl shadow-2xl border border-gray-200 w-full max-w-4xl lg:mx-0 mx-auto text-gray-900 font-serif leading-relaxed print:p-0 print:shadow-none print:border-none">

                <!-- Header Kop Citilink -->
                <div class="border-b-2 border-gray-900 pb-3 mb-8 flex justify-between items-end">
                    <div>
                        <h1 class="text-3xl font-black text-citilinkDarkGreen tracking-tight italic font-sans">Citilink</h1>
                        <p class="text-[10px] font-bold tracking-widest text-gray-700 uppercase font-sans">PT CITILINK INDONESIA - DIVISI INTERNAL AUDIT</p>
                    </div>
                    <div class="text-right text-xs font-sans text-gray-600">
                        <span class="px-2.5 py-1 bg-gray-100 font-extrabold text-citilinkDarkGreen rounded border text-[11px] font-mono">
                            {{ $spt->tipe_spt ?? 'DA-001SPT' }}
                        </span>
                    </div>
                </div>

                <!-- Document Title & Nomor -->
                <div class="text-center my-8">
                    <h2 class="text-xl font-bold uppercase tracking-widest font-sans underline underline-offset-4 decoration-2">SURAT PERINTAH TUGAS</h2>
                    <p class="text-sm font-mono font-bold text-gray-800 mt-2" data-section="nomor">Nomor: {{ $spt->nomor_surat }}</p>
                </div>

                <!-- Document Body -->
                <div class="space-y-6 text-sm text-gray-900">
                    @foreach (['menimbang' => 'Menimbang', 'mengingat' => 'Memperhatikan'] as $field => $label)
                        <div class="flex gap-4">
                            <div class="w-32 font-bold shrink-0 font-sans">
                                {{ $label }}
                                @if ($review['canEdit'])
                                    <button type="button" x-show="editing !== '{{ $field }}'" @click="startEdit('{{ $field }}')"
                                        class="print:hidden mt-1 flex items-center gap-1 text-[10px] font-bold text-blue-600 hover:text-blue-800 bg-blue-50 hover:bg-blue-100 px-2 py-0.5 rounded-md transition">
                                        <i class="fa-solid fa-pen text-[9px]"></i> Edit
                                    </button>
                                @endif
                            </div>
                            <div class="shrink-0 font-bold">:</div>
                            <div class="flex-1 min-w-0">
                                <div data-section="{{ $field }}" x-show="editing !== '{{ $field }}'" class="whitespace-pre-line text-justify leading-relaxed">{{ trim($spt->{$field}) }}</div>
                                @include('spt.partials.section-editor', ['field' => $field])
                            </div>
                        </div>
                    @endforeach

                    <!-- MENUGASKAN -->
                    <div class="text-center font-bold tracking-widest my-6 text-base font-sans uppercase">
                        MENUGASKAN
                    </div>

                    <!-- Kepada (Tim Audit Table / List) -->
                    <div class="flex gap-4">
                        <div class="w-32 font-bold shrink-0 font-sans">Kepada</div>
                        <div class="shrink-0 font-bold">:</div>
                        <div class="flex-1 space-y-2" data-section="kepada">
                            <table class="w-full text-xs font-sans border-collapse border border-gray-300">
                                <tbody>
                                    <tr class="border-b border-gray-200">
                                        <td class="p-2 font-bold w-40 bg-gray-50 border-r border-gray-300">Penanggungjawab</td>
                                        <td class="p-2 font-bold text-gray-900">{{ $spt->penanggungjawab->formatted_name ?? $spt->penanggungjawab->name ?? '-' }}</td>
                                    </tr>
                                    <tr class="border-b border-gray-200">
                                        <td class="p-2 font-bold bg-gray-50 border-r border-gray-300 align-top">Penyelia</td>
                                        <td class="p-2 font-bold text-gray-900">{{ $spt->penyelia->formatted_name ?? '-' }}</td>
                                    </tr>
                                    <tr class="border-b border-gray-200">
                                        <td class="p-2 font-bold bg-gray-50 border-r border-gray-300 align-top">Ketua Tim</td>
                                        <td class="p-2 font-bold text-gray-900">{{ $spt->ketuaTim->formatted_name ?? '-' }}</td>
                                    </tr>
                                    <tr>
                                        <td class="p-2 font-bold bg-gray-50 border-r border-gray-300 align-top">Anggota Tim</td>
                                        <td class="p-2 text-gray-900">
                                            @if ($spt->anggotaTim && $spt->anggotaTim->count() > 0)
                                                <ol class="list-decimal pl-4 space-y-1">
                                                    @foreach ($spt->anggotaTim as $anggota)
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
                        <div class="w-32 font-bold shrink-0 font-sans">
                            Untuk
                            @if ($review['canEdit'])
                                <button type="button" x-show="editing !== 'memutuskan'" @click="startEdit('memutuskan')"
                                    class="print:hidden mt-1 flex items-center gap-1 text-[10px] font-bold text-blue-600 hover:text-blue-800 bg-blue-50 hover:bg-blue-100 px-2 py-0.5 rounded-md transition">
                                    <i class="fa-solid fa-pen text-[9px]"></i> Edit
                                </button>
                            @endif
                        </div>
                        <div class="shrink-0 font-bold">:</div>
                        <div class="flex-1 min-w-0">
                            <div data-section="memutuskan" x-show="editing !== 'memutuskan'" class="whitespace-pre-line text-justify leading-relaxed">{{ trim($spt->memutuskan) }}</div>
                            @include('spt.partials.section-editor', ['field' => 'memutuskan'])
                        </div>
                    </div>
                </div>

                <!-- Signature Footer -->
                <div class="mt-16 pt-8 flex justify-end text-sm font-sans">
                    <div class="text-left w-72 space-y-1 text-xs" data-section="penutup">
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
