{{--
    Daftar BATL: kartu ringkasan per status (klik = saring) + progres tindak lanjut, panel filter (cari & tab status),
    lalu tabel BATL (10 baris/halaman). Pola tampilan sama dengan Follow Up (MTL) & Recommendations.
--}}
@php
    $statusMeta = [
        'DRAFT' => ['label' => 'Draft', 'badge' => 'bg-gray-100 text-gray-700 border-gray-200', 'dot' => 'bg-gray-400', 'bar' => 'border-l-gray-300', 'icon' => 'fa-pen', 'text' => 'text-gray-700', 'top' => 'border-t-gray-400'],
        'PENDING_APPROVAL' => ['label' => 'Menunggu Persetujuan', 'badge' => 'bg-amber-50 text-amber-700 border-amber-200', 'dot' => 'bg-amber-500', 'bar' => 'border-l-amber-400', 'icon' => 'fa-hourglass-half', 'text' => 'text-amber-600', 'top' => 'border-t-amber-500'],
        'APPROVED' => ['label' => 'Disetujui', 'badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'dot' => 'bg-emerald-500', 'bar' => 'border-l-emerald-400', 'icon' => 'fa-circle-check', 'text' => 'text-emerald-600', 'top' => 'border-t-emerald-500'],
    ];
    $statusOf = fn ($batl) => $batl->isApproved() ? 'APPROVED' : ($batl->status === 'PENDING_APPROVAL' ? 'PENDING_APPROVAL' : 'DRAFT');
    $allItems = $batls->flatMap->items;
    $itemTotal = $allItems->count();
    $itemClosed = $allItems->where('status', 'Closed')->count();
    $closedRate = $itemTotal ? (int) round($itemClosed / $itemTotal * 100) : 0;
@endphp
<x-app-layout>
    <x-feature-banner
        badge="BERITA ACARA TINDAK LANJUT (BATL)"
        icon="fa-solid fa-file-signature"
        title="Berita Acara Tindak Lanjut"
        description="Berita acara penandatanganan hasil tindak lanjut rekomendasi audit antara Group Divisi auditee dan Internal Audit — Draft disusun Penyelia, disetujui Penanggungjawab; status tindak lanjut diterapkan ke Follow Up (MTL)."
    >
        <x-slot name="actions">
            <a href="{{ route('tindak-lanjut.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-rotate-right"></i> Follow Up (MTL)
            </a>
            @if ($canCreate)
                <a href="{{ route('batls.create') }}" class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                    <i class="fa-solid fa-plus"></i> Buat Draft BATL
                </a>
            @endif
        </x-slot>
    </x-feature-banner>

    @if (session('status'))
        <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2">
            <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
        </div>
    @endif

    <div x-data="batlList()" class="space-y-6">
        {{-- Ringkasan: klik kartu untuk menyaring tabel --}}
        <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-4" data-batl-stats>
            <button type="button" @click="status = 'All'"
                class="text-left bg-white rounded-xl shadow-sm border border-gray-100 border-t-4 border-t-citilinkDarkGreen p-4 hover:shadow-md transition"
                :class="status === 'All' && 'ring-2 ring-citilinkGreen'">
                <p class="text-3xl font-black text-citilinkDarkGreen">{{ $counts['total'] }}</p>
                <p class="mt-1 text-[11px] font-bold uppercase tracking-wider text-gray-500"><i class="fa-solid fa-file-signature mr-1"></i> Total BATL</p>
            </button>
            @foreach (['DRAFT' => $counts['draft'], 'PENDING_APPROVAL' => $counts['pending'], 'APPROVED' => $counts['approved']] as $key => $value)
                <button type="button" @click="status = @js($key)"
                    class="text-left bg-white rounded-xl shadow-sm border border-gray-100 border-t-4 {{ $statusMeta[$key]['top'] }} p-4 hover:shadow-md transition"
                    :class="status === @js($key) && 'ring-2 ring-citilinkGreen'">
                    <p class="text-3xl font-black {{ $statusMeta[$key]['text'] }}">{{ $value }}</p>
                    <p class="mt-1 text-[11px] font-bold uppercase tracking-wider text-gray-500"><i class="fa-solid {{ $statusMeta[$key]['icon'] }} mr-1"></i> {{ $statusMeta[$key]['label'] }}</p>
                </button>
            @endforeach
            <div class="col-span-2 md:col-span-1 bg-gradient-to-br from-citilinkDarkGreen to-emerald-700 rounded-xl shadow-sm p-4 text-white" data-batl-rate>
                <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-100">Rekomendasi Closed</p>
                <p class="mt-1 text-3xl font-black">{{ $closedRate }}%</p>
                <div class="mt-2 h-1.5 rounded-full bg-white/20 overflow-hidden">
                    <div class="h-full rounded-full bg-citilinkGreen" style="width: {{ $closedRate }}%"></div>
                </div>
                <p class="mt-1.5 text-[10px] text-emerald-100">{{ $itemClosed }} dari {{ $itemTotal }} baris tindak lanjut di seluruh BATL</p>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            {{-- Panel filter --}}
            <div class="p-4 border-b border-gray-100 bg-gray-50 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="font-bold text-gray-700 text-sm"><i class="fa-solid fa-file-signature mr-2 text-citilinkDarkGreen"></i> Daftar Berita Acara Tindak Lanjut</h3>
                    <span class="text-xs text-gray-500">Menampilkan <strong class="text-gray-700" x-text="matches.length">{{ $counts['total'] }}</strong> dari {{ $counts['total'] }} BATL</span>
                </div>
                <div class="flex flex-col lg:flex-row gap-3">
                    <div class="relative flex-1">
                        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                        <input type="search" x-model="search" placeholder="Cari No. BATL, judul, auditee, SPT, atau laporan..." aria-label="Cari BATL"
                            class="w-full pl-8 border border-gray-200 rounded-lg text-xs py-2 focus:ring-1 focus:ring-citilinkGreen focus:border-citilinkGreen">
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5" role="tablist" aria-label="Filter status">
                        @foreach (['All' => ['Semua', $counts['total']], 'DRAFT' => ['Draft', $counts['draft']], 'PENDING_APPROVAL' => ['Menunggu', $counts['pending']], 'APPROVED' => ['Disetujui', $counts['approved']]] as $key => [$label, $value])
                            <button type="button" @click="status = @js($key)" role="tab" :aria-selected="status === @js($key)"
                                class="px-3 py-1.5 rounded-lg text-[11px] font-bold border transition"
                                :class="status === @js($key) ? 'bg-citilinkDarkGreen text-white border-citilinkDarkGreen' : 'bg-white text-gray-600 border-gray-200 hover:border-citilinkGreen'">
                                {{ $label }} <span class="ml-1 opacity-70">{{ $value }}</span>
                            </button>
                        @endforeach
                        <button type="button" @click="search = ''; status = 'All'" x-show="search || status !== 'All'" x-cloak
                            class="px-3 py-1.5 bg-white border border-gray-200 hover:border-red-300 hover:text-red-600 text-gray-600 text-[11px] font-bold rounded-lg transition">
                            <i class="fa-solid fa-xmark mr-1"></i> Reset
                        </button>
                    </div>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-100/70 border-b border-gray-200 text-[11px] font-bold text-gray-600 uppercase tracking-wider">
                            <th class="py-3 px-4">No. BATL</th>
                            <th class="py-3 px-4 min-w-[16rem]">Judul Pemeriksaan</th>
                            <th class="py-3 px-4">Auditee</th>
                            <th class="py-3 px-4">Laporan Rujukan</th>
                            <th class="py-3 px-4">Tindak Lanjut</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody data-pager-rows class="divide-y divide-gray-100 text-xs text-gray-700">
                        @forelse ($batls as $batl)
                            @php
                                $key = $statusOf($batl);
                                $meta = $statusMeta[$key];
                                $total = $batl->items->count();
                                $closed = $batl->items->where('status', 'Closed')->count();
                                $progress = $batl->items->where('status', 'In Progress')->count();
                                $open = $batl->items->where('status', 'Open')->count();
                            @endphp
                            <tr class="hover:bg-gray-50 transition border-l-4 {{ $meta['bar'] }}" data-status="{{ $key }}">
                                <td class="py-3 px-4 align-top whitespace-nowrap">
                                    <a href="{{ route('batls.show', $batl) }}" class="font-mono font-bold text-citilinkDarkGreen hover:underline">{{ $batl->nomor_batl }}</a>
                                    <p class="mt-1 text-[10px] text-gray-500"><i class="fa-regular fa-calendar mr-1 text-gray-400"></i>{{ $batl->tanggal_batl->locale('id')->translatedFormat('l, d M Y') }}</p>
                                </td>
                                <td class="py-3 px-4 align-top">
                                    <p class="font-bold text-gray-900 leading-snug">{{ $batl->judul_batl }}</p>
                                    <p class="mt-1 text-[10px] text-gray-400 font-mono">SPT {{ $batl->spt->nomor_surat ?? '-' }}</p>
                                    <p class="mt-0.5 text-[10px] text-gray-500"><i class="fa-solid fa-user-pen mr-1 text-gray-400"></i>{{ $batl->creator->name ?? ($batl->diajukan_nama ?: '-') }}</p>
                                </td>
                                <td class="py-3 px-4 align-top">
                                    <p class="font-semibold text-gray-800">{{ $batl->pihak_auditee ?: '-' }}</p>
                                    @if ($batl->kode_auditee)
                                        <span class="mt-1 inline-block px-1.5 py-0.5 rounded bg-gray-100 text-gray-600 font-mono font-bold text-[10px]">{{ $batl->kode_auditee }}</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4 align-top">
                                    @if ($batl->lhp)
                                        <a @if (in_array($batl->lhp->id, $openableLhps)) href="{{ route('lhps.show', $batl->lhp) }}" @endif class="font-mono text-[11px] font-semibold text-gray-700 hover:text-citilinkDarkGreen hover:underline">{{ $batl->lhp->nomor_lhp }}</a>
                                        <p class="mt-0.5 text-[10px] text-gray-400">{{ $batl->lhp->tanggal_lhp?->locale('id')->translatedFormat('d M Y') }}</p>
                                    @else
                                        <span class="text-gray-400 italic">Belum ada LHP</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4 align-top whitespace-nowrap">
                                    @if ($total)
                                        <p class="font-bold {{ $closed === $total ? 'text-emerald-600' : 'text-gray-700' }}">{{ $closed }}/{{ $total }} Closed</p>
                                        {{-- Komposisi status baris: Closed / In Progress / Open --}}
                                        <div class="mt-1 h-1.5 w-28 rounded-full bg-gray-100 overflow-hidden flex">
                                            @foreach ([[$closed, 'bg-emerald-500'], [$progress, 'bg-amber-400'], [$open, 'bg-red-400']] as [$n, $color])
                                                @if ($n)
                                                    <div class="h-full {{ $color }}" style="width: {{ $n / $total * 100 }}%"></div>
                                                @endif
                                            @endforeach
                                        </div>
                                        @if ($progress || $open)
                                            <p class="mt-1 text-[10px] text-gray-400">{{ $progress }} In Progress · {{ $open }} Open</p>
                                        @endif
                                    @else
                                        <span class="text-gray-400">-</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4 align-top">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border text-[10px] font-bold whitespace-nowrap {{ $meta['badge'] }}">
                                        <span class="w-1.5 h-1.5 rounded-full {{ $meta['dot'] }}"></span> {{ $meta['label'] }}
                                    </span>
                                    @if ($batl->approved_at)
                                        <p class="mt-1 text-[10px] text-gray-400">{{ $batl->approved_at->locale('id')->translatedFormat('d M Y') }}</p>
                                    @endif
                                </td>
                                <td class="py-3 px-4 align-top text-center whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        <a href="{{ route('batls.show', $batl) }}" class="inline-flex items-center gap-1 px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 font-semibold rounded-lg transition text-[11px]">
                                            <i class="fa-solid fa-eye text-blue-600"></i> Lihat
                                        </a>
                                        <a href="{{ route('batls.print', $batl) }}" target="_blank" title="Cetak / Save PDF" class="inline-flex items-center px-2.5 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 rounded-lg transition text-[11px]">
                                            <i class="fa-solid fa-print"></i>
                                        </a>
                                        @if ($batl->canEdit(auth()->user()))
                                            <a href="{{ route('batls.edit', $batl) }}" class="inline-flex items-center gap-1 px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 font-semibold rounded-lg transition text-[11px]">
                                                <i class="fa-solid fa-pen"></i> Edit
                                            </a>
                                        @endif
                                        @can('manage-data')
                                            <form method="POST" action="{{ route('batls.destroy', $batl) }}" class="inline" data-confirm="{{ "Hapus BATL {$batl->nomor_batl}?" }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="inline-flex items-center gap-1 px-3 py-1.5 bg-white border border-red-200 hover:bg-red-50 text-red-600 font-semibold rounded-lg transition text-[11px]">
                                                    <i class="fa-solid fa-trash-can"></i> Hapus
                                                </button>
                                            </form>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr data-pager-skip>
                                <td colspan="7" class="text-center py-12 text-gray-400">
                                    <i class="fa-solid fa-file-signature text-3xl mb-2 block text-gray-300"></i>
                                    <p class="font-semibold text-gray-500">Belum ada Berita Acara Tindak Lanjut (BATL).</p>
                                    <p class="mt-1 text-xs">BATL disusun Penyelia setelah auditee menyelesaikan tindak lanjut rekomendasi.</p>
                                </td>
                            </tr>
                        @endforelse
                        @if ($batls->isNotEmpty())
                            <tr data-pager-skip x-show="matches.length === 0" x-cloak>
                                <td colspan="7" class="text-center py-10 text-gray-400">
                                    <i class="fa-solid fa-filter-circle-xmark text-3xl mb-2 block"></i>
                                    Tidak ada BATL yang sesuai filter.
                                </td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>

            <x-table-pager items="matches" label="BATL" />
        </div>
    </div>

    <script>
        // Daftar BATL: pencarian teks + filter status, lalu dipaginasi 10 baris (window.amsPager)
        window.batlList = function () {
            return {
                search: '',
                status: 'All',
                rows: [],
                pager: window.amsPager(),

                init() {
                    const body = this.$el.querySelector('[data-pager-rows]');
                    this.rows = body ? Array.from(body.children).filter((row) => !row.hasAttribute('data-pager-skip')) : [];
                    window.Alpine.effect(() => this.render());
                },

                get matches() {
                    const query = this.search.trim().toLowerCase();

                    return this.rows.filter((row) => (this.status === 'All' || row.dataset.status === this.status)
                        && (!query || row.textContent.replace(/\s+/g, ' ').toLowerCase().includes(query)));
                },

                render() {
                    const visible = new Set(this.pager.slice(this.matches));
                    this.rows.forEach((row) => { row.style.display = visible.has(row) ? '' : 'none'; });
                },
            };
        };
    </script>
</x-app-layout>
