@use('App\Models\Finding')
<x-app-layout>
    @php
        $statusClasses = [
            'Open' => 'bg-blue-50 text-blue-700',
            'In Progress' => 'bg-indigo-50 text-indigo-700',
            'Overdue' => 'bg-red-50 text-red-700',
            'Closed' => 'bg-green-50 text-green-700',
        ];
        $statusLabels = ['Open' => 'Open', 'In Progress' => 'Action In Progress', 'Overdue' => 'Overdue', 'Closed' => 'Closed'];
        $statusDots = ['Open' => 'bg-blue-600', 'In Progress' => 'bg-indigo-600', 'Overdue' => 'bg-red-600', 'Closed' => 'bg-green-600'];
        $levelClasses = [
            'Critical' => 'bg-red-100 text-red-700',
            'High' => 'bg-orange-50 text-orange-700',
            'Medium' => 'bg-amber-100 text-amber-800',
            'Low' => 'bg-green-50 text-green-700',
        ];
        $levelBars = ['Critical' => 'border-red-600', 'High' => 'border-orange-500', 'Medium' => 'border-amber-400', 'Low' => 'border-green-500'];
        $levelDots = ['Critical' => 'bg-red-600', 'High' => 'bg-orange-500', 'Medium' => 'bg-amber-500', 'Low' => 'bg-green-600'];
        $stageClasses = [
            'Draft DTS' => 'text-gray-500',
            'DTS' => 'text-sky-700',
            'Persetujuan DTS' => 'text-amber-700',
            'Persetujuan' => 'text-emerald-700',
        ];
    @endphp

    <x-feature-banner
        badge="TEMUAN AUDIT · DTS (DA-006DTS)"
        icon="fa-solid fa-magnifying-glass-chart"
        title="Daftar Temuan Sementara"
        description="Temuan audit per engagement — disusun dalam format DTS (DA-006DTS) melalui tahapan Draft DTS, DTS, Persetujuan DTS, hingga Persetujuan."
    >
        @if ($canCreate)
            <x-slot name="actions">
                <a href="{{ route('findings.create') }}" class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                    <i class="fa-solid fa-plus"></i> Catat Temuan Baru
                </a>
            </x-slot>
        @endif
    </x-feature-banner>

    @if (session('status'))
        <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2 text-sm">
            <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
        </div>
    @endif

    <div x-data="findingTable(@js(['rows' => $rows]))" class="space-y-5">
        <!-- KPI -->
        <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-4">
            @foreach ([
                ['Total Findings', $total, 'text-citilinkDarkGreen', 'border-t-citilinkDarkGreen', "risk = 'All'; status = 'All'"],
                ['Critical', $critical, 'text-red-600', 'border-t-red-600', "risk = 'Critical'"],
                ['High Risk', $high, 'text-orange-600', 'border-t-orange-500', "risk = 'High'"],
                ['Open', $counts['Open'], 'text-blue-600', 'border-t-blue-600', "status = 'Open'"],
                ['Overdue', $counts['Overdue'], 'text-red-700', 'border-t-red-700', "status = 'Overdue'"],
                ['Closed', $counts['Closed'], 'text-green-600', 'border-t-green-600', "status = 'Closed'"],
            ] as [$label, $value, $text, $border, $click])
                <button type="button" @click="{{ $click }}"
                    class="text-left bg-white rounded-xl border border-gray-200 border-t-4 {{ $border }} shadow-sm px-5 py-4 hover:shadow-md transition">
                    <p class="text-3xl font-black {{ $text }}">{{ $value }}</p>
                    <p class="text-xs text-gray-500 mt-1">{{ $label }}</p>
                </button>
            @endforeach
        </div>

        <!-- Filter -->
        <div class="flex flex-wrap items-center gap-2">
            <div class="relative flex-1 min-w-[14rem]">
                <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                <input type="search" x-model="search" placeholder="Search findings..."
                    class="w-full pl-9 pr-3 py-2 bg-white border border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen">
            </div>
            @foreach (['All', 'Critical', 'High', 'Medium', 'Low'] as $tab)
                <button type="button" @click="risk = '{{ $tab }}'"
                    class="px-3.5 py-2 rounded-lg text-sm font-semibold border transition"
                    :class="risk === '{{ $tab }}' ? 'bg-citilinkDarkGreen text-white border-citilinkDarkGreen' : 'bg-white text-gray-600 border-gray-200 hover:border-citilinkGreen'">{{ $tab }}</button>
            @endforeach
            <span class="w-px h-6 bg-gray-200 mx-1"></span>
            @foreach (['All', ...Finding::FOLLOW_UP_STATUSES] as $tab)
                <button type="button" @click="status = '{{ $tab }}'"
                    class="px-3.5 py-2 rounded-lg text-sm font-semibold border transition"
                    :class="status === '{{ $tab }}' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-gray-600 border-gray-200 hover:border-citilinkGreen'">{{ $tab }}</button>
            @endforeach
        </div>

        <!-- Tabel temuan -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-[13px]">
                    <thead class="bg-gray-50 border-b border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                        <tr>
                            <th class="py-3 px-3 whitespace-nowrap">Finding ID</th>
                            <th class="py-3 px-3">Finding Title</th>
                            <th class="py-3 px-3">Group Divisi</th>
                            <th class="py-3 px-3">Klasifikasi Temuan</th>
                            <th class="py-3 px-3 whitespace-nowrap">Risk Level</th>
                            <th class="py-3 px-3">PIC</th>
                            <th class="py-3 px-3 whitespace-nowrap">Due Date</th>
                            <th class="py-3 px-3">Status</th>
                            <th class="py-3 px-3 text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="row in pager.slice(filtered)" :key="row.id">
                            <tr class="hover:bg-gray-50/80 transition">
                                <td class="py-3.5 px-3 font-mono text-xs font-bold text-citilinkDarkGreen whitespace-nowrap" x-text="row.code"></td>
                                <td class="py-3.5 px-3 min-w-[13rem] max-w-[17rem]">
                                    <p class="font-semibold text-gray-900 leading-snug" x-text="row.title"></p>
                                    <p class="font-mono text-[11px] text-gray-400 mt-0.5" x-text="row.engagement || '-'"></p>
                                </td>
                                <td class="py-3.5 px-3 min-w-[8rem] text-gray-800" x-text="row.department"></td>
                                <td class="py-3.5 px-3 min-w-[8rem] text-gray-500" x-text="row.classification"></td>
                                <td class="py-3.5 px-3">
                                    <span class="inline-flex items-center gap-1.5 pl-2 border-l-[3px]" :class="levelBars[row.risk]">
                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[11px] font-bold" :class="levelClasses[row.risk]">
                                            <span class="w-1.5 h-1.5 rounded-full" :class="levelDots[row.risk]"></span><span x-text="row.risk"></span>
                                        </span>
                                    </span>
                                </td>
                                <td class="py-3.5 px-3 min-w-[8rem] text-gray-800" x-text="row.pic"></td>
                                <td class="py-3.5 px-3 font-mono text-xs whitespace-nowrap" :class="row.status === 'Overdue' ? 'text-red-600 font-bold' : 'text-gray-600'" x-text="row.due || '—'"></td>
                                <td class="py-3.5 px-3">
                                    <span class="inline-flex items-center gap-1.5 whitespace-nowrap px-2 py-0.5 rounded-md text-[11px] font-bold" :class="statusClasses[row.status]">
                                        <span class="w-1.5 h-1.5 rounded-full" :class="statusDots[row.status]"></span><span x-text="statusLabels[row.status]"></span>
                                    </span>
                                    <p class="text-[10px] font-semibold mt-1 whitespace-nowrap" :class="stageClasses[row.stage]" x-text="row.stage"></p>
                                </td>
                                <td class="py-3.5 px-3 text-center whitespace-nowrap">
                                    <a :href="row.url" class="inline-flex px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen hover:text-citilinkDarkGreen text-gray-700 text-xs font-semibold rounded-lg transition">View</a>
                                    @include('partials.admin-row-actions', ['label' => "'temuan ' + row.code + ' beserta rekomendasinya'"])
                                </td>
                            </tr>
                        </template>
                        <template x-if="filtered.length === 0">
                            <tr>
                                <td colspan="9" class="py-14 text-center text-gray-400 text-sm">
                                    <i class="fa-solid fa-magnifying-glass-chart text-2xl mb-2 block"></i>
                                    <span x-text="rows.length ? 'Tidak ada temuan yang cocok dengan filter.' : @js($canCreate ? 'Belum ada temuan. Klik Catat Temuan Baru atau Jadikan Temuan dari Kertas Kerja Pemeriksaan.' : 'Belum ada temuan.')"></span>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <x-table-pager label="temuan" />
        </div>
    </div>

    <script>
        window.findingTable = function (config) {
            return {
                rows: config.rows,
                search: '',
                risk: 'All',
                status: 'All',
                pager: amsPager(),
                statusClasses: @js($statusClasses),
                statusLabels: @js($statusLabels),
                statusDots: @js($statusDots),
                levelClasses: @js($levelClasses),
                levelBars: @js($levelBars),
                levelDots: @js($levelDots),
                stageClasses: @js($stageClasses),

                get filtered() {
                    const q = this.search.trim().toLowerCase();

                    return this.rows.filter(row =>
                        (this.risk === 'All' || row.risk === this.risk) &&
                        (this.status === 'All' || row.status === this.status) &&
                        (!q || [row.code, row.title, row.engagement, row.department, row.classification, row.directorate, row.pic, row.stage]
                            .some(value => (value || '').toLowerCase().includes(q)))
                    );
                },
            };
        };
    </script>
</x-app-layout>
