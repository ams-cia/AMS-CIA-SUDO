@use('App\Models\Finding')
<x-app-layout>
    @php
        // Hitungan tinjauan temuan (kartu & filter): menunggu Ketua Tim / Penyelia, atau sudah disetujui Penyelia
        $reviewItems = collect($rows)->flatMap(fn ($row) => $row['items']);
        $reviewPending = $reviewItems->whereIn('review.key', ['ketua', 'penyelia'])->count();
        $reviewDone = $reviewItems->where('review.key', 'done')->count();
        $levelClasses = [
            'Extreme' => 'bg-red-100 text-red-700',
            'High' => 'bg-orange-50 text-orange-700',
            'Medium' => 'bg-amber-100 text-amber-800',
            'Low' => 'bg-green-50 text-green-700',
        ];
        $levelDots = ['Extreme' => 'bg-red-600', 'High' => 'bg-orange-500', 'Medium' => 'bg-amber-500', 'Low' => 'bg-green-600'];
        $stageClasses = [
            'Draft DTS' => 'text-gray-500',
            'DTS' => 'text-sky-700',
            'Persetujuan DTS' => 'text-amber-700',
            'Persetujuan' => 'text-emerald-700',
            'Ditolak' => 'text-red-700',
        ];
        // Status approval KKP atas temuan
        $kkpClasses = [
            'draft' => 'bg-gray-100 text-gray-600',
            'submitted' => 'bg-amber-100 text-amber-800',
            'returned' => 'bg-red-50 text-red-700',
            'approved' => 'bg-emerald-50 text-emerald-700',
        ];
        $kkpIcons = ['draft' => 'fa-pen', 'submitted' => 'fa-hourglass-half', 'returned' => 'fa-rotate-left', 'approved' => 'fa-circle-check'];
        // Status tinjauan temuan oleh Ketua Tim / Penyelia (kanan)
        $reviewClasses = [
            'blocked' => 'bg-gray-100 text-gray-500',
            'ketua' => 'bg-amber-50 text-amber-700',
            'penyelia' => 'bg-sky-50 text-sky-700',
            'done' => 'bg-emerald-50 text-emerald-700',
            'rejected' => 'bg-red-50 text-red-700',
        ];
        $reviewIcons = ['blocked' => 'fa-lock', 'ketua' => 'fa-hourglass-half', 'penyelia' => 'fa-user-check', 'done' => 'fa-circle-check', 'rejected' => 'fa-circle-xmark'];
    @endphp

    <x-feature-banner
        badge="TEMUAN AUDIT · DTS (DA-006DTS)"
        icon="fa-solid fa-magnifying-glass-chart"
        title="Daftar Temuan Sementara"
        description="Satu DTS per KKP. Setiap Judul KKP yang memuat temuan otomatis menjadi temuan DTS (Draft DTS) dan baru dapat dilanjutkan setelah KKP-nya disetujui Ketua Tim."
    />

    @include('findings.partials.tabs', ['active' => 'list'])

    @if (session('status'))
        <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2 text-sm">
            <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
        </div>
    @endif

    @php
        $rowsCollection = collect($rows);
        $mineRows = $rowsCollection->where('mine', true);
        $mineWaiting = $mineRows->sum('waiting');
        $years = $rowsCollection->pluck('year')->filter()->unique()->sortDesc()->values();
        $riskCounts = $reviewItems->countBy('risk');
        $doneRate = $total ? (int) round($reviewDone / $total * 100) : 0;
    @endphp

    <div x-data="findingTable(@js(['rows' => $rows]))" class="ams-aa3d ams-list3d space-y-6">
        {{-- Ringkasan 3D per temuan: klik kartu untuk menyaring (komponen x-list3d.*) --}}
        @php $share = fn ($value) => $total ? (int) round($value / $total * 100) : 0; @endphp
        <div class="grid grid-cols-2 lg:grid-cols-4 2xl:grid-cols-5 gap-4" data-dts-stats>
            @foreach ([
                ['Total Temuan', $total, 'aa-tone-brand', "risk = 'All'; review = 'All'; kkp = 'All'", 'fa-magnifying-glass-chart', 'dari '.$rowsCollection->count().' DTS', "risk === 'All' && review === 'All' && kkp === 'All'"],
                ['KKP Belum Disetujui', $pendingKkp, 'aa-tone-amber', "kkp = 'pending'", 'fa-hourglass-half', 'menunggu approval Ketua Tim', "kkp === 'pending'"],
                ['Extreme / High Risk', $high, 'aa-tone-red', "risk = 'Tinggi'", 'fa-triangle-exclamation', 'risiko tinggi', "risk === 'Tinggi'"],
                ['Menunggu Tinjauan', $reviewPending, 'aa-tone-sky', "review = 'pending'", 'fa-user-clock', 'Ketua Tim / Penyelia', "review === 'pending'"],
            ] as $index => [$label, $value, $tone, $click, $icon, $hint, $active])
                <x-list3d.kpi :tone="$tone" :label="$label" :value="$value" :icon="$icon" :hint="$hint" :delay="$index * 60"
                    :bar="$index === 0 ? ($total ? 100 : 0) : $share($value)" :bar-label="$index === 0 ? $years->count().' thn' : null"
                    x-on:click="{{ $click }}" :active="$active" />
            @endforeach
            {{-- Ringkasan saja (bukan filter): seluruh DTS tetap tampil, milik user di urutan teratas --}}
            <x-list3d.hero data-dts-mine-card title="DTS Saya" :value="$mineRows->count()" :percent="$doneRate"
                spread-title="Sebaran Tinjauan Temuan"
                :spread="[['Disetujui Penyelia', $reviewDone, 'bg-lime-300'], ['Menunggu Tinjauan', $reviewPending, 'bg-amber-300'], ['Lainnya', max(0, $total - $reviewDone - $reviewPending), 'bg-slate-300']]">
                @if ($mineWaiting)
                    <p><span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-amber-400 text-amber-950 font-bold"><i class="fa-solid fa-bell"></i> {{ $mineWaiting }} temuan perlu tinjauan</span></p>
                @endif
                <p class="text-white/70">Disetujui Penyelia {{ $reviewDone }}/{{ $total }}</p>
            </x-list3d.hero>
        </div>

        <div class="aa-card overflow-hidden" style="animation-delay: 300ms">
            {{-- Panel filter --}}
            <div class="aa-table-head p-4 space-y-3.5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="font-bold text-gray-800 text-sm flex items-center gap-2.5"><span class="aa-icon aa-icon-sm aa-tone-brand"><i class="fa-solid fa-list-check"></i></span> Daftar Temuan Sementara</h3>
                    <div class="flex items-center gap-3">
                        <button type="button" @click="toggleAll()" class="text-[11px] font-bold text-citilinkDarkGreen hover:underline">
                            <i class="fa-solid" :class="allOpen ? 'fa-compress' : 'fa-expand'"></i> <span x-text="allOpen ? 'Tutup semua temuan' : 'Buka semua temuan'"></span>
                        </button>
                        <span class="px-2.5 py-1 rounded-full bg-white/80 border border-gray-200 text-[11px] font-semibold text-gray-600 shadow-sm"><i class="fa-solid fa-list-ol mr-1 text-citilinkDarkGreen"></i>Menampilkan <strong class="text-gray-700" x-text="filtered.length">{{ $rowsCollection->count() }}</strong> dari {{ $rowsCollection->count() }} DTS</span>
                    </div>
                </div>
                <div class="flex flex-col lg:flex-row gap-3">
                    <div class="relative flex-1">
                        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                        <input type="search" x-model="search" placeholder="Cari DTS / temuan..." aria-label="Cari DTS"
                            class="w-full pl-8 border border-gray-200 rounded-lg text-xs py-2 focus:ring-1 focus:ring-citilinkGreen focus:border-citilinkGreen">
                    </div>
                    <select x-model="year" aria-label="Filter Tahun"
                        class="lg:w-36 border border-gray-200 rounded-lg text-xs py-2 pl-3 pr-8 focus:ring-1 focus:ring-citilinkGreen focus:border-citilinkGreen">
                        <option value="">Semua Tahun</option>
                        @foreach ($years as $option)
                            <option value="{{ $option }}">Tahun {{ $option }}</option>
                        @endforeach
                    </select>
                    <button type="button" @click="search = ''; risk = 'All'; review = 'All'; kkp = 'All'; year = ''" :disabled="!(search || risk !== 'All' || review !== 'All' || kkp !== 'All' || year)" title="Hapus pencarian & filter"
                        class="lg:w-32 min-h-[2.5rem] inline-flex items-center justify-center gap-1.5 px-4 bg-white border rounded-xl text-xs font-bold transition"
                        :class="search || risk !== 'All' || review !== 'All' || kkp !== 'All' || year ? 'border-gray-300 text-gray-700 hover:border-red-300 hover:text-red-600' : 'border-gray-200 text-gray-400 cursor-default'">
                        <i class="fa-solid fa-xmark"></i> Reset
                    </button>
                </div>
                <div class="grid grid-cols-1 2xl:grid-cols-2 gap-3">{{-- Risk selebar baris; KKP & Tinjauan berdampingan di layar lebar --}}
                    <div class="aa-tabs-fill flex flex-wrap items-center gap-1.5" role="tablist" aria-label="Filter approval KKP">
                        <span class="aa-tabs-label text-[10px] font-bold uppercase tracking-wider text-gray-400">KKP</span>
                        @foreach (['All' => 'Semua', 'pending' => 'Belum Disetujui', 'approved' => 'Disetujui'] as $value => $label)
                            <button type="button" @click="kkp = '{{ $value }}'" data-kkp-filter="{{ $value }}" role="tab" :aria-selected="kkp === '{{ $value }}'"
                                class="px-3 py-1.5 rounded-lg text-[11px] font-bold border transition"
                                :class="kkp === '{{ $value }}' ? 'bg-amber-500 text-white border-amber-500' : 'bg-white text-gray-600 border-gray-200 hover:border-citilinkGreen'">{{ $label }}</button>
                        @endforeach
                    </div>
                    <div class="order-first 2xl:col-span-2 aa-tabs-fill flex flex-wrap items-center gap-1.5" role="tablist" aria-label="Filter risiko">
                        <span class="aa-tabs-label text-[10px] font-bold uppercase tracking-wider text-gray-400">Risk</span>
                        @foreach (['All', ...Finding::SEVERITIES] as $tab)
                            <button type="button" @click="risk = '{{ $tab }}'" role="tab" :aria-selected="risk === '{{ $tab }}'"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-[11px] font-bold border transition"
                                :class="risk === '{{ $tab }}' ? 'bg-citilinkDarkGreen text-white border-citilinkDarkGreen' : 'bg-white text-gray-600 border-gray-200 hover:border-citilinkGreen'">
                                @if ($tab !== 'All')<span class="w-1.5 h-1.5 rounded-full {{ $levelDots[$tab] ?? 'bg-gray-400' }}"></span>@endif
                                {{ $tab === 'All' ? 'Semua' : $tab }} <span class="opacity-70">{{ $tab === 'All' ? $total : ($riskCounts[$tab] ?? 0) }}</span>
                            </button>
                        @endforeach
                    </div>
                    <div class="aa-tabs-fill flex flex-wrap items-center gap-1.5" role="tablist" aria-label="Filter tinjauan">
                        <span class="aa-tabs-label text-[10px] font-bold uppercase tracking-wider text-gray-400">Tinjauan</span>
                        @foreach (['All' => ['Semua Tinjauan', $total], 'pending' => ['Menunggu Tinjauan', $reviewPending], 'done' => ['Disetujui Penyelia', $reviewDone]] as $value => [$label, $count])
                            <button type="button" @click="review = '{{ $value }}'" data-review-filter="{{ $value }}" role="tab" :aria-selected="review === '{{ $value }}'"
                                class="px-3 py-1.5 rounded-lg text-[11px] font-bold border transition"
                                :class="review === '{{ $value }}' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-gray-600 border-gray-200 hover:border-citilinkGreen'">{{ $label }} <span class="ml-0.5 opacity-70">{{ $count }}</span></button>
                        @endforeach
                    </div>
                </div>
                @if ($mineRows->isNotEmpty())
                    <p class="text-[11px] text-gray-500"><i class="fa-solid fa-thumbtack mr-1 text-emerald-600"></i> Hanya DTS dari SPT yang mencantumkan nama Anda yang ditampilkan ({{ $mineRows->count() }}), diurutkan dari tahun terbaru.</p>
                @endif
            </div>

            <div class="overflow-x-auto">
                <table class="aa-table w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-100/70 border-b border-gray-200 text-[11px] font-bold text-gray-600 uppercase tracking-wider">
                            <th class="py-3 px-4 whitespace-nowrap">ID DTS</th>
                            <th class="py-3 px-4 min-w-[16rem]">Judul Daftar Temuan Sementara</th>
                            <th class="py-3 px-4">Risk</th>
                            <th class="py-3 px-4 whitespace-nowrap">Approval KKP</th>
                            <th class="py-3 px-4 whitespace-nowrap">Tinjauan Temuan</th>
                            <th class="py-3 px-4 text-center">Action</th>
                        </tr>
                    </thead>
                    <template x-for="row in pager.slice(filtered)" :key="row.id">
                        <tbody class="border-b border-gray-200" data-dts-group>
                            <tr class="border-l-4 transition"
                                :class="[row.reviewed === row.total ? 'border-l-emerald-500' : (row.approved < row.total ? 'border-l-amber-400' : 'border-l-sky-400'), row.mine ? 'bg-emerald-50/40 hover:bg-emerald-50' : 'bg-white hover:bg-gray-50']">
                                <td class="py-3 px-4 whitespace-nowrap align-top">
                                    {{-- Klik ID DTS: buka / tutup daftar temuan --}}
                                    <button type="button" @click="toggle(row)" :aria-expanded="isOpen(row)" data-dts-toggle
                                        class="inline-flex items-center gap-2 font-mono text-xs font-bold text-citilinkDarkGreen hover:underline">
                                        <i class="fa-solid fa-chevron-right text-[10px] text-gray-400 transition-transform" :style="isOpen(row) ? 'transform: rotate(90deg)' : ''"></i>
                                        <span x-text="row.code"></span>
                                    </button>
                                    <div class="mt-1 pl-5 flex items-center gap-1.5">
                                        <span class="px-1.5 py-0.5 rounded bg-gray-100 text-gray-600 font-bold text-[10px]" x-show="row.year" x-text="'FY ' + row.year"></span>
                                        <span class="text-[10px] text-gray-500" x-text="visibleItems(row).length + ' temuan'"></span>
                                    </div>
                                </td>
                                <td class="py-3 px-4 align-top">
                                    <p class="font-bold text-gray-900 leading-snug text-[13px]" x-text="row.title"></p>
                                    <p class="mt-0.5 text-[10px] text-gray-500">
                                        <i class="fa-solid fa-building mr-1 text-gray-400"></i><span x-text="row.department"></span>
                                        <span class="font-mono text-gray-400 ml-1.5" x-text="row.engagement || ''"></span>
                                    </p>
                                    <p class="mt-0.5 text-[10px] text-gray-400 font-mono" x-show="row.spt"><i class="fa-solid fa-file-signature mr-1"></i><span x-text="'SPT ' + row.spt"></span></p>
                                    <div class="mt-1.5 flex flex-wrap items-center gap-1" x-show="row.roles.length || row.waiting">
                                        <template x-for="role in row.roles" :key="role">
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-emerald-100 text-emerald-800 font-bold text-[10px]"><i class="fa-solid fa-user-check text-[9px]"></i> <span x-text="'Anda: ' + role"></span></span>
                                        </template>
                                        <template x-if="row.waiting">
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-amber-100 text-amber-800 font-bold text-[10px]"><i class="fa-solid fa-bell text-[9px]"></i> <span x-text="row.waiting + ' temuan menunggu tinjauan Anda'"></span></span>
                                        </template>
                                    </div>
                                </td>
                                {{-- Sebaran risiko temuan dalam DTS --}}
                                <td class="py-3 px-4 align-top">
                                    <div class="flex flex-wrap gap-1 max-w-[9rem]">
                                        <template x-for="level in levels" :key="level">
                                            <span x-show="row.risks[level]" class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold" :class="levelClasses[level]">
                                                <span class="w-1.5 h-1.5 rounded-full" :class="levelDots[level]"></span><span x-text="row.risks[level] + ' ' + level"></span>
                                            </span>
                                        </template>
                                    </div>
                                </td>
                                <td class="py-3 px-4 align-top min-w-[10rem]">
                                    <p class="text-xs font-bold" :class="row.approved === row.total ? 'text-emerald-700' : 'text-amber-700'">
                                        <span x-text="row.approved"></span>/<span x-text="row.total"></span> KKP disetujui
                                    </p>
                                    <div class="mt-1 h-1.5 w-full rounded-full bg-gray-100 overflow-hidden" style="max-width: 9rem">
                                        <div class="h-full rounded-full" :class="row.approved === row.total ? 'bg-emerald-500' : 'bg-amber-500'" :style="`width: ${row.total ? Math.round(row.approved / row.total * 100) : 0}%`"></div>
                                    </div>
                                    <p class="text-[10px] text-gray-400 mt-1">oleh Ketua Tim</p>
                                </td>
                                <td class="py-3 px-4 align-top min-w-[10rem]">
                                    <p class="text-xs font-bold" :class="row.reviewed === row.total ? 'text-emerald-700' : 'text-sky-700'">
                                        <span x-text="row.reviewed"></span>/<span x-text="row.total"></span> temuan disetujui
                                    </p>
                                    <div class="mt-1 h-1.5 w-full rounded-full bg-gray-100 overflow-hidden" style="max-width: 9rem">
                                        <div class="h-full rounded-full" :class="row.reviewed === row.total ? 'bg-emerald-500' : 'bg-sky-500'" :style="`width: ${row.total ? Math.round(row.reviewed / row.total * 100) : 0}%`"></div>
                                    </div>
                                    <p class="text-[10px] text-gray-400 mt-1">oleh Ketua Tim / Penyelia</p>
                                </td>
                                <td class="py-3 px-4 text-center whitespace-nowrap align-top">
                                    <a :href="row.url" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen hover:bg-emerald-50 text-gray-700 text-[11px] font-semibold rounded-lg transition">
                                        <i class="fa-solid fa-file-lines text-citilinkDarkGreen"></i> Lihat DTS
                                    </a>
                                    <button type="button" @click="toggle(row)" class="mt-1.5 block mx-auto text-[10px] font-semibold text-gray-500 hover:text-citilinkDarkGreen">
                                        <span x-text="isOpen(row) ? 'Sembunyikan temuan' : 'Lihat ' + visibleItems(row).length + ' temuan'"></span>
                                    </button>
                                </td>
                            </tr>
                            <tr class="bg-gray-50/70" x-show="isOpen(row)" x-cloak>
                                <td></td>
                                <td colspan="5" class="pb-3 pr-4">
                                    <ul class="divide-y divide-gray-100 border border-gray-200 rounded-lg bg-white shadow-sm">
                                        {{-- Kiri: approval KKP · kanan: tinjauan temuan oleh Ketua Tim / Penyelia --}}
                                        <li class="flex items-center justify-between gap-3 px-3 py-1.5 bg-gray-50 text-[10px] font-bold uppercase tracking-wider text-gray-500 rounded-t-lg">
                                            <span>Approval KKP</span>
                                            <span>Tinjauan Temuan (Ketua Tim / Penyelia)</span>
                                        </li>
                                        <template x-for="item in visibleItems(row)" :key="item.id">
                                            <li class="flex flex-wrap items-center gap-x-3 gap-y-2 px-3 py-2 hover:bg-gray-50/80" data-dts-item>
                                                {{-- Status approval KKP di kiri Kode Temuan; lebar tetap agar kode & judul sejajar --}}
                                                <span class="shrink-0" style="min-width: 13rem">
                                                    <span class="inline-flex items-center gap-1 whitespace-nowrap px-2 py-0.5 rounded-md text-[11px] font-bold" :class="kkpClasses[item.kkp.key]">
                                                        <i class="fa-solid" :class="kkpIcons[item.kkp.key]"></i><span x-text="item.kkp.label"></span>
                                                    </span>
                                                </span>
                                                <span class="font-mono text-[11px] font-bold text-citilinkDarkGreen whitespace-nowrap" x-text="item.code"></span>
                                                <span class="flex-1 min-w-[12rem] text-[13px] text-gray-800" x-text="item.title"></span>
                                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[11px] font-bold" :class="levelClasses[item.risk]">
                                                    <span class="w-1.5 h-1.5 rounded-full" :class="levelDots[item.risk]"></span><span x-text="item.risk"></span>
                                                </span>
                                                <span class="text-[11px] font-semibold whitespace-nowrap" :class="stageClasses[item.stage]" x-text="item.stage"></span>
                                                {{-- Status tinjauan temuan di kanan; lebar tetap agar sejajar antar baris --}}
                                                <span class="shrink-0 text-right" style="min-width: 16rem" data-dts-review>
                                                    <span class="inline-flex items-center gap-1 whitespace-nowrap px-2 py-0.5 rounded-md text-[11px] font-bold" :class="reviewClasses[item.review.key]">
                                                        <i class="fa-solid" :class="reviewIcons[item.review.key]"></i><span x-text="item.review.label"></span>
                                                    </span>
                                                </span>
                                                <span class="whitespace-nowrap">
                                                    <a :href="item.url" class="inline-flex px-2.5 py-1 bg-white border border-gray-200 hover:border-citilinkGreen hover:text-citilinkDarkGreen text-gray-700 text-[11px] font-semibold rounded-lg transition">View</a>
                                                    @include('partials.admin-row-actions', ['alpineRow' => 'item', 'label' => "'temuan ' + item.code + ' beserta rekomendasinya'"])
                                                </span>
                                            </li>
                                        </template>
                                    </ul>
                                </td>
                            </tr>
                        </tbody>
                    </template>
                    <tbody x-show="filtered.length === 0">
                        <tr>
                            <td colspan="6" class="py-14 text-center text-gray-400 text-sm">
                                <i class="fa-solid fa-magnifying-glass-chart text-2xl mb-2 block"></i>
                                <span x-text="rows.length ? 'Tidak ada DTS yang cocok dengan filter.' : 'Belum ada DTS. Yang tampil di sini hanya dokumen dari SPT yang mencantumkan nama Anda. DTS terbentuk otomatis saat Judul KKP diisi dengan Kondisi, Kriteria, dan Rekomendasi.'"></span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <x-table-pager label="DTS" />
        </div>
    </div>

    <script>
        // Daftar DTS: urutan baris dari server (DTS Saya lebih dulu, lalu tahun terbaru)
        window.findingTable = function (config) {
            return {
                rows: config.rows,
                search: '',
                risk: 'All',
                review: 'All',
                kkp: 'All',
                year: '',
                pager: amsPager(),
                levels: @js(array_values(Finding::SEVERITIES)),
                levelClasses: @js($levelClasses),
                levelDots: @js($levelDots),
                stageClasses: @js($stageClasses),
                kkpClasses: @js($kkpClasses),
                kkpIcons: @js($kkpIcons),
                reviewClasses: @js($reviewClasses),
                reviewIcons: @js($reviewIcons),

                init() {
                    // Ganti filter → kembali ke halaman 1
                    ['search', 'risk', 'review', 'kkp', 'year'].forEach((key) => this.$watch(key, () => { this.pager.page = 1; }));
                },

                matches(row, item) {
                    const q = this.search.trim().toLowerCase();

                    return (this.risk === 'All' || item.risk === this.risk || (this.risk === 'Tinggi' && ['Extreme', 'High'].includes(item.risk))) &&
                        (this.review === 'All' || (this.review === 'done' ? item.review.key === 'done' : ['ketua', 'penyelia'].includes(item.review.key))) &&
                        (this.kkp === 'All' || (this.kkp === 'approved') === (item.kkp.key === 'approved')) &&
                        (!q || [row.code, row.title, row.engagement, row.department, row.spt, item.code, item.title, item.classification, item.directorate, item.pic, item.stage, item.kkp.label, item.review.label]
                            .some(value => (value || '').toLowerCase().includes(q)));
                },

                visibleItems(row) {
                    return row.items.filter(item => this.matches(row, item));
                },

                // Daftar temuan per DTS tertutup secara default (tampilan ramping); klik ID DTS untuk membuka / menutup
                opened: [],

                isOpen(row) {
                    return this.opened.includes(row.id);
                },

                toggle(row) {
                    this.opened = this.isOpen(row) ? this.opened.filter(id => id !== row.id) : [...this.opened, row.id];
                },

                get allOpen() {
                    return this.filtered.length > 0 && this.filtered.every((row) => this.isOpen(row));
                },

                toggleAll() {
                    this.opened = this.allOpen ? [] : this.filtered.map((row) => row.id);
                },

                get filtered() {
                    return this.rows.filter(row => (!this.year || row.year === this.year) && this.visibleItems(row).length > 0);
                },
            };
        };
    </script>
</x-app-layout>
