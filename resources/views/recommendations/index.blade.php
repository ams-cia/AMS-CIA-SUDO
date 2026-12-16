{{--
    Recommendations: kartu ringkasan per status (klik = saring) + Implementation Rate, panel filter (cari, Group Divisi,
    status, priority), lalu tabel per audit (ID Recommendations REC-YYYY-NNN · Judul Audit) yang dibuka / ditutup untuk melihat rekomendasinya —
    pola sama dengan menu DTS (Alpine, 10 audit/halaman).
--}}
@use('App\Models\Recommendation')
<x-app-layout>
    @php
        $statusMeta = [
            'Open' => ['badge' => 'bg-sky-50 text-sky-700 border-sky-200', 'dot' => 'bg-sky-500', 'bar' => 'border-l-sky-400', 'icon' => 'fa-circle-dot', 'text' => 'text-sky-600', 'top' => 'border-t-sky-500', 'seg' => 'bg-sky-400'],
            'In Progress' => ['badge' => 'bg-amber-50 text-amber-700 border-amber-200', 'dot' => 'bg-amber-500', 'bar' => 'border-l-amber-400', 'icon' => 'fa-hourglass-half', 'text' => 'text-amber-600', 'top' => 'border-t-amber-500', 'seg' => 'bg-amber-400'],
            'Overdue' => ['badge' => 'bg-red-50 text-red-700 border-red-200', 'dot' => 'bg-red-500', 'bar' => 'border-l-red-400', 'icon' => 'fa-triangle-exclamation', 'text' => 'text-red-600', 'top' => 'border-t-red-500', 'seg' => 'bg-red-400'],
            'Closed' => ['badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'dot' => 'bg-emerald-500', 'bar' => 'border-l-emerald-400', 'icon' => 'fa-circle-check', 'text' => 'text-emerald-600', 'top' => 'border-t-emerald-500', 'seg' => 'bg-citilinkGreen'],
        ];
        $levelClasses = [
            'Extreme' => 'bg-red-100 text-red-700 border-red-200',
            'High' => 'bg-orange-50 text-orange-700 border-orange-200',
            'Medium' => 'bg-amber-50 text-amber-700 border-amber-200',
            'Low' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        ];
        $levelDots = ['Extreme' => 'bg-red-600', 'High' => 'bg-orange-500', 'Medium' => 'bg-amber-500', 'Low' => 'bg-emerald-500'];
        $emptyText = 'Belum ada rekomendasi. Rekomendasi dibuat otomatis setelah Laporan Audit disetujui dan berkas bertanda tangannya diunggah'.(auth()->user()->can('manage-data') ? ', atau klik New Recommendation.' : '.');
    @endphp

    <x-feature-banner
        badge="MONITORING TINDAK LANJUT"
        icon="fa-regular fa-lightbulb"
        title="Recommendations"
        description="Kelola seluruh rekomendasi audit atas temuan (DTS) dan pantau tindak lanjutnya hingga Closed."
    >
        <x-slot name="actions">
            <a href="{{ route('tindak-lanjut.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-rotate-right"></i> Follow Up (MTL)
            </a>
            @if ($canCreate)
                <a href="{{ route('recommendations.create') }}" class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                    <i class="fa-solid fa-plus"></i> New Recommendation
                </a>
            @endif
        </x-slot>
    </x-feature-banner>

    @if (session('status'))
        <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2 text-sm">
            <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
        </div>
    @endif

    <div x-data="recommendationTable(@js(['rows' => $rows, 'groups' => $groups]))" class="ams-aa3d ams-list3d space-y-6">
        {{-- Ringkasan 3D: klik kartu untuk menyaring tabel (komponen x-list3d.*) --}}
        @php
            $recTone = ['Open' => 'aa-tone-sky', 'In Progress' => 'aa-tone-amber', 'Overdue' => 'aa-tone-red', 'Closed' => 'aa-tone-green'];
            $recHint = ['Open' => 'belum ditindaklanjuti', 'In Progress' => 'sedang ditindaklanjuti', 'Overdue' => 'melewati target', 'Closed' => 'selesai ditindaklanjuti'];
            $share = fn ($value) => $total ? (int) round($value / $total * 100) : 0;
        @endphp
        <div class="grid grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6 gap-4" data-rec-stats>
            <x-list3d.kpi tone="aa-tone-brand" label="Total" :value="$total" icon="fa-lightbulb" hint="seluruh rekomendasi" :bar="$total ? 100 : 0" bar-label="Semua"
                x-on:click="status = 'All'" active="status === 'All'" />
            @foreach (Recommendation::DISPLAY_STATUSES as $index => $key)
                <x-list3d.kpi :tone="$recTone[$key]" :label="$key" :value="$counts[$key]" :icon="$statusMeta[$key]['icon']" :hint="$recHint[$key]" :delay="($index + 1) * 60"
                    :bar="$share($counts[$key])" x-on:click="status = '{{ $key }}'" active="status === '{{ $key }}'" />
            @endforeach
            <x-list3d.hero data-rec-rate title="Implementation Rate" icon="fa-chart-line" :percent="$closedRate" span="col-span-2 lg:col-span-1">
                <p class="text-sm font-black text-white leading-none">{{ $closedRate }}% closed</p>
                {{-- Komposisi status (Closed → In Progress → Open → Overdue) --}}
                <div class="h-1.5 rounded-full bg-white/20 overflow-hidden flex">
                    @foreach (['Closed', 'In Progress', 'Open', 'Overdue'] as $key)
                        @if ($total && $counts[$key])
                            <div class="h-full {{ $statusMeta[$key]['seg'] }}" style="width: {{ $counts[$key] / $total * 100 }}%" title="{{ $key }}: {{ $counts[$key] }}"></div>
                        @endif
                    @endforeach
                </div>
                <p class="text-white/70">{{ $counts['Closed'] }} dari {{ $total }} rekomendasi Closed</p>
            </x-list3d.hero>
        </div>

        <div class="aa-card overflow-hidden" style="animation-delay: 300ms">
            {{-- Panel filter --}}
            <div class="aa-table-head p-4 space-y-3.5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="font-bold text-gray-800 text-sm flex items-center gap-2.5"><span class="aa-icon aa-icon-sm aa-tone-brand"><i class="fa-regular fa-lightbulb"></i></span> Daftar Rekomendasi Audit</h3>
                    <div class="flex items-center gap-3">
                        <button type="button" @click="toggleAll()" class="text-[11px] font-bold text-citilinkDarkGreen hover:underline">
                            <i class="fa-solid" :class="allOpen ? 'fa-compress' : 'fa-expand'"></i> <span x-text="allOpen ? 'Tutup semua rekomendasi' : 'Buka semua rekomendasi'"></span>
                        </button>
                        <span class="px-2.5 py-1 rounded-full bg-white/80 border border-gray-200 text-[11px] font-semibold text-gray-600 shadow-sm"><i class="fa-solid fa-list-ol mr-1 text-citilinkDarkGreen"></i>Menampilkan <strong class="text-gray-700" x-text="matchedRows.length">{{ $total }}</strong> dari {{ $total }} rekomendasi</span>
                    </div>
                </div>
                <div class="flex flex-col lg:flex-row gap-3">
                    <div class="relative flex-1">
                        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                        <input type="search" x-model="search" placeholder="Cari rekomendasi, finding, Group Divisi..." aria-label="Cari rekomendasi"
                            class="w-full pl-8 border border-gray-200 rounded-lg text-xs py-2 focus:ring-1 focus:ring-citilinkGreen focus:border-citilinkGreen">
                    </div>
                    <select x-model="division" aria-label="Filter Group Divisi" class="lg:w-64 border border-gray-200 rounded-lg text-xs py-2 pl-3 pr-8 focus:ring-1 focus:ring-citilinkGreen focus:border-citilinkGreen">
                        <option value="">Semua Group Divisi</option>
                        @foreach ($divisions as $division)
                            <option value="{{ $division->id }}">{{ $division->name }}</option>
                        @endforeach
                    </select>
                    <button type="button" @click="search = ''; division = ''; status = 'All'; priority = 'All'" :disabled="!(search || division || status !== 'All' || priority !== 'All')" title="Hapus pencarian & filter"
                        class="lg:w-32 min-h-[2.5rem] inline-flex items-center justify-center px-4 bg-white border rounded-xl text-xs font-bold transition"
                        :class="search || division || status !== 'All' || priority !== 'All' ? 'border-gray-300 text-gray-700 hover:border-red-300 hover:text-red-600' : 'border-gray-200 text-gray-400 cursor-default'">
                        <i class="fa-solid fa-xmark mr-1"></i> Reset
                    </button>
                </div>
                <div class="grid grid-cols-1 2xl:grid-cols-2 gap-3">
                    <div class="aa-tabs-fill flex flex-wrap items-center gap-1.5" role="tablist" aria-label="Filter status">
                        <span class="aa-tabs-label text-[10px] font-bold uppercase tracking-wider text-gray-400">Status</span>
                        @foreach (['All', ...Recommendation::DISPLAY_STATUSES] as $tab)
                            <button type="button" @click="status = @js($tab)" role="tab" :aria-selected="status === @js($tab)"
                                class="px-3 py-1.5 rounded-lg text-[11px] font-bold border transition"
                                :class="status === @js($tab) ? 'bg-citilinkDarkGreen text-white border-citilinkDarkGreen' : 'bg-white text-gray-600 border-gray-200 hover:border-citilinkGreen'">
                                {{ $tab === 'All' ? 'Semua' : $tab }} <span class="ml-1 opacity-70">{{ $tab === 'All' ? $total : $counts[$tab] }}</span>
                            </button>
                        @endforeach
                    </div>
                    <div class="aa-tabs-fill flex flex-wrap items-center gap-1.5" role="tablist" aria-label="Filter priority">
                        <span class="aa-tabs-label text-[10px] font-bold uppercase tracking-wider text-gray-400">Priority</span>
                        @foreach (['All', ...Recommendation::LEVELS] as $tab)
                            <button type="button" @click="priority = @js($tab)" role="tab" :aria-selected="priority === @js($tab)"
                                class="px-3 py-1.5 rounded-lg text-[11px] font-bold border transition"
                                :class="priority === @js($tab) ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-gray-600 border-gray-200 hover:border-citilinkGreen'">
                                {{ $tab === 'All' ? 'Semua' : $tab }} <span class="ml-1 opacity-70">{{ $tab === 'All' ? $total : (int) ($priorityCounts[$tab] ?? 0) }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>

            {{-- Tabel utama: satu baris per audit (REC-YYYY-NNN); klik ID / "Lihat Rekomendasi" untuk membuka / menutup --}}
            <div class="overflow-x-auto">
                <table class="aa-table w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-100/70 border-b border-gray-200 text-[11px] font-bold text-gray-600 uppercase tracking-wider">
                            <th class="py-3 px-4 whitespace-nowrap">ID Recommendations</th>
                            <th class="py-3 px-4 min-w-[18rem]">Judul Audit</th>
                            <th class="py-3 px-4">Status Rekomendasi</th>
                            <th class="py-3 px-4 whitespace-nowrap">Implementasi</th>
                            <th class="py-3 px-4 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <template x-for="group in pager.slice(filtered)" :key="group.id">
                        <tbody class="border-b border-gray-200" data-rec-group>
                            <tr class="border-l-4 transition"
                                :class="[closedOf(group) === itemsOf(group).length ? 'border-l-emerald-500' : (countOf(group, 'Overdue') ? 'border-l-red-400' : 'border-l-sky-400'), group.mine ? 'bg-emerald-50/40 hover:bg-emerald-50' : 'bg-white hover:bg-gray-50']">
                                <td class="py-3 px-4 whitespace-nowrap align-top">
                                    <button type="button" @click="toggle(group)" :aria-expanded="isOpen(group)" data-rec-toggle
                                        class="inline-flex items-center gap-2 font-mono text-xs font-bold text-citilinkDarkGreen hover:underline">
                                        <i class="fa-solid fa-chevron-right text-[10px] text-gray-400 transition-transform" :style="isOpen(group) ? 'transform: rotate(90deg)' : ''"></i>
                                        <span x-text="group.code"></span>
                                    </button>
                                    <div class="mt-1 pl-5 flex items-center gap-1.5">
                                        <span class="px-1.5 py-0.5 rounded bg-gray-100 text-gray-600 font-bold text-[10px]" x-show="group.year" x-text="'FY ' + group.year"></span>
                                        <span class="text-[10px] text-gray-500 font-mono" x-text="group.dts"></span>
                                    </div>
                                </td>
                                <td class="py-3 px-4 align-top">
                                    <p class="font-bold text-gray-900 leading-snug text-[13px]" x-text="group.title"></p>
                                    <p class="mt-0.5 text-[10px] text-gray-400 font-mono" x-show="group.spt || group.engagement">
                                        <i class="fa-solid fa-file-signature mr-1"></i><span x-text="group.spt ? 'SPT ' + group.spt : ''"></span>
                                        <span class="ml-1.5" x-text="group.engagement || ''"></span>
                                    </p>
                                    <div class="mt-1.5 flex flex-wrap items-center gap-1" x-show="group.roles.length">
                                        <template x-for="role in group.roles" :key="role">
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-emerald-100 text-emerald-800 font-bold text-[10px]"><i class="fa-solid fa-user-check text-[9px]"></i> <span x-text="'Anda: ' + role"></span></span>
                                        </template>
                                    </div>
                                </td>
                                {{-- Sebaran status rekomendasi dalam audit --}}
                                <td class="py-3 px-4 align-top">
                                    <div class="flex flex-wrap gap-1 max-w-[14rem]">
                                        <template x-for="key in statuses" :key="key">
                                            <span x-show="countOf(group, key)" class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full border text-[10px] font-bold" :class="statusMeta[key].badge">
                                                <span class="w-1.5 h-1.5 rounded-full" :class="statusMeta[key].dot"></span><span x-text="countOf(group, key) + ' ' + key"></span>
                                            </span>
                                        </template>
                                    </div>
                                </td>
                                <td class="py-3 px-4 align-top min-w-[10rem]">
                                    <p class="text-xs font-bold" :class="closedOf(group) === itemsOf(group).length ? 'text-emerald-700' : 'text-gray-700'">
                                        <span x-text="closedOf(group)"></span>/<span x-text="itemsOf(group).length"></span> Closed
                                    </p>
                                    <div class="mt-1 h-1.5 w-full rounded-full bg-gray-100 overflow-hidden" style="max-width: 9rem">
                                        <div class="h-full rounded-full bg-emerald-500" :style="`width: ${itemsOf(group).length ? Math.round(closedOf(group) / itemsOf(group).length * 100) : 0}%`"></div>
                                    </div>
                                </td>
                                <td class="py-3 px-4 text-center whitespace-nowrap align-top">
                                    {{-- Halaman detail seluruh sub rekomendasi audit ini; buka / tutup daftar lewat ID di kiri --}}
                                    <a :href="group.url" x-show="group.url" data-rec-view
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen hover:bg-emerald-50 text-gray-700 text-[11px] font-semibold rounded-lg transition">
                                        <i class="fa-regular fa-lightbulb text-citilinkDarkGreen"></i> Lihat Rekomendasi
                                    </a>
                                    <button type="button" @click="toggle(group)" class="mt-1 block mx-auto text-[10px] font-semibold text-gray-500 hover:text-citilinkDarkGreen">
                                        <span x-text="isOpen(group) ? 'Sembunyikan daftar' : 'Tampilkan ' + itemsOf(group).length + ' rekomendasi'"></span>
                                    </button>
                                </td>
                            </tr>
                            <tr class="bg-gray-50/70" x-show="isOpen(group)" x-cloak>
                                <td colspan="5" class="px-4 pb-4">
                                    <div class="border border-gray-200 rounded-lg bg-white shadow-sm overflow-hidden">
                                        <table class="w-full text-left border-collapse">
                                            <thead>
                                                <tr class="bg-gray-50 border-b border-gray-200 text-[10px] font-bold text-gray-500 uppercase tracking-wider">
                                                    <th class="py-2 px-4 whitespace-nowrap">Rec ID</th>
                                                    <th class="py-2 px-4 min-w-[18rem]">Rekomendasi</th>
                                                    <th class="py-2 px-4 min-w-[14rem]">Temuan Terkait</th>
                                                    <th class="py-2 px-4">PIC</th>
                                                    <th class="py-2 px-4">Direktorat</th>
                                                    <th class="py-2 px-4">Target</th>
                                                    <th class="py-2 px-4">Status</th>
                                                    <th class="py-2 px-4 text-center">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-gray-100 text-xs text-gray-700">
                                                <template x-for="row in itemsOf(group)" :key="row.id">
                                            <tr class="hover:bg-gray-50 transition border-l-4" :class="statusMeta[row.status].bar" x-data="{ more: false }">
                                                <td class="py-3 px-4 align-top whitespace-nowrap">
                                                    <a :href="row.url" class="font-mono font-bold text-citilinkDarkGreen hover:underline" x-text="row.code"></a>
                                                    <div class="mt-1.5 flex flex-col items-start gap-1">
                                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded border text-[10px] font-bold" :class="levelClasses[row.risk]" title="Risk temuan">
                                                            <span class="w-1.5 h-1.5 rounded-full" :class="levelDots[row.risk]"></span> Risk <span x-text="row.risk"></span>
                                                        </span>
                                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded border text-[10px] font-bold" :class="levelClasses[row.priority]" title="Priority rekomendasi">
                                                            Priority <span class="ml-1" x-text="row.priority"></span>
                                                        </span>
                                                    </div>
                                                </td>
                                                <td class="py-3 px-4 align-top">
                                                    <div class="rounded-lg bg-gray-50 border border-gray-200 px-3 py-2 text-[11px] text-gray-600 leading-relaxed">
                                                        <p class="whitespace-pre-line" :class="!more && 'line-clamp-3'"><i class="fa-solid fa-comment-dots text-citilinkDarkGreen mr-1"></i><span x-text="row.recommendation"></span></p>
                                                        <button type="button" x-show="(row.recommendation || '').length > 180" @click="more = !more"
                                                            class="mt-1 text-[10px] font-bold text-citilinkDarkGreen hover:underline" x-text="more ? 'Sembunyikan' : 'Selengkapnya'"></button>
                                                    </div>
                                                </td>
                                                <td class="py-3 px-4 align-top">
                                                    <a :href="row.finding_url" class="font-mono text-[10px] font-bold text-gray-400 hover:text-citilinkDarkGreen" x-text="row.finding_code || '-'"></a>
                                                    <p class="font-bold text-gray-900 leading-snug" x-text="row.finding || '-'"></p>
                                                    <p x-show="row.temuan" class="mt-1 text-[11px] text-gray-600 leading-relaxed whitespace-pre-line line-clamp-3" x-text="row.temuan"></p>
                                                </td>
                                                <td class="py-3 px-4 align-top whitespace-nowrap">
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded bg-gray-100 text-gray-700 font-mono font-bold text-[11px]" :title="row.pic" x-text="row.pic_code || row.pic || '-'"></span>
                                                </td>
                                                <td class="py-3 px-4 align-top whitespace-nowrap">
                                                    <span x-show="row.directorate_code" class="inline-flex items-center px-2 py-0.5 rounded bg-emerald-50 border border-emerald-100 text-citilinkDarkGreen font-mono font-bold text-[11px]" :title="row.directorate" x-text="row.directorate_code"></span>
                                                    <span x-show="!row.directorate_code" class="text-gray-400">-</span>
                                                </td>
                                                <td class="py-3 px-4 align-top whitespace-nowrap">
                                                    <p class="font-bold" :class="row.status === 'Overdue' ? 'text-red-600' : 'text-gray-800'"><i class="fa-regular fa-calendar mr-1 text-gray-400"></i><span x-text="row.target_display"></span></p>
                                                    <p x-show="row.days_left !== null" class="mt-0.5 text-[10px] font-semibold"
                                                        :class="row.days_left < 0 ? 'text-red-500' : (row.days_left <= 14 ? 'text-amber-600' : 'text-gray-400')"
                                                        x-text="row.due_label"></p>
                                                </td>
                                                <td class="py-3 px-4 align-top">
                                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border text-[10px] font-bold whitespace-nowrap" :class="statusMeta[row.status].badge">
                                                        <span class="w-1.5 h-1.5 rounded-full" :class="statusMeta[row.status].dot"></span><span x-text="row.status"></span>
                                                    </span>
                                                </td>
                                                <td class="py-3 px-4 align-top text-center whitespace-nowrap">
                                                    <div class="inline-flex items-center gap-1.5">
                                                        <a :href="row.url" class="inline-flex items-center gap-1 px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-semibold rounded-lg transition"><i class="fa-solid fa-eye text-blue-600"></i> Detail</a>
                                                        @include('partials.admin-row-actions', ['label' => 'row.code'])
                                                    </div>
                                                </td>
                                            </tr>
                                                </template>
                                            </tbody>
                                        </table>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </template>
                    <tbody x-show="filtered.length === 0">
                        <tr>
                            <td colspan="5" class="py-14 text-center text-gray-400 text-sm">
                                <i class="fa-regular fa-lightbulb text-3xl mb-2 block"></i>
                                <span x-text="rows.length ? 'Tidak ada rekomendasi yang cocok dengan filter.' : @js($emptyText)"></span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <x-table-pager label="audit" />
        </div>
    </div>

    <script>
        // Daftar rekomendasi dikelompokkan per audit (DTS), urutan kelompok dari server (audit Saya lebih dulu, lalu tahun terbaru)
        window.recommendationTable = function (config) {
            return {
                rows: config.rows,
                groups: config.groups,
                search: '',
                status: 'All',
                priority: 'All',
                division: '',
                pager: amsPager(),
                statuses: @js(Recommendation::DISPLAY_STATUSES),
                statusMeta: @js($statusMeta),
                levelClasses: @js($levelClasses),
                levelDots: @js($levelDots),
                // Rekomendasi per audit tertutup secara default; menyaring (cari / status / priority / Group Divisi) membuka hasilnya
                opened: [],

                init() {
                    ['search', 'status', 'priority', 'division'].forEach((key) => this.$watch(key, () => {
                        this.pager.page = 1;
                        this.opened = this.filtering ? this.filtered.map((group) => group.id) : [];
                    }));
                },

                get filtering() {
                    return this.search.trim() !== '' || this.status !== 'All' || this.priority !== 'All' || this.division !== '';
                },

                get matchedRows() {
                    const q = this.search.trim().toLowerCase();
                    const titles = Object.fromEntries(this.groups.map((group) => [group.id, [group.code, group.dts, group.title, group.spt, group.engagement]]));

                    return this.rows.filter(row =>
                        (this.status === 'All' || row.status === this.status) &&
                        (this.priority === 'All' || row.priority === this.priority) &&
                        (!this.division || String(row.department_id) === this.division) &&
                        (!q || [row.code, row.finding_code, row.finding, row.temuan, row.department, row.department_code, row.recommendation, row.pic, row.pic_code, row.directorate_code, row.directorate, ...(titles[row.group] || [])]
                            .some(value => (value || '').toLowerCase().includes(q)))
                    );
                },

                get byGroup() {
                    const map = {};
                    this.matchedRows.forEach((row) => { (map[row.group] = map[row.group] || []).push(row); });

                    return map;
                },

                itemsOf(group) {
                    return this.byGroup[group.id] || [];
                },

                countOf(group, key) {
                    return this.itemsOf(group).filter((row) => row.status === key).length;
                },

                closedOf(group) {
                    return this.countOf(group, 'Closed');
                },

                get filtered() {
                    return this.groups.filter((group) => this.itemsOf(group).length > 0);
                },

                isOpen(group) {
                    return this.opened.includes(group.id);
                },

                toggle(group) {
                    this.opened = this.isOpen(group) ? this.opened.filter((id) => id !== group.id) : [...this.opened, group.id];
                },

                get allOpen() {
                    return this.filtered.length > 0 && this.filtered.every((group) => this.isOpen(group));
                },

                toggleAll() {
                    this.opened = this.allOpen ? [] : this.filtered.map((group) => group.id);
                },
            };
        };
    </script>
</x-app-layout>
