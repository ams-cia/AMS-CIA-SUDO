@use('App\Models\Exsum')
<x-app-layout>
    <x-feature-banner
        badge="LAPORAN HASIL PEMERIKSAAN (LHP)"
        icon="fa-solid fa-file-contract"
        title="Laporan Audit"
        description="Penerbitan, konsolidasi, dan dokumentasi resmi laporan akhir audit internal PT Citilink Indonesia sesuai pedoman Standar IAM 2023 Bab 6. Laporan PKPT dilengkapi Executive Summary (EXSUM) — klik nomor Laporan untuk membukanya."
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

    @php
        $user = auth()->user();
        $typeTones = ['PKPT' => 'bg-blue-50 text-blue-700 border-blue-200', 'Desk Audit' => 'bg-violet-50 text-violet-700 border-violet-200', 'Special Audit' => 'bg-orange-50 text-orange-700 border-orange-200'];
    @endphp

    @php
        // Ringkasan (bukan filter): status Laporan & EXSUM PKPT
        $lhpTotal = count($lhps);
        $lhpBy = collect($lhps)->countBy(fn ($item) => in_array($item->status, ['APPROVED', 'FINAL'], true) ? 'APPROVED' : ($item->status ?: 'DRAFT'));
        $lhpApproved = $lhpBy['APPROVED'] ?? 0;
        $lhpCompleted = collect($lhps)->filter->isCompleted()->count();
        $pkptLhps = collect($lhps)->filter(fn ($item) => Exsum::appliesTo($item));
        $exsumFinal = $pkptLhps->filter(fn ($item) => $item->exsum?->isFinal())->count();
        $lhpShare = fn ($value) => $lhpTotal ? (int) round($value / $lhpTotal * 100) : 0;
    @endphp

    <div class="ams-aa3d ams-list3d space-y-6">
    <div class="grid grid-cols-2 lg:grid-cols-4 2xl:grid-cols-5 gap-4" data-lhp-stats>
        @foreach ([
            ['Total Laporan', $lhpTotal, 'aa-tone-brand', 'fa-file-contract', $pkptLhps->count().' PKPT · '.($lhpTotal - $pkptLhps->count()).' non-PKPT', $lhpTotal ? 100 : 0],
            ['Draft', $lhpBy['DRAFT'] ?? 0, 'aa-tone-slate', 'fa-pen', 'disusun Penyelia', $lhpShare($lhpBy['DRAFT'] ?? 0)],
            ['Menunggu Persetujuan', $lhpBy['PENDING_APPROVAL'] ?? 0, 'aa-tone-amber', 'fa-hourglass-half', 'menunggu Penanggungjawab', $lhpShare($lhpBy['PENDING_APPROVAL'] ?? 0)],
            ['Disetujui', $lhpApproved, 'aa-tone-green', 'fa-circle-check', $lhpCompleted.' sudah bertanda tangan', $lhpShare($lhpApproved)],
        ] as $index => [$label, $value, $tone, $icon, $hint, $bar])
            <x-list3d.kpi static :tone="$tone" :label="$label" :value="$value" :icon="$icon" :hint="$hint" :delay="$index * 60" :bar="$bar" />
        @endforeach
        <x-list3d.hero title="Laporan Disetujui" icon="fa-file-circle-check" :value="$lhpApproved" :percent="$lhpShare($lhpApproved)"
            spread-title="Sebaran Status Laporan"
            :spread="[['Draft', $lhpBy['DRAFT'] ?? 0, 'bg-slate-300'], ['Menunggu', $lhpBy['PENDING_APPROVAL'] ?? 0, 'bg-amber-300'], ['Disetujui', $lhpApproved, 'bg-lime-300']]">
            <p>EXSUM Final {{ $exsumFinal }} dari {{ $pkptLhps->count() }} Laporan PKPT</p>
            <p class="text-white/70">{{ $lhpShare($lhpApproved) }}% Laporan sudah disetujui</p>
        </x-list3d.hero>
    </div>

    <div x-data="amsRowTable()" class="aa-card overflow-hidden" style="animation-delay: 300ms">
        <div class="aa-table-head p-4 flex flex-wrap justify-between items-center gap-2">
            <h3 class="font-bold text-gray-800 text-sm flex items-center gap-2.5"><span class="aa-icon aa-icon-sm aa-tone-brand"><i class="fa-solid fa-file-contract"></i></span> Daftar Laporan Hasil Pemeriksaan</h3>
            <div class="flex items-center gap-3">
                <span class="hidden sm:inline-flex items-center gap-1 text-[11px] text-gray-500"><i class="fa-solid fa-chevron-right text-[9px] text-gray-400"></i> Klik nomor Laporan PKPT untuk membuka EXSUM</span>
                <span class="px-2.5 py-1 rounded-full bg-white/80 border border-gray-200 text-[11px] font-semibold text-gray-600 shadow-sm"><i class="fa-solid fa-list-ol mr-1 text-citilinkDarkGreen"></i>Total: {{ count($lhps) }} LHP</span>
            </div>
        </div>

        <div class="overflow-x-auto">
            {{-- Tiap Laporan = satu <tbody> (baris utama + panel EXSUM); paginasi per Laporan --}}
            <table class="aa-table w-full text-left border-collapse" data-pager-rows>
                <thead data-pager-skip>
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
                @forelse($lhps as $lhp)
                    @php
                        $spt = $lhp->spt;
                        $type = $spt?->officialLayout()['label'] ?? 'PKPT';
                        $pkpt = Exsum::appliesTo($lhp);
                        $exsum = $pkpt ? $lhp->exsum : null;
                        $canCreateExsum = $pkpt && ! $exsum && Exsum::canCreateFor($lhp, $user);
                        $isPj = Exsum::isPenanggungjawabOf($spt, $user);
                    @endphp
                    <tbody x-data="{ open: false }" class="border-b border-gray-100" data-lhp-group @if ($pkpt) data-lhp-pkpt @endif>
                        <tr class="transition" :class="open ? 'bg-emerald-50/50' : 'hover:bg-gray-50'">
                            <td class="py-3 px-4 align-top whitespace-nowrap">
                                @if ($pkpt)
                                    {{-- Klik nomor Laporan PKPT: buka / tutup panel EXSUM --}}
                                    <button type="button" @click="open = ! open" :aria-expanded="open" data-lhp-toggle
                                        class="inline-flex items-center gap-2 font-mono text-xs font-bold text-citilinkDarkGreen hover:underline">
                                        <i class="fa-solid fa-chevron-right text-[10px] text-gray-400 transition-transform" :style="open ? 'transform: rotate(90deg)' : ''"></i>
                                        <span>{{ $lhp->nomor_lhp }}</span>
                                    </button>
                                    <div class="mt-1 pl-5">
                                        @if ($exsum)
                                            @php $meta = $exsum->statusMeta(); @endphp
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded border text-[10px] font-bold {{ $meta['class'] }}" data-exsum-chip><i class="fa-solid {{ $meta['icon'] }} text-[9px]"></i> EXSUM {{ $meta['label'] }}</span>
                                        @elseif ($lhp->isApproved())
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded border text-[10px] font-bold {{ $isPj ? 'bg-amber-100 text-amber-800 border-amber-200' : 'bg-gray-50 text-gray-500 border-gray-200' }}" data-exsum-chip><i class="fa-solid {{ $isPj ? 'fa-bell' : 'fa-hourglass-half' }} text-[9px]"></i> {{ $isPj ? 'Perlu EXSUM' : 'EXSUM belum dibuat' }}</span>
                                        @else
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded border text-[10px] font-bold bg-gray-50 text-gray-400 border-gray-200" data-exsum-chip><i class="fa-solid fa-lock text-[9px]"></i> EXSUM terkunci</span>
                                        @endif
                                    </div>
                                @else
                                    <span class="aa-id text-xs ml-[18px]">{{ $lhp->nomor_lhp }}</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 align-top">
                                <p class="font-semibold text-gray-900 text-xs">{{ $lhp->judul_lhp }}</p>
                                <span class="mt-1 inline-flex items-center px-1.5 py-0.5 rounded border text-[10px] font-bold {{ $typeTones[$type] ?? 'bg-gray-50 text-gray-600 border-gray-200' }}" data-lhp-type>{{ $type }}</span>
                            </td>
                            <td class="py-3 px-4 align-top font-mono text-[11px] text-gray-600"><i class="fa-solid fa-file-signature mr-1 text-gray-400"></i>{{ $spt->nomor_surat ?? '-' }}</td>
                            <td class="py-3 px-4 align-top whitespace-nowrap text-xs">
                                {{ \Carbon\Carbon::parse($lhp->tanggal_lhp)->format('d M Y') }}
                            </td>
                            <td class="py-3 px-4 align-top text-xs">{{ $lhp->creator->name ?? '-' }}</td>
                            <td class="py-3 px-4 align-top">
                                <span class="aa-pill {{ $lhp->status_meta['class'] }} font-bold px-2.5 py-1 rounded-full text-[10px] whitespace-nowrap inline-flex items-center"><i class="fa-solid {{ $lhp->status_meta['icon'] }} mr-1"></i> {{ $lhp->status_meta['label'] }}</span>
                                @if ($lhp->isCompleted())
                                    {{-- Laporan bertanda tangan sudah diunggah (isi MTL sudah masuk menu Recommendations) --}}
                                    <span class="mt-1 inline-flex items-center gap-1 bg-green-50 text-green-700 border border-green-200 font-bold px-2 py-0.5 rounded-full text-[10px] whitespace-nowrap" title="Laporan bertanda tangan sudah diunggah"><i class="fa-solid fa-flag-checkered"></i> Completed</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 align-top text-center whitespace-nowrap text-xs">
                                <a href="{{ route('lhps.show', $lhp->id) }}" class="aa-act aa-act-primary">
                                    <i class="fa-solid fa-eye"></i> Lihat LHP Dokumen
                                </a>
                                @if ($lhp->canEdit($user))
                                    <a href="{{ route('lhps.edit', $lhp) }}" class="aa-act">
                                        <i class="fa-solid fa-pen"></i> Edit
                                    </a>
                                @endif
                                @can('manage-data')
                                    <form method="POST" action="{{ route('lhps.destroy', $lhp) }}" class="inline" data-confirm="{{ "Hapus LHP {$lhp->nomor_lhp}?" }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="aa-act aa-act-danger">
                                            <i class="fa-solid fa-trash-can"></i> Hapus
                                        </button>
                                    </form>
                                @endcan
                                @if ($pkpt)
                                    <button type="button" @click="open = ! open" class="mt-1.5 block mx-auto text-[10px] font-semibold text-gray-500 hover:text-citilinkDarkGreen">
                                        <span x-text="open ? 'Sembunyikan EXSUM' : 'Lihat EXSUM'"></span>
                                    </button>
                                @endif
                            </td>
                        </tr>

                        @if ($pkpt)
                            {{-- Panel Executive Summary (hanya Laporan PKPT) --}}
                            <tr x-show="open" x-cloak class="bg-gray-50/70" data-exsum-panel>
                                <td></td>
                                <td colspan="6" class="pb-4 pr-4">
                                    <div class="exsum-panel rounded-xl border border-gray-200 bg-white shadow-sm overflow-hidden">
                                        <div class="flex items-center justify-between gap-3 px-4 py-2 bg-gradient-to-r from-citilinkDarkGreen to-emerald-700 text-white">
                                            <p class="text-[11px] font-black uppercase tracking-wider"><i class="fa-solid fa-file-invoice mr-1.5"></i> Executive Summary (EXSUM)</p>
                                            <span class="text-[10px] text-emerald-100">Untuk Direktur Utama · disusun Penanggungjawab {{ $spt?->penanggungjawab?->name ?? '-' }}</span>
                                        </div>

                                        @if ($exsum)
                                            @php
                                                $meta = $exsum->statusMeta();
                                                $counts = $exsum->ratingCounts();
                                                $lessons = $exsum->lessonLines();
                                            @endphp
                                            <div class="p-4 grid gap-4 md:grid-cols-[minmax(0,1fr)_auto] items-start" data-exsum-summary>
                                                <div class="space-y-2 min-w-0">
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <a href="{{ route('exsums.show', $exsum) }}" class="font-mono text-xs font-bold text-citilinkDarkGreen hover:underline">{{ $exsum->nomor }}</a>
                                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border text-[10px] font-bold {{ $meta['class'] }}"><i class="fa-solid {{ $meta['icon'] }}"></i> {{ $meta['label'] }}</span>
                                                        <span class="text-[11px] text-gray-500"><i class="fa-regular fa-calendar mr-1"></i>{{ $exsum->tanggal?->locale('id')->translatedFormat('d F Y') }}</span>
                                                    </div>
                                                    <div class="flex flex-wrap items-center gap-1.5" data-exsum-ratings>
                                                        <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400 mr-0.5">Rating Temuan</span>
                                                        @foreach (Exsum::RATINGS as $rating)
                                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md border text-[11px] font-bold {{ Exsum::RATING_STYLES[$rating]['class'] }}">
                                                                <span class="w-1.5 h-1.5 rounded-full {{ Exsum::RATING_STYLES[$rating]['dot'] }}"></span>{{ $counts[$rating] }} {{ $rating }}
                                                            </span>
                                                        @endforeach
                                                    </div>
                                                    <div class="text-[11px] text-gray-600">
                                                        <p class="font-bold text-gray-700"><i class="fa-solid fa-lightbulb mr-1 text-amber-500"></i> Lesson Learned</p>
                                                        @if ($lessons)
                                                            <ul class="mt-0.5 list-disc pl-5 space-y-0.5">
                                                                @foreach (array_slice($lessons, 0, 3) as $line)
                                                                    <li>{{ \Illuminate\Support\Str::limit($line, 160) }}</li>
                                                                @endforeach
                                                            </ul>
                                                            @if (count($lessons) > 3)<p class="text-[10px] text-gray-400 mt-0.5">+{{ count($lessons) - 3 }} pelajaran lainnya</p>@endif
                                                        @else
                                                            <p class="italic text-gray-400">Belum diisi.</p>
                                                        @endif
                                                    </div>
                                                </div>
                                                <div class="flex flex-wrap md:flex-col gap-1.5 md:items-stretch">
                                                    <a href="{{ route('exsums.show', $exsum) }}" class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-[11px] font-bold rounded-lg shadow-sm transition">
                                                        <i class="fa-solid fa-eye"></i> Lihat EXSUM
                                                    </a>
                                                    @if ($exsum->canEdit($user))
                                                        <a href="{{ route('exsums.edit', $exsum) }}" class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 text-[11px] font-bold rounded-lg transition">
                                                            <i class="fa-solid fa-pen"></i> Edit EXSUM
                                                        </a>
                                                    @endif
                                                    <a href="{{ route('exsums.print', $exsum) }}" target="_blank" class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 text-[11px] font-bold rounded-lg transition">
                                                        <i class="fa-solid fa-print"></i> Cetak
                                                    </a>
                                                    @can('manage-data')
                                                        <form method="POST" action="{{ route('exsums.destroy', $exsum) }}" data-confirm="{{ "Hapus EXSUM {$exsum->nomor}?" }}">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-1.5 bg-white border border-red-200 hover:bg-red-50 text-red-600 text-[11px] font-bold rounded-lg transition">
                                                                <i class="fa-solid fa-trash-can"></i> Hapus
                                                            </button>
                                                        </form>
                                                    @endcan
                                                </div>
                                            </div>
                                        @else
                                            <div class="p-4 flex flex-wrap items-center justify-between gap-3" data-exsum-empty>
                                                <div class="flex items-start gap-3 text-xs">
                                                    @if (! $lhp->isApproved())
                                                        <span class="w-9 h-9 shrink-0 rounded-xl bg-gray-100 text-gray-400 flex items-center justify-center"><i class="fa-solid fa-lock"></i></span>
                                                        <div>
                                                            <p class="font-bold text-gray-700">EXSUM belum dapat dibuat</p>
                                                            <p class="text-gray-500">EXSUM dapat dibuat setelah Laporan Audit ini disetujui Penanggungjawab (status saat ini: {{ $lhp->status_meta['label'] }}).</p>
                                                        </div>
                                                    @elseif ($canCreateExsum)
                                                        <span class="w-9 h-9 shrink-0 rounded-xl bg-amber-100 text-amber-600 flex items-center justify-center"><i class="fa-solid fa-bell"></i></span>
                                                        <div>
                                                            <p class="font-bold text-gray-700">Laporan sudah disetujui — EXSUM siap disusun</p>
                                                            <p class="text-gray-500">Isian awal diambil dari Laporan: poin hasil per temuan, UIC, dan rekomendasi. Beri rating High / Moderate / Low setiap temuan dan isi lesson learned.</p>
                                                        </div>
                                                    @else
                                                        <span class="w-9 h-9 shrink-0 rounded-xl bg-sky-50 text-sky-600 flex items-center justify-center"><i class="fa-solid fa-hourglass-half"></i></span>
                                                        <div>
                                                            <p class="font-bold text-gray-700">Menunggu Penanggungjawab menyusun EXSUM</p>
                                                            <p class="text-gray-500">EXSUM disusun oleh Penanggungjawab SPT: {{ $spt?->penanggungjawab?->name ?? '-' }}.</p>
                                                        </div>
                                                    @endif
                                                </div>
                                                @if ($canCreateExsum)
                                                    <a href="{{ route('exsums.create', ['lhp' => $lhp->id]) }}" data-exsum-create
                                                        class="inline-flex items-center gap-1.5 px-4 py-2 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition">
                                                        <i class="fa-solid fa-plus"></i> Buat EXSUM
                                                    </a>
                                                @elseif (! $lhp->isApproved() && $isPj)
                                                    <span class="inline-flex items-center gap-1.5 px-4 py-2 bg-gray-100 text-gray-400 text-xs font-black rounded-xl cursor-not-allowed select-none" aria-disabled="true"
                                                        title="EXSUM baru dapat dibuat setelah Laporan Audit disetujui." data-exsum-create-disabled>
                                                        <i class="fa-solid fa-plus"></i> Buat EXSUM
                                                    </span>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endif
                    </tbody>
                @empty
                    <tbody data-pager-skip>
                        <tr>
                            <td colspan="7" class="text-center py-8 text-gray-400">
                                <i class="fa-regular fa-folder-open text-3xl mb-2 block"></i>
                                Belum ada Laporan Hasil Pemeriksaan (LHP). Yang tampil di sini hanya dokumen dari SPT yang mencantumkan nama Anda.
                            </td>
                        </tr>
                    </tbody>
                @endforelse
            </table>
        </div>

        <x-table-pager items="matches" label="LHP" />
    </div>
    </div>
</x-app-layout>
