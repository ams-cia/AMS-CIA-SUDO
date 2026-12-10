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
        // Garis kiri baris mengikuti status
        $barClasses = ['Not Started' => 'border-l-gray-300', 'In Progress' => 'border-l-blue-400', 'Completed' => 'border-l-green-400', 'Penyelia Reviewed' => 'border-l-teal-400', 'Reviewed' => 'border-l-emerald-500', 'Signed' => 'border-l-citilinkDarkGreen'];
        $dotClasses = ['Not Started' => 'bg-gray-400', 'In Progress' => 'bg-blue-600', 'Completed' => 'bg-green-600', 'Penyelia Reviewed' => 'bg-teal-600', 'Reviewed' => 'bg-citilinkDarkGreen', 'Signed' => 'bg-white'];
    @endphp

    <x-feature-banner
        badge="FIELDWORK & REVIEW"
        icon="fa-solid fa-list-check"
        title="Audit Program"
        description="Prosedur audit, pengujian, dan dokumentasi hasil per engagement — setiap prosedur memiliki kertas kerja (KKP) dan ditinjau sebelum dinyatakan selesai."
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

    @php
        $mineCount = collect($rows)->where('mine', true)->count();
        $actionCount = collect($rows)->where('mine', true)->whereNotNull('action')->count();
        $years = collect($rows)->pluck('year')->filter()->unique()->sortDesc()->values();
        $reviewCount = $counts['Completed'] + $counts['Penyelia Reviewed'];
    @endphp

    <div x-data="procedureTable(@js(['rows' => $rows, 'engagement' => $selectedEngagement]))" class="space-y-6">
        {{-- Ringkasan: klik kartu untuk menyaring tabel --}}
        <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-4" data-ap-stats>
            @foreach ([
                ['Total Prosedur', $total, 'text-citilinkDarkGreen', 'border-t-citilinkDarkGreen', 'All', 'fa-list-check'],
                ['Belum Dimulai', $counts['Not Started'], 'text-gray-600', 'border-t-gray-400', 'Not Started', 'fa-hourglass-start'],
                ['Sedang Berjalan', $counts['In Progress'], 'text-blue-600', 'border-t-blue-500', 'In Progress', 'fa-person-running'],
                ['Selesai / Reviewed', $done, 'text-emerald-600', 'border-t-emerald-500', 'Done', 'fa-circle-check'],
            ] as [$label, $value, $text, $border, $filter, $icon])
                <button type="button" @click="status = '{{ $filter }}'"
                    class="text-left bg-white rounded-xl shadow-sm border border-gray-100 border-t-4 {{ $border }} p-4 hover:shadow-md transition"
                    :class="status === '{{ $filter }}' && 'ring-2 ring-citilinkGreen'">
                    <p class="text-3xl font-black {{ $text }}">{{ $value }}</p>
                    <p class="mt-1 text-[11px] font-bold uppercase tracking-wider text-gray-500"><i class="fa-solid {{ $icon }} mr-1"></i> {{ $label }}</p>
                    @if ($filter === 'Done' && $reviewCount)
                        <p class="mt-0.5 text-[10px] text-gray-400">{{ $reviewCount }} masih dalam review</p>
                    @endif
                </button>
            @endforeach
            {{-- Ringkasan saja (bukan filter): seluruh Audit Program tetap tampil, milik user di urutan teratas --}}
            <div data-ap-mine-card
                class="col-span-2 md:col-span-1 bg-gradient-to-br from-citilinkDarkGreen to-emerald-700 rounded-xl shadow-sm p-4 text-white">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-100"><i class="fa-solid fa-user-check mr-1"></i> Audit Program Saya</p>
                        <p class="mt-1 text-3xl font-black">{{ $mineCount }}</p>
                    </div>
                    @if ($actionCount)
                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-amber-400 text-amber-950 font-bold text-[10px]"><i class="fa-solid fa-bell"></i> {{ $actionCount }} perlu tindakan</span>
                    @endif
                </div>
                <p class="mt-2 text-[10px] font-bold uppercase tracking-wider text-emerald-100">Penyelesaian Prosedur</p>
                <div class="mt-1 flex items-center gap-2">
                    <div class="flex-1 h-1.5 rounded-full bg-white/20 overflow-hidden">
                        <div class="h-full rounded-full bg-citilinkGreen" style="width: {{ $completion }}%"></div>
                    </div>
                    <span class="text-xs font-black">{{ $completion }}%</span>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            {{-- Panel filter --}}
            <div class="p-4 border-b border-gray-100 bg-gray-50 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="font-bold text-gray-700 text-sm"><i class="fa-solid fa-list-check mr-2 text-citilinkDarkGreen"></i> Daftar Audit Program</h3>
                    <span class="text-xs text-gray-500">Menampilkan <strong class="text-gray-700" x-text="filtered.length">{{ $total }}</strong> dari {{ $total }} prosedur</span>
                </div>
                <div class="flex flex-col lg:flex-row gap-3">
                    <div class="relative flex-1">
                        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                        <input type="search" x-model="search" placeholder="Cari judul audit, auditor, prosedur, SPT..." aria-label="Cari Audit Program"
                            class="w-full pl-8 border border-gray-200 rounded-lg text-xs py-2 focus:ring-1 focus:ring-citilinkGreen focus:border-citilinkGreen">
                    </div>
                    <select x-model="engagement" aria-label="Filter engagement" title="Filter engagement"
                        class="lg:w-44 border border-gray-200 rounded-lg text-xs py-2 pl-3 pr-8 focus:ring-1 focus:ring-citilinkGreen focus:border-citilinkGreen">
                        <option value="">Semua Engagement</option>
                        @foreach ($engagements as $engagement)
                            <option value="{{ $engagement->id }}">{{ $engagement->engagement_code }}</option>
                        @endforeach
                    </select>
                    <select x-model="year" aria-label="Filter Tahun"
                        class="lg:w-36 border border-gray-200 rounded-lg text-xs py-2 pl-3 pr-8 focus:ring-1 focus:ring-citilinkGreen focus:border-citilinkGreen">
                        <option value="">Semua Tahun</option>
                        @foreach ($years as $option)
                            <option value="{{ $option }}">Tahun {{ $option }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex flex-wrap items-center gap-1.5" role="tablist" aria-label="Filter status">
                    @foreach (['All', ...array_keys(\App\Models\AuditProcedure::STATUSES)] as $tab)
                        <button type="button" @click="status = '{{ $tab }}'" role="tab" :aria-selected="status === '{{ $tab }}'"
                            class="px-3 py-1.5 rounded-lg text-[11px] font-bold border transition"
                            :class="status === '{{ $tab }}' ? 'bg-citilinkDarkGreen text-white border-citilinkDarkGreen' : 'bg-white text-gray-600 border-gray-200 hover:border-citilinkGreen'">
                            {{ $tab === 'All' ? 'Semua' : (\App\Models\AuditProcedure::STEP_LABELS[$tab][0] ?? $tab) }}
                            <span class="ml-1 opacity-70">{{ $tab === 'All' ? $total : $counts[$tab] }}</span>
                        </button>
                    @endforeach
                    <button type="button" @click="search = ''; status = 'All'; year = ''; engagement = ''" x-show="search || status !== 'All' || year || engagement" x-cloak
                        class="px-3 py-1.5 bg-white border border-gray-200 hover:border-red-300 hover:text-red-600 text-gray-600 text-[11px] font-bold rounded-lg transition">
                        <i class="fa-solid fa-xmark mr-1"></i> Reset
                    </button>
                </div>
                @if ($mineCount)
                    <p class="text-[11px] text-gray-500"><i class="fa-solid fa-thumbtack mr-1 text-emerald-600"></i> Hanya Audit Program dari SPT yang mencantumkan nama Anda yang ditampilkan ({{ $mineCount }}), diurutkan dari tahun terbaru.</p>
                @endif
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-100/70 border-b border-gray-200 text-[11px] font-bold text-gray-600 uppercase tracking-wider">
                            <th class="py-3 px-4 whitespace-nowrap">ID Audit Program</th>
                            <th class="py-3 px-4 min-w-[16rem]">Judul Audit</th>
                            <th class="py-3 px-4">Ruang Lingkup</th>
                            <th class="py-3 px-4">Auditor</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4 whitespace-nowrap">AP Bertanda Tangan</th>
                            <th class="py-3 px-4 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-xs text-gray-700">
                        <template x-for="row in pager.slice(filtered)" :key="row.id">
                            <tr class="transition border-l-4" :class="[barClasses[row.status_key], row.mine ? 'bg-emerald-50/40 hover:bg-emerald-50' : 'hover:bg-gray-50']">
                                <td class="py-3 px-4 align-top whitespace-nowrap">
                                    <a :href="row.url" class="font-mono font-bold text-citilinkDarkGreen hover:underline" x-text="row.code"></a>
                                    <div class="mt-1 flex items-center gap-1.5">
                                        <span class="px-1.5 py-0.5 rounded bg-gray-100 text-gray-600 font-bold text-[10px]" x-show="row.year" x-text="'FY ' + row.year"></span>
                                        <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 font-mono font-bold text-[10px]" x-text="row.wp"></span>
                                    </div>
                                    <p class="mt-1 text-[10px] text-gray-500 font-mono"><i class="fa-solid fa-briefcase mr-1 text-gray-400"></i><span x-text="row.engagement || '-'"></span></p>
                                </td>
                                <td class="py-3 px-4 align-top">
                                    <p class="font-bold text-gray-900 leading-snug" x-text="row.title"></p>                                    <p class="mt-1 text-[10px] text-gray-400 font-mono" x-show="row.spt"><i class="fa-solid fa-file-signature mr-1"></i><span x-text="'SPT ' + row.spt"></span></p>
                                    <div class="mt-1.5 flex flex-wrap items-center gap-1" x-show="row.roles.length || row.action">
                                        <template x-for="role in row.roles" :key="role">
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-emerald-100 text-emerald-800 font-bold text-[10px]"><i class="fa-solid fa-user-check text-[9px]"></i> <span x-text="'Anda: ' + role"></span></span>
                                        </template>
                                        <template x-if="row.action">
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-amber-100 text-amber-800 font-bold text-[10px]"><i class="fa-solid fa-bell text-[9px]"></i> <span x-text="row.action"></span></span>
                                        </template>
                                    </div>
                                </td>
                                <td class="py-3 px-4 align-top min-w-[13rem] max-w-[20rem] text-[11px] text-gray-500">
                                    <span class="line-clamp-3" :title="row.scope" x-text="row.scope || '—'"></span>
                                </td>
                                <td class="py-3 px-4 align-top min-w-[10rem]">
                                    <p class="text-gray-800 font-semibold leading-snug" x-text="row.auditor || '—'"></p>
                                    <p class="mt-1 text-[10px] text-gray-500" x-show="row.ketua_tim"><i class="fa-solid fa-user-tie mr-1 text-gray-400"></i>Ketua Tim: <span class="font-semibold text-gray-700" x-text="row.ketua_tim"></span></p>
                                </td>
                                <td class="py-3 px-4 align-top">
                                    <span class="inline-flex items-center gap-1.5 whitespace-nowrap px-2 py-0.5 rounded-md border text-[11px] font-bold" :class="statusClasses[row.status_key]">
                                        <span class="w-1.5 h-1.5 rounded-full" :class="dotClasses[row.status_key]"></span><span x-text="row.status_label"></span>
                                    </span>
                                </td>
                                {{-- Audit Program bertanda tangan basah: diunggah Ketua Tim setelah disetujui Penanggungjawab (→ Completed) --}}
                                <td class="py-3 px-4 align-top min-w-[9.5rem] text-xs" data-ap-signed-cell>
                                    <template x-if="row.signed_url">
                                        <div>
                                            <a :href="row.signed_url" target="_blank" :title="row.signed_name" class="inline-flex items-center gap-1.5 font-semibold text-citilinkDarkGreen hover:underline whitespace-nowrap"><i class="fa-solid fa-file-signature"></i> Lihat File</a>
                                            <div class="text-[10px] text-gray-400 mt-0.5 whitespace-nowrap" x-text="row.signed_at"></div>
                                            <template x-if="row.can_upload">
                                                <form method="POST" :action="row.upload_url" enctype="multipart/form-data" class="inline">
                                                    @csrf
                                                    <label class="inline-flex items-center gap-1 text-[10px] font-semibold text-gray-500 hover:text-citilinkDarkGreen cursor-pointer whitespace-nowrap">
                                                        <i class="fa-solid fa-rotate"></i> Ganti file
                                                        <input type="file" name="signed_file" accept=".pdf,.png,.jpg,.jpeg" class="hidden" onchange="this.form.requestSubmit()">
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
                                                    <input type="file" name="signed_file" accept=".pdf,.png,.jpg,.jpeg" class="hidden" onchange="this.form.requestSubmit()">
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
                                <td class="py-3 px-4 align-top text-center whitespace-nowrap">
                                    <div class="flex items-center justify-center gap-1.5">
                                        <a :href="row.url" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen hover:bg-emerald-50 text-gray-700 text-[11px] font-semibold rounded-lg transition">
                                            <i class="fa-solid fa-eye text-citilinkDarkGreen"></i> Detail
                                        </a>
                                        {{-- Ketua Tim SPT: buka form isi Audit Program (selama belum Approved Penanggung Jawab) --}}
                                        <template x-if="row.fill_url">
                                            <a :href="row.fill_url" data-ap-fill class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-[11px] font-bold rounded-lg shadow-sm transition">
                                                <i class="fa-solid fa-pen-to-square"></i> Buat
                                            </a>
                                        </template>
                                    </div>
                                    <div class="mt-1.5 flex items-center justify-center gap-1.5">
                                        @include('partials.admin-row-actions', ['label' => 'row.code'])
                                    </div>
                                </td>
                            </tr>
                        </template>
                        <template x-if="filtered.length === 0">
                            <tr>
                                <td colspan="7" class="py-14 text-center text-gray-400 text-sm">
                                    <i class="fa-regular fa-folder-open text-2xl mb-2 block"></i>
                                    <span x-text="rows.length ? 'Tidak ada prosedur yang cocok dengan filter.' : @js($canCreate ? 'Belum ada prosedur. Klik Tambah Prosedur untuk menyusun Audit Program engagement.' : 'Belum ada prosedur. Audit Program disusun oleh Ketua Tim pada SPT engagement. Yang tampil di sini hanya dokumen dari SPT yang mencantumkan nama Anda.')"></span>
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
        // Daftar Audit Program: urutan baris dari server (Audit Program Saya lebih dulu, lalu tahun terbaru)
        window.procedureTable = function (config) {
            return {
                rows: config.rows,
                search: '',
                engagement: config.engagement || '',
                year: '',
                status: 'All',
                pager: amsPager(),
                statusClasses: @js($statusClasses),
                dotClasses: @js($dotClasses),
                barClasses: @js($barClasses),

                init() {
                    // Ganti filter → kembali ke halaman 1
                    ['search', 'engagement', 'year', 'status'].forEach((key) => this.$watch(key, () => { this.pager.page = 1; }));
                },

                get filtered() {
                    const q = this.search.trim().toLowerCase();

                    return this.rows.filter(row =>
                        (!this.engagement || row.engagement_id === this.engagement) &&
                        (!this.year || row.year === this.year) &&
                        (this.status === 'All'
                            || (this.status === 'Done' ? ['Completed', 'Penyelia Reviewed', 'Reviewed'].includes(row.status) : row.status === this.status)) &&
                        (!q || [row.code, row.engagement, row.title, row.area, row.scope, row.auditor, row.wp, row.spt, row.ketua_tim, row.status_label]
                            .some(value => (value || '').toLowerCase().includes(q)))
                    );
                },
            };
        };
    </script>
</x-app-layout>
