<x-app-layout>
    @php
        $statusClasses = [
            'Completed' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'Approved' => 'bg-sky-50 text-sky-700 border-sky-200',
            'Arsip' => 'bg-gray-100 text-gray-600 border-gray-200',
        ];
        $statusDots = ['Completed' => 'bg-emerald-500', 'Approved' => 'bg-sky-500', 'Arsip' => 'bg-gray-400'];
        $isComplete = fn ($r) => $r['total'] > 0 && $r['available'] === $r['total'];
        $complete = $rows->filter($isComplete)->count();
        $average = $rows->count() ? round($rows->avg('percent'), 2) : 0;
        $activeCount = $rows->where('archived', false)->count();
        $archivedCount = $rows->where('archived', true)->count();
        $incomplete = $rows->count() - $complete;
        $partial = $rows->reject($isComplete)->filter(fn ($r) => $r['percent'] >= 50)->count();
        $share = fn ($value) => $rows->count() ? (int) round($value / $rows->count() * 100) : 0;
    @endphp

    <x-feature-banner
        badge="AUDIT BANK"
        icon="fa-solid fa-building-columns"
        title="Audit Bank"
        description="Repositori dokumen audit historis per SPT — KKP, DTS, LHP, Exsum, MTL, BATL terhubung otomatis dari menunya, ditambah Data Pendukung (SOP, Manual, dokumen lainnya) yang diunggah, dengan pemantauan kelengkapan dokumen."
    >
        @if ($canManageCategories || $canCreateSpt)
            <x-slot name="actions">
                @if ($canManageCategories)
                    <a href="{{ route('audit-bank.categories.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                        <i class="fa-solid fa-sliders"></i> Kategori Dokumen
                    </a>
                @endif
                @if ($canCreateSpt)
                    <a href="{{ route('spt.create') }}" class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                        <i class="fa-solid fa-plus"></i> Tambah SPT
                    </a>
                @endif
            </x-slot>
        @endif
    </x-feature-banner>

    <div x-data="auditBankList(@js(['rows' => $rows]))" class="ams-aa3d ams-list3d space-y-6">
        {{-- Ringkasan 3D: klik kartu untuk menyaring --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 2xl:grid-cols-5 gap-4">
            <x-list3d.kpi tone="aa-tone-brand" label="SPT di Audit Bank" :value="$activeCount" icon="fa-building-columns"
                :hint="$archivedCount.' SPT diarsipkan'" :bar="$share($activeCount)"
                x-on:click="view = 'active'; completeness = ''" active="view === 'active' && !completeness" />
            <x-list3d.kpi tone="aa-tone-sky" label="Dokumen Audit Terhubung" :value="$rows->sum('documents')" icon="fa-link"
                :hint="'+ '.$rows->sum('supporting').' data pendukung diunggah'" :delay="60" static />
            <x-list3d.kpi tone="aa-tone-green" label="SPT Dokumen Lengkap" :value="$complete" icon="fa-circle-check"
                hint="Seluruh kategori wajib tersedia" :bar="$share($complete)" :delay="120"
                x-on:click="completeness = completeness === 'complete' ? '' : 'complete'; view = 'all'" active="completeness === 'complete'" />
            <x-list3d.kpi tone="aa-tone-amber" label="Belum Lengkap" :value="$incomplete" icon="fa-hourglass-half"
                hint="Masih ada dokumen wajib kosong" :bar="$share($incomplete)" :delay="180"
                x-on:click="completeness = completeness === 'incomplete' ? '' : 'incomplete'; view = 'all'" active="completeness === 'incomplete'" />
            <x-list3d.hero title="Rata-rata Kelengkapan" icon="fa-chart-pie" :percent="$average"
                spread-title="Sebaran Kelengkapan Dokumen"
                :spread="[['Lengkap', $complete, 'bg-lime-300'], ['Sebagian (≥ 50%)', $partial, 'bg-amber-300'], ['Kurang (< 50%)', max(0, $incomplete - $partial), 'bg-red-300']]">
                <p class="text-lg font-black text-white leading-tight">{{ number_format($average, 2, ',', '.') }}%</p>
                <p>rata-rata dari {{ $rows->count() }} SPT</p>
                <p class="text-white/70">{{ $complete }} lengkap · {{ $incomplete }} belum</p>
            </x-list3d.hero>
        </div>

        <div class="aa-card overflow-hidden" style="animation-delay: 300ms">
            {{-- Panel filter --}}
            <div class="aa-table-head p-4 space-y-3.5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="font-bold text-gray-800 text-sm flex items-center gap-2.5"><span class="aa-icon aa-icon-sm aa-tone-brand"><i class="fa-solid fa-box-archive"></i></span> Repositori SPT</h3>
                    <span class="px-2.5 py-1 rounded-full bg-white/80 border border-gray-200 text-[11px] font-semibold text-gray-600 shadow-sm"><i class="fa-solid fa-list-ol mr-1 text-citilinkDarkGreen"></i>Menampilkan <strong class="text-gray-700" x-text="filtered.length">{{ $activeCount }}</strong> dari {{ $rows->count() }} SPT</span>
                </div>
                <div class="flex flex-col lg:flex-row gap-3">
                    <div class="relative flex-1">
                        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                        <input type="search" x-model="search" placeholder="Cari nomor SPT atau judul audit..." aria-label="Cari SPT"
                            class="w-full pl-8 border border-gray-200 rounded-lg text-xs py-2 focus:ring-1 focus:ring-citilinkGreen focus:border-citilinkGreen">
                    </div>
                    <select x-model="year" class="lg:w-36 border border-gray-200 rounded-lg text-xs py-2 pl-3 pr-8" aria-label="Tahun audit">
                        <option value="">Semua Tahun</option>
                        @foreach ($years as $year)
                            <option value="{{ $year }}">Tahun {{ $year }}</option>
                        @endforeach
                    </select>
                    <button type="button" @click="reset()" :disabled="!dirty" title="Hapus pencarian & filter"
                        class="lg:w-32 min-h-[2.5rem] inline-flex items-center justify-center gap-1.5 px-4 bg-white border rounded-xl text-xs font-bold transition"
                        :class="dirty ? 'border-gray-300 text-gray-700 hover:border-red-300 hover:text-red-600' : 'border-gray-200 text-gray-400 cursor-default'">
                        <i class="fa-solid fa-xmark"></i> Reset
                    </button>
                </div>
                <div class="grid grid-cols-1 2xl:grid-cols-2 gap-3">
                    <div class="aa-tabs-fill flex flex-wrap items-center gap-1.5" role="tablist" aria-label="Filter status SPT">
                        <span class="aa-tabs-label text-[10px] font-bold uppercase tracking-wider text-gray-400">Status</span>
                        @foreach (['active' => ['Aktif', $activeCount, 'fa-folder-open'], 'archived' => ['Arsip', $archivedCount, 'fa-box-archive'], 'all' => ['Semua', $rows->count(), 'fa-layer-group']] as $key => [$label, $count, $icon])
                            <button type="button" @click="view = '{{ $key }}'" role="tab" :aria-selected="view === '{{ $key }}'"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-[11px] font-bold border transition">
                                <i class="fa-solid {{ $icon }} text-[10px]"></i> {{ $label }} <span>{{ $count }}</span>
                            </button>
                        @endforeach
                    </div>
                    <div class="aa-tabs-fill flex flex-wrap items-center gap-1.5" role="tablist" aria-label="Filter kelengkapan dokumen">
                        <span class="aa-tabs-label text-[10px] font-bold uppercase tracking-wider text-gray-400">Kelengkapan</span>
                        @foreach (['' => ['Semua', $rows->count(), 'fa-layer-group'], 'complete' => ['Lengkap', $complete, 'fa-circle-check'], 'incomplete' => ['Belum Lengkap', $incomplete, 'fa-hourglass-half']] as $key => [$label, $count, $icon])
                            <button type="button" @click="completeness = '{{ $key }}'" role="tab" :aria-selected="completeness === '{{ $key }}'"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-[11px] font-bold border transition">
                                <i class="fa-solid {{ $icon }} text-[10px]"></i> {{ $label }} <span>{{ $count }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="aa-table w-full text-left text-[13px] border-collapse">
                    <thead>
                        <tr class="border-b border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                            <th class="py-3 px-4 w-10">No</th>
                            <th class="py-3 px-3 whitespace-nowrap">Nomor SPT</th>
                            <th class="py-3 px-3 min-w-[16rem]">Judul Audit</th>
                            <th class="py-3 px-3">Status</th>
                            <th class="py-3 px-3 text-center whitespace-nowrap">Dokumen Audit</th>
                            <th class="py-3 px-3 text-center whitespace-nowrap">Data Pendukung</th>
                            <th class="py-3 px-3 min-w-[14rem]">Kelengkapan Dokumen</th>
                            <th class="py-3 px-4 text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(row, index) in pager.slice(filtered)" :key="row.id">
                            <tr class="border-l-4 border-b border-b-gray-100 transition" :class="row.archived ? 'border-l-gray-300' : (row.percent >= 100 ? 'border-l-emerald-500' : (row.percent >= 50 ? 'border-l-amber-400' : 'border-l-red-400'))">
                                <td class="py-3 px-4 text-xs text-gray-400 tabular-nums" x-text="pager.from(filtered.length) + index"></td>
                                <td class="py-3 px-3 whitespace-nowrap">
                                    <a :href="row.url" class="font-mono text-[11px] font-bold" x-text="row.nomor"></a>
                                </td>
                                <td class="py-3 px-3">
                                    <a :href="row.url" class="font-bold text-gray-900 hover:text-citilinkDarkGreen leading-snug" x-text="row.title"></a>
                                    <p class="mt-1 flex flex-wrap items-center gap-1.5 text-[10px] text-gray-500">
                                        <span class="px-1.5 py-0.5 rounded bg-gray-100 text-gray-600 font-bold" x-text="'FY ' + row.year"></span>
                                        <span><i class="fa-regular fa-calendar mr-1 text-gray-400"></i><span x-text="row.period"></span></span>
                                    </p>
                                </td>
                                <td class="py-3 px-3">
                                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full border text-[11px] font-bold whitespace-nowrap" :class="statusClasses[row.status]">
                                        <span class="w-1.5 h-1.5 rounded-full" :class="statusDots[row.status]"></span><span x-text="row.status"></span>
                                    </span>
                                </td>
                                <td class="py-3 px-3 text-center">
                                    <span class="bank-count" :class="row.documents ? 'is-on' : ''"><i class="fa-solid fa-link text-[9px]"></i> <span x-text="row.documents"></span></span>
                                </td>
                                <td class="py-3 px-3 text-center">
                                    <span class="bank-count" :class="row.supporting ? 'is-on' : ''"><i class="fa-solid fa-paperclip text-[9px]"></i> <span x-text="row.supporting"></span></span>
                                </td>
                                <td class="py-3 px-3">
                                    <div class="flex items-center gap-2">
                                        <div class="aa-bar flex-1">
                                            <div class="aa-bar-fill" :class="row.percent >= 100 ? 'bg-gradient-to-r from-emerald-400 to-emerald-600' : (row.percent >= 50 ? 'bg-gradient-to-r from-amber-300 to-amber-500' : 'bg-gradient-to-r from-red-300 to-red-500')" :style="'width:' + row.percent + '%'"></div>
                                        </div>
                                        <span class="text-xs font-black text-gray-800 tabular-nums whitespace-nowrap" x-text="row.available + '/' + row.total"></span>
                                    </div>
                                    <div class="mt-1.5 flex flex-wrap gap-1" x-show="row.missing.length" :title="'Belum tersedia: ' + row.missing.join(', ')">
                                        <span class="text-[10px] text-gray-400">Belum:</span>
                                        <template x-for="name in row.missing" :key="name">
                                            <span class="px-1.5 rounded bg-red-50 text-red-600 border border-red-100 text-[10px] font-bold" x-text="name"></span>
                                        </template>
                                    </div>
                                    <p class="mt-1 text-[10px] font-bold text-emerald-700" x-show="!row.missing.length && row.total"><i class="fa-solid fa-circle-check mr-1"></i>Dokumen lengkap</p>
                                </td>
                                <td class="py-3 px-4 text-center">
                                    <a :href="row.url" class="aa-act aa-act-primary whitespace-nowrap"><i class="fa-solid fa-folder-open text-[10px]"></i> Buka</a>
                                </td>
                            </tr>
                        </template>
                        <template x-if="filtered.length === 0">
                            <tr>
                                <td colspan="8" class="py-14 text-center text-gray-400 text-sm">
                                    <span class="aa-icon aa-tone-slate mb-3"><i class="fa-solid fa-building-columns"></i></span>
                                    <p x-text="rows.length ? 'Tidak ada SPT yang cocok dengan filter.' : 'Belum ada SPT yang disetujui. SPT yang sudah APPROVED di menu SPT otomatis tampil di Audit Bank.'"></p>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <x-table-pager label="SPT" />
        </div>
    </div>

    <script>
        window.auditBankList = function (config) {
            return {
                rows: config.rows,
                search: '',
                year: '',
                view: 'active',
                completeness: '',
                pager: amsPager(),
                statusClasses: @js($statusClasses),
                statusDots: @js($statusDots),

                get dirty() {
                    return !!(this.search || this.year || this.view !== 'active' || this.completeness);
                },

                reset() {
                    this.search = this.year = this.completeness = '';
                    this.view = 'active';
                },

                get filtered() {
                    const q = this.search.trim().toLowerCase();
                    const complete = row => row.total > 0 && row.available === row.total;

                    return this.rows.filter(row =>
                        (this.view === 'all' || (this.view === 'archived') === row.archived) &&
                        (!this.year || row.year === this.year) &&
                        (!this.completeness || (this.completeness === 'complete') === complete(row)) &&
                        (!q || [row.nomor, row.title].some(value => (value || '').toLowerCase().includes(q)))
                    );
                },
            };
        };
    </script>
</x-app-layout>
