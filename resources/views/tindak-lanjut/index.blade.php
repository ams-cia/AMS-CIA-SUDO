{{--
    Monitoring Tindak Lanjut (MTL): kartu ringkasan per status (klik = saring), pencarian, filter Group Divisi & tab status,
    lalu tabel temuan + rekomendasi (10 baris/halaman). Status pemantauan mengikuti Finding::follow_up_status.
    Ubah status tetap lewat tindak-lanjut.update (PROSES / CLOSED / OVERDUE).
--}}
@php
    use App\Support\RichText;
    use Illuminate\Support\Str;

    $statusMeta = [
        'Open' => ['label' => 'Open', 'badge' => 'bg-sky-50 text-sky-700 border-sky-200', 'dot' => 'bg-sky-500', 'bar' => 'border-l-sky-400', 'icon' => 'fa-circle-dot', 'text' => 'text-sky-600', 'top' => 'border-t-sky-500'],
        'In Progress' => ['label' => 'In Progress', 'badge' => 'bg-amber-50 text-amber-700 border-amber-200', 'dot' => 'bg-amber-500', 'bar' => 'border-l-amber-400', 'icon' => 'fa-hourglass-half', 'text' => 'text-amber-600', 'top' => 'border-t-amber-500'],
        'Overdue' => ['label' => 'Overdue', 'badge' => 'bg-red-50 text-red-700 border-red-200', 'dot' => 'bg-red-500', 'bar' => 'border-l-red-400', 'icon' => 'fa-triangle-exclamation', 'text' => 'text-red-600', 'top' => 'border-t-red-500'],
        'Closed' => ['label' => 'Closed', 'badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'dot' => 'bg-emerald-500', 'bar' => 'border-l-emerald-400', 'icon' => 'fa-circle-check', 'text' => 'text-emerald-600', 'top' => 'border-t-emerald-500'],
    ];
    $total = $findings->count();
    $rate = $total ? round($counts['Closed'] / $total * 100) : 0;
@endphp
<x-app-layout>
    <x-feature-banner
        badge="FOLLOW UP (MTL)"
        icon="fa-solid fa-rotate-right"
        title="Monitoring Tindak Lanjut (MTL)"
        description="Pemantauan, verifikasi status, dan evaluasi penyelesaian tindak lanjut atas rekomendasi hasil audit internal oleh Group Divisi sesuai Standar IAM 2023 Bab 7."
    >
        <x-slot name="actions">
            <a href="{{ route('recommendations.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-regular fa-lightbulb"></i> Recommendations
            </a>
            <a href="{{ route('batls.index') }}" class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                <i class="fa-solid fa-file-signature"></i> Berita Acara (BATL)
            </a>
        </x-slot>
    </x-feature-banner>

    @if (session('status'))
        <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2">
            <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
        </div>
    @endif

    <div x-data="mtlMonitor()" class="ams-aa3d ams-list3d space-y-6">
        {{-- Ringkasan 3D: klik kartu untuk menyaring tabel (komponen x-list3d.*) --}}
        @php
            $mtlTone = ['Open' => 'aa-tone-sky', 'In Progress' => 'aa-tone-amber', 'Overdue' => 'aa-tone-red', 'Closed' => 'aa-tone-green'];
            $mtlHint = ['Open' => 'belum ditindaklanjuti', 'In Progress' => 'sedang ditindaklanjuti', 'Overdue' => 'melewati target', 'Closed' => 'terverifikasi selesai'];
            $mtlShare = fn ($value) => $total ? (int) round($value / $total * 100) : 0;
        @endphp
        <div class="grid grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6 gap-4" data-mtl-stats>
            <x-list3d.kpi tone="aa-tone-brand" label="Total Rekomendasi" :value="$total" icon="fa-list-check" hint="dipantau tindak lanjutnya" :bar="$total ? 100 : 0" bar-label="Semua"
                x-on:click="status = 'All'" active="status === 'All'" />
            @foreach ($statusMeta as $key => $meta)
                <x-list3d.kpi :tone="$mtlTone[$key]" :label="$meta['label']" :value="$counts[$key]" :icon="$meta['icon']" :hint="$mtlHint[$key]" :delay="$loop->iteration * 60"
                    :bar="$mtlShare($counts[$key])" data-mtl-stat="{{ $key }}" x-on:click="status = '{{ $key }}'" active="status === '{{ $key }}'" />
            @endforeach
            <x-list3d.hero data-mtl-rate title="Tingkat Penyelesaian" icon="fa-flag-checkered" :percent="$rate" span="col-span-2 lg:col-span-1">
                <p class="text-sm font-black text-white leading-none">{{ $rate }}% selesai</p>
                <div class="h-1.5 rounded-full bg-white/20 overflow-hidden flex">
                    @foreach (['Closed' => 'bg-emerald-300', 'In Progress' => 'bg-amber-300', 'Open' => 'bg-sky-300', 'Overdue' => 'bg-red-400'] as $key => $seg)
                        @if ($total && $counts[$key])
                            <div class="h-full {{ $seg }}" style="width: {{ $counts[$key] / $total * 100 }}%" title="{{ $key }}: {{ $counts[$key] }}"></div>
                        @endif
                    @endforeach
                </div>
                <p class="text-white/70">{{ $counts['Closed'] }} dari {{ $total }} rekomendasi Closed</p>
            </x-list3d.hero>
        </div>

        <div class="aa-card overflow-hidden" style="animation-delay: 300ms">
            {{-- Pencarian, filter Group Divisi & tab status --}}
            <div class="aa-table-head p-4 space-y-3.5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="font-bold text-gray-800 text-sm flex items-center gap-2.5"><span class="aa-icon aa-icon-sm aa-tone-brand"><i class="fa-solid fa-square-check"></i></span> Matriks Pemantauan Tindak Lanjut Rekomendasi</h3>
                    <span class="px-2.5 py-1 rounded-full bg-white/80 border border-gray-200 text-[11px] font-semibold text-gray-600 shadow-sm"><i class="fa-solid fa-list-ol mr-1 text-citilinkDarkGreen"></i>Menampilkan <strong class="text-gray-700" x-text="matches.length">{{ $total }}</strong> dari {{ $total }} rekomendasi</span>
                </div>
                <div class="flex flex-col lg:flex-row gap-3">
                    <div class="relative flex-1">
                        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                        <input type="search" x-model="search" placeholder="Cari No. DTS, judul temuan, rekomendasi, atau SPT..." aria-label="Cari rekomendasi"
                            class="w-full pl-8 border border-gray-200 rounded-lg text-xs py-2 focus:ring-1 focus:ring-citilinkGreen focus:border-citilinkGreen">
                    </div>
                    <select x-model="division" aria-label="Filter Group Divisi" class="lg:w-64 border border-gray-200 rounded-lg text-xs py-2 pl-3 pr-8 focus:ring-1 focus:ring-citilinkGreen focus:border-citilinkGreen">
                        <option value="">Semua Group Divisi</option>
                        @foreach ($divisions as $division)
                            <option value="{{ $division->id }}">{{ $division->name }}</option>
                        @endforeach
                    </select>
                    <button type="button" @click="search = ''; division = ''; status = 'All'" :disabled="!(search || division || status !== 'All')" title="Hapus pencarian & filter"
                        class="lg:w-32 min-h-[2.5rem] inline-flex items-center justify-center px-4 bg-white border rounded-xl text-xs font-bold transition"
                        :class="search || division || status !== 'All' ? 'border-gray-300 text-gray-700 hover:border-red-300 hover:text-red-600' : 'border-gray-200 text-gray-400 cursor-default'">
                        <i class="fa-solid fa-xmark mr-1"></i> Reset
                    </button>
                </div>
                <div class="aa-tabs-fill flex flex-wrap gap-1.5" role="tablist" aria-label="Filter status">
                    @foreach (['All' => 'Semua'] + array_combine(array_keys($statusMeta), array_keys($statusMeta)) as $key => $label)
                        <button type="button" @click="status = @js($key)" role="tab" :aria-selected="status === @js($key)"
                            class="px-3 py-1.5 rounded-lg text-[11px] font-bold border transition"
                            :class="status === @js($key) ? 'bg-citilinkDarkGreen text-white border-citilinkDarkGreen' : 'bg-white text-gray-600 border-gray-200 hover:border-citilinkGreen'">
                            {{ $label }}
                            <span class="ml-1 opacity-70">{{ $key === 'All' ? $total : $counts[$key] }}</span>
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="aa-table w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-100/70 border-b border-gray-200 text-[11px] font-bold text-gray-600 uppercase tracking-wider">
                            <th class="py-3 px-4">No. DTS</th>
                            <th class="py-3 px-4 min-w-[22rem]">Temuan &amp; Rekomendasi</th>
                            <th class="py-3 px-4">Group Divisi</th>
                            <th class="py-3 px-4">Target Selesai</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4 text-center">Aksi Verifikasi</th>
                        </tr>
                    </thead>
                    <tbody data-pager-rows class="divide-y divide-gray-100 text-xs text-gray-700">
                        @forelse ($findings as $finding)
                            @php
                                $status = $finding->follow_up_status;
                                $meta = $statusMeta[$status];
                                $target = $finding->target_selesai;
                                $days = $target ? (int) today()->diffInDays($target, false) : null;
                                $recs = $finding->recommendations;
                                $recClosed = $recs->where('status', 'Closed')->count();
                                $rekomendasi = trim(RichText::plain($finding->rekomendasi));
                            @endphp
                            <tr class="hover:bg-gray-50 transition border-l-4 {{ $meta['bar'] }}" data-status="{{ $status }}" data-division="{{ $finding->department_id }}" x-data="{ more: false }">
                                <td class="py-3 px-4 align-top whitespace-nowrap">
                                    @if (in_array($finding->id, $openable))
                                        <a href="{{ route('findings.show', $finding) }}" class="font-mono font-bold text-citilinkDarkGreen hover:underline">{{ $finding->nomor_dts ?? '-' }}</a>
                                    @else
                                        <span class="font-mono font-bold text-gray-700">{{ $finding->nomor_dts ?? '-' }}</span>
                                    @endif
                                    @if ($finding->spt)
                                        <p class="mt-1 text-[10px] text-gray-400 font-mono max-w-[11rem] truncate" title="{{ $finding->spt->nomor_surat }}">{{ $finding->spt->nomor_surat }}</p>
                                    @endif
                                </td>
                                <td class="py-3 px-4 align-top">
                                    <p class="font-bold text-gray-900 leading-snug">{{ $finding->title }}</p>
                                    <div class="mt-1.5 rounded-lg bg-gray-50 border border-gray-200 px-3 py-2 text-[11px] text-gray-600 leading-relaxed">
                                        <p class="whitespace-pre-line" :class="!more && 'line-clamp-2'"><i class="fa-solid fa-comment-dots text-citilinkGreen mr-1"></i>{{ $rekomendasi }}</p>
                                        @if (Str::length($rekomendasi) > 160 || substr_count($rekomendasi, "\n") > 1)
                                            <button type="button" @click="more = !more" class="mt-1 text-[10px] font-bold text-citilinkDarkGreen hover:underline" x-text="more ? 'Sembunyikan' : 'Selengkapnya'">Selengkapnya</button>
                                        @endif
                                    </div>
                                    @if ($recs->isNotEmpty())
                                        <p class="mt-1.5 text-[10px] text-gray-500"><i class="fa-solid fa-list-check mr-1"></i> {{ $recClosed }}/{{ $recs->count() }} rekomendasi MTL Closed</p>
                                    @endif
                                </td>
                                <td class="py-3 px-4 align-top">
                                    <p class="font-semibold text-gray-800">{{ $finding->department->name ?? '-' }}</p>
                                    @if ($finding->department?->code)
                                        <span class="mt-1 inline-block px-1.5 py-0.5 rounded bg-gray-100 text-gray-600 font-mono font-bold text-[10px]">{{ $finding->department->code }}</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4 align-top whitespace-nowrap">
                                    @if ($target)
                                        <p class="font-bold {{ $status === 'Overdue' ? 'text-red-600' : 'text-gray-800' }}"><i class="fa-regular fa-calendar mr-1 text-gray-400"></i>{{ $target->locale('id')->translatedFormat('d M Y') }}</p>
                                        @if ($status !== 'Closed')
                                            <p class="mt-0.5 text-[10px] font-semibold {{ $days < 0 ? 'text-red-500' : ($days <= 14 ? 'text-amber-600' : 'text-gray-400') }}">
                                                {{ \App\Support\Overdue::dueLabel($target) }}
                                            </p>
                                        @endif
                                    @else
                                        <span class="text-gray-400 italic">Belum ditetapkan</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4 align-top">
                                    <span class="aa-pill inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border text-[10px] font-bold whitespace-nowrap {{ $meta['badge'] }}" data-mtl-status>
                                        <span class="w-1.5 h-1.5 rounded-full {{ $meta['dot'] }}"></span> {{ $meta['label'] }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 align-top text-center">
                                    <div class="flex flex-col items-center gap-1.5">
                                        <form action="{{ route('tindak-lanjut.update', $finding->id) }}" method="POST">
                                            @csrf
                                            @method('PATCH')
                                            <select name="status" onchange="this.form.submit()" aria-label="Ubah status tindak lanjut {{ $finding->nomor_dts }}"
                                                class="w-36 border border-gray-200 rounded-lg text-[11px] font-semibold py-1.5 pl-2.5 pr-7 bg-white focus:ring-1 focus:ring-citilinkGreen focus:border-citilinkGreen">
                                                <option value="DTS_ISSUED" @selected($finding->status === 'DTS_ISSUED')>Proses</option>
                                                <option value="CLOSED" @selected($finding->status === 'CLOSED')>Closed (Selesai)</option>
                                                <option value="OVERDUE" @selected($finding->status === 'OVERDUE')>Overdue</option>
                                            </select>
                                        </form>
                                        @if (in_array($finding->id, $openable))
                                            <a href="{{ route('findings.show', $finding) }}" class="aa-act"><i class="fa-regular fa-eye"></i> Lihat DTS</a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr data-pager-skip>
                                <td colspan="6" class="text-center py-10 text-gray-400">
                                    <i class="fa-regular fa-folder-open text-3xl mb-2 block"></i>
                                    Belum ada rekomendasi yang perlu dipantau.
                                </td>
                            </tr>
                        @endforelse
                        @if ($total)
                            <tr data-pager-skip x-show="matches.length === 0" x-cloak>
                                <td colspan="6" class="text-center py-10 text-gray-400">
                                    <i class="fa-solid fa-filter-circle-xmark text-3xl mb-2 block"></i>
                                    Tidak ada rekomendasi yang sesuai filter.
                                </td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>

            <x-table-pager items="matches" label="rekomendasi" />
        </div>
    </div>

    <script>
        // Tabel MTL: pencarian teks + filter status & Group Divisi, lalu dipaginasi 10 baris (window.amsPager)
        window.mtlMonitor = function () {
            return {
                search: new URLSearchParams(window.location.search).get('q') || '',
                status: 'All',
                division: '',
                rows: [],
                pager: window.amsPager(),

                init() {
                    const body = this.$el.querySelector('[data-pager-rows]');
                    this.rows = body ? Array.from(body.children).filter((row) => !row.hasAttribute('data-pager-skip')) : [];
                    this.$watch('search', () => this.pager.page = 1);
                    this.$watch('status', () => this.pager.page = 1);
                    this.$watch('division', () => this.pager.page = 1);
                    window.Alpine.effect(() => this.render());
                },

                get matches() {
                    const query = this.search.trim().toLowerCase();

                    return this.rows.filter((row) => (this.status === 'All' || row.dataset.status === this.status)
                        && (!this.division || row.dataset.division === this.division)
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
