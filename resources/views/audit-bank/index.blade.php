<x-app-layout>
    @php
        $statusClasses = [
            'Completed' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'Approved' => 'bg-sky-50 text-sky-700 border-sky-200',
            'Arsip' => 'bg-gray-100 text-gray-600 border-gray-200',
        ];
        $complete = $rows->filter(fn ($r) => $r['total'] > 0 && $r['available'] === $r['total'])->count();
        $average = $rows->count() ? round($rows->avg('percent'), 2) : 0;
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

    <div x-data="auditBankList(@js(['rows' => $rows]))" class="space-y-5">
        <!-- Ringkasan -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            @foreach ([
                ['SPT di Audit Bank', $rows->where('archived', false)->count(), 'text-citilinkDarkGreen', 'border-t-citilinkDarkGreen'],
                ['Dokumen Audit Terhubung', $rows->sum('documents'), 'text-sky-700', 'border-t-sky-600'],
                ['SPT Dokumen Lengkap', $complete, 'text-emerald-700', 'border-t-emerald-500'],
                ['Rata-rata Kelengkapan', number_format($average, 2, ',', '.').'%', 'text-amber-600', 'border-t-amber-500'],
            ] as [$label, $value, $text, $border])
                <div class="bg-white rounded-xl border border-gray-200 border-t-4 {{ $border }} shadow-sm px-5 py-4">
                    <p class="text-3xl font-black {{ $text }} tabular-nums">{{ $value }}</p>
                    <p class="text-xs text-gray-500 mt-1">{{ $label }}</p>
                </div>
            @endforeach
        </div>

        <!-- Filter -->
        <div class="flex flex-wrap items-center gap-2">
            <div class="relative flex-1 min-w-[14rem]">
                <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                <input type="search" x-model="search" placeholder="Cari nomor SPT atau judul audit..."
                    class="w-full pl-9 pr-3 py-2 bg-white border border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen">
            </div>
            <select x-model="year" class="w-40 border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen" aria-label="Tahun audit">
                <option value="">Semua Tahun</option>
                @foreach ($years as $year)
                    <option value="{{ $year }}">{{ $year }}</option>
                @endforeach
            </select>
            @foreach (['active' => 'Aktif', 'archived' => 'Arsip', 'all' => 'Semua'] as $key => $label)
                <button type="button" @click="view = '{{ $key }}'"
                    class="px-3.5 py-2 rounded-lg text-sm font-semibold border transition"
                    :class="view === '{{ $key }}' ? 'bg-citilinkDarkGreen text-white border-citilinkDarkGreen' : 'bg-white text-gray-600 border-gray-200 hover:border-citilinkGreen'">{{ $label }}</button>
            @endforeach
        </div>

        <!-- Daftar SPT -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-[13px]">
                    <thead class="bg-gray-50 border-b border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                        <tr>
                            <th class="py-3 px-3 w-10">No</th>
                            <th class="py-3 px-3 whitespace-nowrap">Nomor SPT</th>
                            <th class="py-3 px-3">Judul Audit</th>
                            <th class="py-3 px-3">Tahun</th>
                            <th class="py-3 px-3 whitespace-nowrap">Periode Audit</th>
                            <th class="py-3 px-3">Status</th>
                            <th class="py-3 px-3 text-center whitespace-nowrap">Dokumen Audit</th>
                            <th class="py-3 px-3 text-center whitespace-nowrap">Data Pendukung</th>
                            <th class="py-3 px-3 min-w-[13rem]">Kelengkapan Dokumen</th>
                            <th class="py-3 px-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="(row, index) in pager.slice(filtered)" :key="row.id">
                            <tr class="hover:bg-gray-50/80 transition">
                                <td class="py-3 px-3 text-xs text-gray-400 tabular-nums" x-text="pager.from(filtered.length) + index"></td>
                                <td class="py-3 px-3 font-mono text-xs font-bold text-citilinkDarkGreen whitespace-nowrap" x-text="row.nomor"></td>
                                <td class="py-3 px-3 min-w-[12rem] font-semibold text-gray-900">
                                    <a :href="row.url" class="hover:text-citilinkDarkGreen hover:underline" x-text="row.title"></a>
                                </td>
                                <td class="py-3 px-3 text-gray-700 tabular-nums" x-text="row.year"></td>
                                <td class="py-3 px-3 text-xs text-gray-600 whitespace-nowrap" x-text="row.period"></td>
                                <td class="py-3 px-3">
                                    <span class="inline-flex px-2 py-0.5 rounded-md border text-[11px] font-bold whitespace-nowrap" :class="statusClasses[row.status]" x-text="row.status"></span>
                                </td>
                                <td class="py-3 px-3 text-center font-bold text-gray-800 tabular-nums" x-text="row.documents"></td>
                                <td class="py-3 px-3 text-center font-bold text-gray-800 tabular-nums" x-text="row.supporting"></td>
                                <td class="py-3 px-3">
                                    <div class="flex items-center gap-2">
                                        <div class="flex-1 h-2 bg-gray-100 rounded-full overflow-hidden">
                                            <div class="h-full rounded-full" :class="row.percent >= 100 ? 'bg-emerald-500' : (row.percent >= 50 ? 'bg-amber-400' : 'bg-red-400')" :style="'width:' + row.percent + '%'"></div>
                                        </div>
                                        <span class="text-xs font-bold text-gray-800 tabular-nums whitespace-nowrap" x-text="row.available + '/' + row.total"></span>
                                    </div>
                                    <p class="mt-1 text-[10px] text-gray-500" x-show="row.missing.length" :title="'Belum tersedia: ' + row.missing.join(', ')">
                                        Belum: <span x-text="row.missing.join(', ')"></span>
                                    </p>
                                </td>
                                <td class="py-3 px-3 text-right">
                                    <a :href="row.url" class="px-3 py-1.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg whitespace-nowrap">Buka</a>
                                </td>
                            </tr>
                        </template>
                        <template x-if="filtered.length === 0">
                            <tr>
                                <td colspan="10" class="py-14 text-center text-gray-400 text-sm">
                                    <i class="fa-solid fa-building-columns text-2xl mb-2 block"></i>
                                    <span x-text="rows.length ? 'Tidak ada SPT yang cocok dengan filter.' : 'Belum ada SPT yang disetujui. SPT yang sudah APPROVED di menu SPT otomatis tampil di Audit Bank.'"></span>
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
                pager: amsPager(),
                statusClasses: @js($statusClasses),

                get filtered() {
                    const q = this.search.trim().toLowerCase();

                    return this.rows.filter(row =>
                        (this.view === 'all' || (this.view === 'archived') === row.archived) &&
                        (!this.year || row.year === this.year) &&
                        (!q || [row.nomor, row.title].some(value => (value || '').toLowerCase().includes(q)))
                    );
                },
            };
        };
    </script>
</x-app-layout>
