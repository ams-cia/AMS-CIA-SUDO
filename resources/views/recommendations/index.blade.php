@use('App\Models\Recommendation')
<x-app-layout>
    @php
        $statusClasses = [
            'Open' => 'bg-blue-50 text-blue-700',
            'In Progress' => 'bg-violet-50 text-violet-700',
            'Overdue' => 'bg-red-50 text-red-700',
            'Closed' => 'bg-green-50 text-green-700',
        ];
        $statusDots = ['Open' => 'bg-blue-600', 'In Progress' => 'bg-violet-600', 'Overdue' => 'bg-red-600', 'Closed' => 'bg-green-600'];
        $levelClasses = [
            'Critical' => 'bg-red-100 text-red-700',
            'High' => 'bg-orange-50 text-orange-700',
            'Medium' => 'bg-amber-100 text-amber-800',
            'Low' => 'bg-green-50 text-green-700',
        ];
        $levelBars = ['Critical' => 'border-red-600', 'High' => 'border-orange-500', 'Medium' => 'border-amber-400', 'Low' => 'border-green-500'];
        $levelDots = ['Critical' => 'bg-red-600', 'High' => 'bg-orange-500', 'Medium' => 'bg-amber-500', 'Low' => 'bg-green-600'];
        $segments = [
            ['Closed', 'bg-green-600'],
            ['In Progress', 'bg-violet-600'],
            ['Open', 'bg-blue-600'],
            ['Overdue', 'bg-red-600'],
        ];
    @endphp

    <x-feature-banner
        badge="MONITORING TINDAK LANJUT"
        icon="fa-regular fa-lightbulb"
        title="Recommendations"
        description="Kelola seluruh rekomendasi audit atas temuan (DTS) dan pantau tindak lanjutnya hingga Closed."
    >
        @if ($canCreate)
            <x-slot name="actions">
                <a href="{{ route('recommendations.create') }}" class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                    <i class="fa-solid fa-plus"></i> New Recommendation
                </a>
            </x-slot>
        @endif
    </x-feature-banner>

    @if (session('status'))
        <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2 text-sm">
            <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
        </div>
    @endif

    <div x-data="recommendationTable(@js(['rows' => $rows]))" class="space-y-5">
        <!-- KPI -->
        <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-4">
            @foreach ([
                ['Total', $total, 'text-citilinkDarkGreen', 'border-t-citilinkDarkGreen', 'All'],
                ['Open', $counts['Open'], 'text-blue-600', 'border-t-blue-600', 'Open'],
                ['In Progress', $counts['In Progress'], 'text-violet-600', 'border-t-violet-600', 'In Progress'],
                ['Overdue', $counts['Overdue'], 'text-red-600', 'border-t-red-600', 'Overdue'],
                ['Closed', $counts['Closed'], 'text-green-600', 'border-t-green-600', 'Closed'],
            ] as [$label, $value, $text, $border, $filter])
                <button type="button" @click="status = '{{ $filter }}'"
                    class="text-left bg-white rounded-xl border border-gray-200 border-t-4 {{ $border }} shadow-sm px-5 py-4 hover:shadow-md transition"
                    :class="status === '{{ $filter }}' ? 'ring-2 ring-citilinkGreen/50' : ''">
                    <p class="text-3xl font-black {{ $text }}">{{ $value }}</p>
                    <p class="text-xs text-gray-500 mt-1">{{ $label }}</p>
                </button>
            @endforeach
        </div>

        <!-- Implementation rate -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm px-5 py-4 flex items-center gap-4">
            <span class="text-xs font-bold text-gray-700 whitespace-nowrap">Implementation Rate</span>
            <div class="flex-1 h-2.5 bg-gray-100 rounded-full overflow-hidden flex">
                @foreach ($segments as [$status, $color])
                    @if ($total && $counts[$status])
                        <div class="h-full {{ $color }}" style="width: {{ $counts[$status] / $total * 100 }}%" title="{{ $status }}: {{ $counts[$status] }}"></div>
                    @endif
                @endforeach
            </div>
            <span class="text-lg font-black text-green-700 whitespace-nowrap">{{ $closedRate }}% closed</span>
        </div>

        <!-- Filter -->
        <div class="flex flex-wrap items-center gap-2">
            <div class="relative flex-1 min-w-[14rem] max-w-xs">
                <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                <input type="search" x-model="search" placeholder="Cari rekomendasi, finding, Group Divisi..."
                    class="w-full pl-9 pr-3 py-2 bg-white border border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen">
            </div>
            @foreach (['All', ...Recommendation::DISPLAY_STATUSES] as $tab)
                <button type="button" @click="status = '{{ $tab }}'"
                    class="px-3.5 py-2 rounded-lg text-sm font-semibold border transition"
                    :class="status === '{{ $tab }}' ? 'bg-citilinkDarkGreen text-white border-citilinkDarkGreen' : 'bg-white text-gray-600 border-gray-200 hover:border-citilinkGreen'">{{ $tab }}</button>
            @endforeach
            <span class="w-px h-6 bg-gray-200 mx-1"></span>
            @foreach (['All', ...Recommendation::LEVELS] as $tab)
                <button type="button" @click="priority = '{{ $tab }}'"
                    class="px-3.5 py-2 rounded-lg text-sm font-semibold border transition"
                    :class="priority === '{{ $tab }}' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-gray-600 border-gray-200 hover:border-citilinkGreen'">{{ $tab }}</button>
            @endforeach
        </div>

        <!-- Tabel rekomendasi -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-[13px]">
                    <thead class="bg-gray-50 border-b border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                        <tr>
                            <th class="py-3 px-2.5 whitespace-nowrap">Rec ID</th>
                            <th class="py-3 px-2.5">Finding Terkait</th>
                            <th class="py-3 px-2.5">Group Divisi</th>
                            <th class="py-3 px-2.5">Risk</th>
                            <th class="py-3 px-2.5">Priority</th>
                            <th class="py-3 px-2.5">Rekomendasi</th>
                            <th class="py-3 px-2.5">PIC</th>
                            <th class="py-3 px-2.5">Target</th>
                            <th class="py-3 px-2.5">Status</th>
                            <th class="py-3 px-2.5"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="row in pager.slice(filtered)" :key="row.id">
                            <tr class="transition" :class="row.status === 'Overdue' ? 'bg-red-50/60 hover:bg-red-50' : 'hover:bg-gray-50/80'">
                                <td class="py-3.5 px-2.5 font-mono text-xs font-bold text-citilinkDarkGreen whitespace-nowrap" x-text="row.code"></td>
                                <td class="py-3.5 px-2.5 min-w-[11rem] max-w-[13rem]">
                                    <p class="font-mono text-[10px] text-gray-400" x-text="row.finding_code || '-'"></p>
                                    <p class="font-semibold text-gray-900 leading-snug line-clamp-2" :title="row.finding" x-text="row.finding"></p>
                                </td>
                                <td class="py-3.5 px-2.5 min-w-[7rem] text-gray-800" x-text="row.department"></td>
                                <td class="py-3.5 px-2.5">
                                    <span class="inline-flex items-center gap-1.5 pl-2 border-l-2" :class="levelBars[row.risk]">
                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[11px] font-bold" :class="levelClasses[row.risk]">
                                            <span class="w-1.5 h-1.5 rounded-full" :class="levelDots[row.risk]"></span><span x-text="row.risk"></span>
                                        </span>
                                    </span>
                                </td>
                                <td class="py-3.5 px-2.5">
                                    <span class="inline-flex px-1.5 py-0.5 rounded text-[11px] font-bold" :class="levelClasses[row.priority]" x-text="row.priority"></span>
                                </td>
                                <td class="py-3.5 px-2.5 min-w-[11rem] max-w-[13rem] text-xs text-gray-600">
                                    <span class="line-clamp-3" :title="row.recommendation" x-text="row.recommendation"></span>
                                </td>
                                <td class="py-3.5 px-2.5 min-w-[7.5rem] text-gray-800" x-text="row.pic"></td>
                                <td class="py-3.5 px-2.5 font-mono text-xs whitespace-nowrap" :class="row.status === 'Overdue' ? 'text-red-600 font-bold' : 'text-gray-600'" x-text="row.target"></td>
                                <td class="py-3.5 px-2.5">
                                    <span class="inline-flex items-center gap-1.5 whitespace-nowrap px-2 py-0.5 rounded-md text-[11px] font-bold" :class="statusClasses[row.status]">
                                        <span class="w-1.5 h-1.5 rounded-full" :class="statusDots[row.status]"></span><span x-text="row.status"></span>
                                    </span>
                                </td>
                                <td class="py-3.5 px-2.5 text-right whitespace-nowrap">
                                    <a :href="row.url" class="inline-flex px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen hover:text-citilinkDarkGreen text-gray-700 text-xs font-semibold rounded-lg transition">Detail</a>
                                    @include('partials.admin-row-actions', ['label' => 'row.code'])
                                </td>
                            </tr>
                        </template>
                        <template x-if="filtered.length === 0">
                            <tr>
                                <td colspan="10" class="py-14 text-center text-gray-400 text-sm">
                                    <i class="fa-regular fa-lightbulb text-2xl mb-2 block"></i>
                                    <span x-text="rows.length ? 'Tidak ada rekomendasi yang cocok dengan filter.' : @js('Belum ada rekomendasi. Rekomendasi dibuat otomatis saat temuan (DTS) disetujui'.(auth()->user()->can('manage-data') ? ', atau klik New Recommendation.' : '.'))"></span>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <x-table-pager label="rekomendasi" />
        </div>
    </div>

    <script>
        window.recommendationTable = function (config) {
            return {
                rows: config.rows,
                search: '',
                status: 'All',
                priority: 'All',
                pager: amsPager(),
                statusClasses: @js($statusClasses),
                statusDots: @js($statusDots),
                levelClasses: @js($levelClasses),
                levelBars: @js($levelBars),
                levelDots: @js($levelDots),

                get filtered() {
                    const q = this.search.trim().toLowerCase();

                    return this.rows.filter(row =>
                        (this.status === 'All' || row.status === this.status) &&
                        (this.priority === 'All' || row.priority === this.priority) &&
                        (!q || [row.code, row.finding_code, row.finding, row.department, row.recommendation, row.pic]
                            .some(value => (value || '').toLowerCase().includes(q)))
                    );
                },
            };
        };
    </script>
</x-app-layout>
