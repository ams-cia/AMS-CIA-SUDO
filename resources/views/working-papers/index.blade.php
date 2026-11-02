<x-app-layout>
    @php
        $statusClasses = [
            'In Progress' => 'bg-blue-50 text-blue-700 border-blue-200',
            'In Review' => 'bg-amber-50 text-amber-700 border-amber-200',
            'Reviewed' => 'bg-green-50 text-green-700 border-green-200',
        ];
        $fileClasses = [
            'XLSX' => 'text-green-700', 'XLS' => 'text-green-700', 'CSV' => 'text-green-700',
            'DOCX' => 'text-blue-700', 'DOC' => 'text-blue-700',
            'PDF' => 'text-red-600', 'PPTX' => 'text-orange-600', 'ZIP' => 'text-gray-600',
        ];
        $fileIcons = [
            'XLSX' => 'fa-file-excel', 'XLS' => 'fa-file-excel', 'CSV' => 'fa-file-csv',
            'DOCX' => 'fa-file-word', 'DOC' => 'fa-file-word',
            'PDF' => 'fa-file-pdf', 'PPTX' => 'fa-file-powerpoint', 'ZIP' => 'fa-file-zipper',
        ];
    @endphp

    <x-feature-banner
        badge="FIELDWORK & REVIEW"
        icon="fa-regular fa-folder-open"
        title="Kertas Kerja Pemeriksaan"
        description="Dokumentasi pelaksanaan dan bukti pengujian audit dalam format KKP DA-005KKP."
    >
        @if ($canCreate)
            <x-slot name="actions">
                <a href="{{ route('working-papers.create', array_filter(['engagement' => $selectedEngagement])) }}" class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                    <i class="fa-solid fa-plus"></i> Buat KKP Baru
                </a>
            </x-slot>
        @endif
    </x-feature-banner>

    @if ($createBlocked && ! $canCreate)
        <div class="mb-6 bg-amber-50 text-amber-800 p-4 rounded-lg border border-amber-200 text-sm flex items-center gap-2">
            <i class="fa-solid fa-hourglass-half text-amber-600"></i> KKP dapat dibuat setelah Audit Program engagement Anda disetujui (seluruh prosedur berstatus Reviewed).
        </div>
    @endif

    @if (session('status'))
        <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2 text-sm">
            <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
        </div>
    @endif
    @if (session('error'))
        <div class="mb-6 bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 font-medium flex items-center gap-2 text-sm">
            <i class="fa-solid fa-circle-exclamation"></i> {{ session('error') }}
        </div>
    @endif

    <div x-data="workingPaperTable(@js(['rows' => $rows, 'engagement' => $selectedEngagement]))" class="space-y-5">
        <!-- KPI -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            @foreach ([
                ['Total KKP', $total, 'text-citilinkDarkGreen', 'border-t-citilinkDarkGreen', 'All'],
                ['Reviewed', $counts['Reviewed'], 'text-green-600', 'border-t-green-600', 'Reviewed'],
                ['In Review', $counts['In Review'], 'text-amber-500', 'border-t-amber-500', 'In Review'],
                ['In Progress', $counts['In Progress'], 'text-blue-600', 'border-t-blue-600', 'In Progress'],
            ] as [$label, $value, $text, $border, $filter])
                <button type="button" @click="status = '{{ $filter }}'"
                    class="text-left bg-white rounded-xl border border-gray-200 border-t-4 {{ $border }} shadow-sm px-5 py-4 hover:shadow-md transition"
                    :class="status === '{{ $filter }}' ? 'ring-2 ring-citilinkGreen/50' : ''">
                    <p class="text-3xl font-black {{ $text }}">{{ $value }}</p>
                    <p class="text-xs text-gray-500 mt-1">{{ $label }}</p>
                </button>
            @endforeach
        </div>

        <!-- Filter -->
        <div class="flex flex-wrap items-center gap-2">
            <div class="relative flex-1 min-w-[14rem]">
                <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                <input type="search" x-model="search" placeholder="Cari judul, area, penyusun..."
                    class="w-full pl-9 pr-3 py-2 bg-white border border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen">
            </div>
            <select x-model="engagement" class="w-48 border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen" title="Filter engagement">
                <option value="">All</option>
                @foreach ($engagements as $engagement)
                    <option value="{{ $engagement->id }}">{{ $engagement->engagement_code }}</option>
                @endforeach
            </select>
            @foreach (['All', ...array_keys(\App\Models\WorkingPaper::STATUSES)] as $tab)
                <button type="button" @click="status = '{{ $tab }}'"
                    class="px-3.5 py-2 rounded-lg text-sm font-semibold border transition"
                    :class="status === '{{ $tab }}' ? 'bg-citilinkDarkGreen text-white border-citilinkDarkGreen' : 'bg-white text-gray-600 border-gray-200 hover:border-citilinkGreen'">{{ $tab }}</button>
            @endforeach
        </div>

        <!-- Tabel kertas kerja -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-[13px]">
                    <thead class="bg-gray-50 border-b border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                        <tr>
                            <th class="py-3 px-3 whitespace-nowrap">ID KKP</th>
                            <th class="py-3 px-3">Judul Kertas Kerja</th>
                            <th class="py-3 px-3">Area</th>
                            <th class="py-3 px-3">Disusun Oleh</th>
                            <th class="py-3 px-3">Direview Oleh</th>
                            <th class="py-3 px-3 whitespace-nowrap">Tgl Penyusunan</th>
                            <th class="py-3 px-3">File</th>
                            <th class="py-3 px-3">Status</th>
                            <th class="py-3 px-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="row in pager.slice(filtered)" :key="row.id">
                            <tr class="hover:bg-gray-50/80 transition">
                                <td class="py-3.5 px-3 font-mono text-xs font-bold text-citilinkDarkGreen whitespace-nowrap" x-text="row.code"></td>
                                <td class="py-3.5 px-3 min-w-[14rem]">
                                    <p class="font-semibold text-gray-900 leading-snug" x-text="row.title"></p>
                                    <p class="text-[11px] text-emerald-700 font-semibold" x-show="row.more_titles" x-text="'+ ' + row.more_titles + ' judul KKP lainnya'"></p>
                                    <p class="font-mono text-[11px] text-gray-400 mt-0.5" x-text="row.engagement"></p>
                                </td>
                                <td class="py-3.5 px-3">
                                    <span class="inline-block max-w-[10rem] px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[11px] font-medium leading-snug" x-text="row.area"></span>
                                </td>
                                <td class="py-3.5 px-3 min-w-[8rem]">
                                    <p class="text-gray-800" x-text="row.preparer"></p>
                                    <p class="text-[11px] text-gray-400" x-show="row.creator_role" x-text="row.creator_role"></p>
                                </td>
                                <td class="py-3.5 px-3 min-w-[8rem]" :class="row.reviewer ? 'text-gray-800' : 'text-gray-400'" x-text="row.reviewer || '—'"></td>
                                <td class="py-3.5 px-3 font-mono text-xs text-gray-600 whitespace-nowrap" x-text="row.date"></td>
                                <td class="py-3.5 px-3 whitespace-nowrap">
                                    <template x-if="row.file">
                                        <span class="inline-flex items-center gap-1.5 text-xs font-bold" :class="fileClasses[row.file] || 'text-gray-600'">
                                            <i class="fa-regular text-sm" :class="fileIcons[row.file] || 'fa-file'"></i><span x-text="row.file + (row.more_files ? ' +' + row.more_files : '')"></span>
                                        </span>
                                    </template>
                                    <template x-if="!row.file"><span class="text-gray-400">—</span></template>
                                </td>
                                <td class="py-3.5 px-3">
                                    <span class="inline-flex whitespace-nowrap px-2 py-0.5 rounded-md border text-[11px] font-bold" :class="statusClasses[row.status]" x-text="row.status"></span>
                                </td>
                                <td class="py-3.5 px-3 text-right whitespace-nowrap">
                                    <a :href="row.url" class="inline-flex px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen hover:text-citilinkDarkGreen text-gray-700 text-xs font-semibold rounded-lg transition">Buka</a>
                                    @include('partials.admin-row-actions', ['label' => 'row.code'])
                                </td>
                            </tr>
                        </template>
                        <template x-if="filtered.length === 0">
                            <tr>
                                <td colspan="9" class="py-14 text-center text-gray-400 text-sm">
                                    <i class="fa-regular fa-folder-open text-2xl mb-2 block"></i>
                                    <span x-text="rows.length ? 'Tidak ada kertas kerja yang cocok dengan filter.' : @js($canCreate ?'Belum ada kertas kerja. Klik Buat KKP Baru untuk menyusun KKP.' : 'Belum ada kertas kerja.')"></span>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <x-table-pager label="kertas kerja" />
        </div>
    </div>

    <script>
        window.workingPaperTable = function (config) {
            return {
                rows: config.rows,
                search: '',
                engagement: config.engagement || '',
                status: 'All',
                pager: amsPager(),
                statusClasses: @js($statusClasses),
                fileClasses: @js($fileClasses),
                fileIcons: @js($fileIcons),

                get filtered() {
                    const q = this.search.trim().toLowerCase();

                    return this.rows.filter(row =>
                        (!this.engagement || row.engagement_id === this.engagement) &&
                        (this.status === 'All' || row.status === this.status) &&
                        (!q || [row.code, row.title, row.engagement, row.area, row.preparer, row.reviewer]
                            .some(value => (value || '').toLowerCase().includes(q)))
                    );
                },
            };
        };
    </script>
</x-app-layout>
