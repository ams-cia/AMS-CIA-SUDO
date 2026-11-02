<x-app-layout>
    @php
        $statusClasses = [
            'Not Started' => 'bg-gray-100 text-gray-600 border-gray-200',
            'In Progress' => 'bg-blue-50 text-blue-700 border-blue-200',
            'Completed' => 'bg-green-50 text-green-700 border-green-200',
            'Penyelia Reviewed' => 'bg-teal-50 text-teal-700 border-teal-200',
            'Signed' => 'bg-citilinkDarkGreen text-white border-citilinkDarkGreen',
            'Reviewed' => 'bg-emerald-100 text-citilinkDarkGreen border-emerald-300',
        ];
        $dotClasses = ['Not Started' => 'bg-gray-400', 'In Progress' => 'bg-blue-600', 'Completed' => 'bg-green-600', 'Penyelia Reviewed' => 'bg-teal-600', 'Reviewed' => 'bg-citilinkDarkGreen', 'Signed' => 'bg-white'];
    @endphp

    <x-feature-banner
        badge="FIELDWORK & REVIEW"
        icon="fa-solid fa-list-check"
        title="Audit Program"
        description="Prosedur audit, pengujian, dan dokumentasi hasil per engagement — setiap prosedur memiliki kertas kerja (KKP) dan direviu sebelum dinyatakan selesai."
    >
        @if ($canCreate)
            <x-slot name="actions">
                <a href="{{ route('audit-programs.create', array_filter(['engagement' => $selectedEngagement])) }}" class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                    <i class="fa-solid fa-plus"></i> Tambah Prosedur
                </a>
            </x-slot>
        @endif
    </x-feature-banner>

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

    <div x-data="procedureTable(@js(['rows' => $rows, 'engagement' => $selectedEngagement]))" class="space-y-5">
        <!-- KPI -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            @foreach ([
                ['Total Prosedur', $total, 'text-citilinkDarkGreen', 'border-t-citilinkDarkGreen', 'All'],
                ['Selesai / Reviewed', $done, 'text-green-600', 'border-t-green-600', 'Done'],
                ['Sedang Berjalan', $counts['In Progress'], 'text-blue-600', 'border-t-blue-600', 'In Progress'],
                ['Belum Dimulai', $counts['Not Started'], 'text-gray-400', 'border-t-gray-400', 'Not Started'],
            ] as [$label, $value, $text, $border, $filter])
                <button type="button" @click="status = '{{ $filter }}'"
                    class="text-left bg-white rounded-xl border border-gray-200 border-t-4 {{ $border }} shadow-sm px-5 py-4 hover:shadow-md transition"
                    :class="status === '{{ $filter }}' ? 'ring-2 ring-citilinkGreen/50' : ''">
                    <p class="text-3xl font-black {{ $text }}">{{ $value }}</p>
                    <p class="text-xs text-gray-500 mt-1">{{ $label }}</p>
                </button>
            @endforeach
        </div>

        <!-- Penyelesaian -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm px-5 py-4 flex items-center gap-4">
            <span class="text-xs font-bold text-gray-700 whitespace-nowrap">Penyelesaian Prosedur</span>
            <div class="flex-1 h-2.5 bg-gray-100 rounded-full overflow-hidden">
                <div class="h-full bg-citilinkDarkGreen rounded-full" style="width: {{ $completion }}%"></div>
            </div>
            <span class="text-lg font-black text-gray-900">{{ $completion }}%</span>
        </div>

        <!-- Filter -->
        <div class="flex flex-wrap items-center gap-2">
            <div class="relative flex-1 min-w-[14rem]">
                <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                <input type="search" x-model="search" placeholder="Cari judul audit, auditor, prosedur..."
                    class="w-full pl-9 pr-3 py-2 bg-white border border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen">
            </div>
            <select x-model="engagement" class="w-48 border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen" title="Filter engagement">
                <option value="">All</option>
                @foreach ($engagements as $engagement)
                    <option value="{{ $engagement->id }}">{{ $engagement->engagement_code }}</option>
                @endforeach
            </select>
            @foreach (['All', ...array_keys(\App\Models\AuditProcedure::STATUSES)] as $tab)
                <button type="button" @click="status = '{{ $tab }}'"
                    class="px-3.5 py-2 rounded-lg text-sm font-semibold border transition"
                    :class="status === '{{ $tab }}' ? 'bg-citilinkDarkGreen text-white border-citilinkDarkGreen' : 'bg-white text-gray-600 border-gray-200 hover:border-citilinkGreen'">{{ \App\Models\AuditProcedure::STEP_LABELS[$tab][0] ?? $tab }}</button>
            @endforeach
        </div>

        <!-- Tabel prosedur -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-[13px]">
                    <thead class="bg-gray-50 border-b border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                        <tr>
                            <th class="py-3 px-2.5 whitespace-nowrap">ID Prosedur</th>
                            <th class="py-3 px-2.5">Engagement</th>
                            <th class="py-3 px-2.5">KKP</th>
                            <th class="py-3 px-2.5">Judul Audit</th>
                            <th class="py-3 px-2.5">Ruang Lingkup</th>
                            <th class="py-3 px-2.5">Auditor</th>
                            <th class="py-3 px-2.5">Status</th>
                            <th class="py-3 px-2.5 whitespace-nowrap">AP Bertanda Tangan</th>
                            <th class="py-3 px-2.5"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="row in pager.slice(filtered)" :key="row.id">
                            <tr class="hover:bg-gray-50/80 transition">
                                <td class="py-3 px-2.5 font-mono text-xs font-bold text-citilinkDarkGreen whitespace-nowrap" x-text="row.code"></td>
                                <td class="py-3 px-2.5 font-mono text-xs text-gray-500 whitespace-nowrap" x-text="row.engagement"></td>
                                <td class="py-3 px-2.5 font-mono text-xs font-bold text-green-700 whitespace-nowrap" x-text="row.wp"></td>
                                <td class="py-3 px-2.5 min-w-[9.5rem] font-semibold text-gray-900" x-text="row.area"></td>
                                <td class="py-3 px-2.5 min-w-[13rem] max-w-[20rem] text-xs text-gray-500">
                                    <span class="line-clamp-3" :title="row.scope" x-text="row.scope || '—'"></span>
                                </td>
                                <td class="py-3 px-2.5 min-w-[8rem] text-gray-800" x-text="row.auditor"></td>
                                <td class="py-3 px-2.5">
                                    <span class="inline-flex items-center gap-1.5 whitespace-nowrap px-2 py-0.5 rounded-md border text-[11px] font-bold" :class="statusClasses[row.status_key]">
                                        <span class="w-1.5 h-1.5 rounded-full" :class="dotClasses[row.status_key]"></span><span x-text="row.status_label"></span>
                                    </span>
                                </td>
                                {{-- Audit Program bertanda tangan basah: diunggah Ketua Tim setelah disetujui Penanggungjawab (→ Completed) --}}
                                <td class="py-3 px-2.5 min-w-[9.5rem] text-xs" data-ap-signed-cell>
                                    <template x-if="row.signed_url">
                                        <div>
                                            <a :href="row.signed_url" target="_blank" :title="row.signed_name" class="inline-flex items-center gap-1.5 font-semibold text-citilinkDarkGreen hover:underline whitespace-nowrap"><i class="fa-solid fa-file-signature"></i> Lihat File</a>
                                            <div class="text-[10px] text-gray-400 mt-0.5 whitespace-nowrap" x-text="row.signed_at"></div>
                                            <template x-if="row.can_upload">
                                                <form method="POST" :action="row.upload_url" enctype="multipart/form-data" class="inline">
                                                    @csrf
                                                    <label class="inline-flex items-center gap-1 text-[10px] font-semibold text-gray-500 hover:text-citilinkDarkGreen cursor-pointer whitespace-nowrap">
                                                        <i class="fa-solid fa-rotate"></i> Ganti file
                                                        <input type="file" name="signed_file" accept=".pdf,.png,.jpg,.jpeg" class="hidden" onchange="this.form.submit()">
                                                    </label>
                                                </form>
                                            </template>
                                        </div>
                                    </template>
                                    <template x-if="!row.signed_url && row.can_upload">
                                        <div>
                                            <form method="POST" :action="row.upload_url" enctype="multipart/form-data" class="inline">
                                                @csrf
                                                <label class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white font-bold rounded-lg text-[11px] cursor-pointer whitespace-nowrap transition">
                                                    <i class="fa-solid fa-upload"></i> Upload AP TTD
                                                    <input type="file" name="signed_file" accept=".pdf,.png,.jpg,.jpeg" class="hidden" onchange="this.form.submit()">
                                                </label>
                                            </form>
                                            <div class="text-[10px] text-gray-400 mt-1 whitespace-nowrap">PDF / PNG / JPG, maks. 10 MB</div>
                                        </div>
                                    </template>
                                    <template x-if="!row.signed_url && !row.can_upload">
                                        <span :class="row.approved ? 'text-amber-700 whitespace-nowrap' : 'text-gray-400'">
                                            <template x-if="row.approved"><span><i class="fa-solid fa-hourglass-half"></i> Belum diunggah</span></template>
                                            <template x-if="!row.approved"><span>—</span></template>
                                        </span>
                                    </template>
                                </td>
                                <td class="py-3 px-2.5 text-right whitespace-nowrap">
                                    <a :href="row.url" class="inline-flex px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen hover:text-citilinkDarkGreen text-gray-700 text-xs font-semibold rounded-lg transition">Detail</a>
                                    @include('partials.admin-row-actions', ['label' => 'row.code'])
                                </td>
                            </tr>
                        </template>
                        <template x-if="filtered.length === 0">
                            <tr>
                                <td colspan="9" class="py-14 text-center text-gray-400 text-sm">
                                    <i class="fa-regular fa-folder-open text-2xl mb-2 block"></i>
                                    <span x-text="rows.length ? 'Tidak ada prosedur yang cocok dengan filter.' : @js($canCreate ? 'Belum ada prosedur. Klik Tambah Prosedur untuk menyusun Audit Program engagement.' : 'Belum ada prosedur. Audit Program disusun oleh Ketua Tim pada SPT engagement.')"></span>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <x-table-pager label="prosedur" />
        </div>
    </div>

    <script>
        window.procedureTable = function (config) {
            return {
                rows: config.rows,
                search: '',
                engagement: config.engagement || '',
                status: 'All',
                pager: amsPager(),
                statusClasses: @js($statusClasses),
                dotClasses: @js($dotClasses),

                get filtered() {
                    const q = this.search.trim().toLowerCase();

                    return this.rows.filter(row =>
                        (!this.engagement || row.engagement_id === this.engagement) &&
                        (this.status === 'All'
                            || (this.status === 'Done' ? ['Completed', 'Penyelia Reviewed', 'Reviewed'].includes(row.status) : row.status === this.status)) &&
                        (!q || [row.code, row.engagement, row.area, row.scope, row.auditor, row.wp]
                            .some(value => (value || '').toLowerCase().includes(q)))
                    );
                },
            };
        };
    </script>
</x-app-layout>
