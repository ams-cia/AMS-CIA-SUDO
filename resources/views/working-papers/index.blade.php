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
        @elseif ($allKkpCreated)
            {{-- Seluruh engagement tim sudah memiliki KKP (satu KKP per engagement) --}}
            <x-slot name="actions">
                <span data-create-locked aria-disabled="true" title="KKP untuk engagement Anda sudah dibuat. Tambahkan Judul KKP baru melalui Isi / Edit KKP tersebut."
                    class="px-4 py-2.5 bg-white/15 text-white/70 text-xs font-black rounded-xl border border-white/20 flex items-center gap-2 cursor-not-allowed">
                    <i class="fa-solid fa-lock"></i> Buat KKP Baru
                </span>
            </x-slot>
        @endif
    </x-feature-banner>

    {{-- Ketua Tim / Penyelia / Penanggungjawab: Audit Program Completed tetapi KKP belum dibuat --}}
    {{-- Banyak engagement: 3 teratas (paling lama menunggu) selalu tampil, sisanya lewat "Lihat semua" --}}
    @if ($followUps->isNotEmpty())
        @php $followUpPreview = 3; @endphp
        <div x-data="{ open: false }" class="mb-6 bg-emerald-50/70 rounded-xl border border-emerald-200 border-l-4 border-l-citilinkDarkGreen text-sm overflow-hidden" data-kkp-follow-up>
            <div class="flex flex-wrap items-center justify-between gap-2 px-4 pt-3 pb-2">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="w-8 h-8 rounded-lg bg-citilinkDarkGreen text-white flex items-center justify-center shrink-0"><i class="fa-solid fa-user-clock text-xs"></i></span>
                    <div class="min-w-0">
                        <p class="font-bold text-emerald-950 leading-tight">Follow up Anggota Tim untuk membuat KKP
                            <span class="ml-1 inline-flex items-center px-2 py-0.5 rounded-full bg-citilinkDarkGreen text-white text-[10px] font-black align-middle">{{ $followUps->count() }}</span>
                        </p>
                        <p class="text-[11px] text-emerald-800">Audit Program sudah Completed, tetapi KKP belum dibuat. Diurutkan dari yang paling lama menunggu.</p>
                    </div>
                </div>
                @if ($followUps->count() > $followUpPreview)
                    <button type="button" @click="open = !open" class="px-3 py-1.5 bg-white border border-emerald-200 hover:border-citilinkDarkGreen text-citilinkDarkGreen text-xs font-bold rounded-lg inline-flex items-center gap-1.5">
                        <span x-text="open ? 'Sembunyikan' : @js('Lihat semua ('.$followUps->count().')')"></span>
                        <i class="fa-solid fa-chevron-down text-[10px] transition" :class="open && 'rotate-180'"></i>
                    </button>
                @endif
            </div>

            <div class="px-4 pb-3">
                <div class="bg-white rounded-lg border border-emerald-100 divide-y divide-emerald-50" :class="open && 'max-h-80 overflow-y-auto'">
                    @foreach ($followUps as $row)
                        @php $engagement = $row['engagement']; $days = $row['waiting_days']; @endphp
                        <div class="grid grid-cols-1 md:grid-cols-[8rem_minmax(0,1fr)_minmax(0,14rem)_8.5rem] gap-x-4 gap-y-0.5 px-3 py-2 text-xs items-center"
                            @if ($loop->index >= $followUpPreview) x-show="open" x-cloak @endif data-follow-up-row>
                            <a href="{{ route('audit-engagements.show', $engagement) }}" class="font-mono font-bold text-citilinkDarkGreen hover:underline">{{ $engagement->engagement_code }}</a>
                            <span class="text-gray-800 truncate" title="{{ $engagement->title }}">{{ $engagement->title }}</span>
                            <span class="text-gray-600 truncate" title="{{ $engagement->spt->anggotaTim->pluck('name')->implode(', ') }}">
                                <i class="fa-solid fa-users text-gray-400 mr-1"></i>{{ $engagement->spt->anggotaTim->pluck('name')->implode(', ') ?: '-' }}
                            </span>
                            <span class="md:text-right">
                                @if ($days === null)
                                    <span class="text-gray-400">-</span>
                                @elseif ($days === 0)
                                    <span class="inline-flex px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold text-[10px]">Completed hari ini</span>
                                @else
                                    <span class="inline-flex px-2 py-0.5 rounded-full font-bold text-[10px] {{ $days > 7 ? 'bg-red-50 text-red-700 border border-red-200' : 'bg-amber-50 text-amber-800 border border-amber-200' }}"
                                        title="AP Completed {{ $row['completed_at']->locale('id')->translatedFormat('d M Y') }}">Menunggu {{ $days }} hari</span>
                                @endif
                            </span>
                        </div>
                    @endforeach
                </div>
                @if ($followUps->count() > $followUpPreview)
                    <p x-show="!open" class="mt-1.5 text-[11px] text-emerald-800">+ {{ $followUps->count() - $followUpPreview }} Audit Program lainnya</p>
                @endif
            </div>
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

    @php
        $rowsCollection = collect($rows);
        $mineCount = $rowsCollection->where('mine', true)->count();
        $actionCount = $rowsCollection->where('mine', true)->whereNotNull('action')->count();
        $years = $rowsCollection->pluck('year')->filter()->unique()->sortDesc()->values();
        $sectionTotal = $rowsCollection->sum('kkp_titles');
        $sectionApproved = $rowsCollection->sum(fn ($row) => $row['sections']['approved']);
        $sectionRate = $sectionTotal ? (int) round($sectionApproved / $sectionTotal * 100) : 0;
        // Garis kiri baris mengikuti status
        $barClasses = ['In Progress' => 'border-l-blue-400', 'In Review' => 'border-l-amber-400', 'Reviewed' => 'border-l-emerald-500'];
    @endphp

    <div x-data="workingPaperTable(@js(['rows' => $rows, 'engagement' => $selectedEngagement]))" class="space-y-6">
        {{-- Ringkasan: klik kartu untuk menyaring tabel --}}
        <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-4" data-kkp-stats>
            @foreach ([
                ['Total KKP', $total, 'text-citilinkDarkGreen', 'border-t-citilinkDarkGreen', 'All', 'fa-folder-open', null],
                ['In Progress', $counts['In Progress'], 'text-blue-600', 'border-t-blue-500', 'In Progress', 'fa-pen-to-square', 'sedang disusun'],
                ['In Review', $counts['In Review'], 'text-amber-600', 'border-t-amber-500', 'In Review', 'fa-hourglass-half', 'menunggu ditinjau Ketua Tim'],
                ['Reviewed', $counts['Reviewed'], 'text-emerald-600', 'border-t-emerald-500', 'Reviewed', 'fa-circle-check', 'telah ditinjau'],
            ] as [$label, $value, $text, $border, $filter, $icon, $hint])
                <button type="button" @click="status = '{{ $filter }}'"
                    class="text-left bg-white rounded-xl shadow-sm border border-gray-100 border-t-4 {{ $border }} p-4 hover:shadow-md transition"
                    :class="status === '{{ $filter }}' && 'ring-2 ring-citilinkGreen'">
                    <p class="text-3xl font-black {{ $text }}">{{ $value }}</p>
                    <p class="mt-1 text-[11px] font-bold uppercase tracking-wider text-gray-500"><i class="fa-solid {{ $icon }} mr-1"></i> {{ $label }}</p>
                    @if ($hint)
                        <p class="mt-0.5 text-[10px] text-gray-400">{{ $hint }}</p>
                    @endif
                </button>
            @endforeach
            {{-- Ringkasan saja (bukan filter): seluruh KKP tetap tampil, milik user di urutan teratas --}}
            <div data-kkp-mine-card class="col-span-2 md:col-span-1 bg-gradient-to-br from-citilinkDarkGreen to-emerald-700 rounded-xl shadow-sm p-4 text-white">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-100"><i class="fa-solid fa-user-check mr-1"></i> KKP Saya</p>
                        <p class="mt-1 text-3xl font-black">{{ $mineCount }}</p>
                    </div>
                    @if ($actionCount)
                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-amber-400 text-amber-950 font-bold text-[10px]"><i class="fa-solid fa-bell"></i> {{ $actionCount }} perlu tindakan</span>
                    @endif
                </div>
                <p class="mt-2 text-[10px] font-bold uppercase tracking-wider text-emerald-100">Judul KKP Disetujui</p>
                <div class="mt-1 flex items-center gap-2">
                    <div class="flex-1 h-1.5 rounded-full bg-white/20 overflow-hidden">
                        <div class="h-full rounded-full bg-citilinkGreen" style="width: {{ $sectionRate }}%"></div>
                    </div>
                    <span class="text-xs font-black">{{ $sectionApproved }}/{{ $sectionTotal }}</span>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            {{-- Panel filter --}}
            <div class="p-4 border-b border-gray-100 bg-gray-50 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="font-bold text-gray-700 text-sm"><i class="fa-regular fa-folder-open mr-2 text-citilinkDarkGreen"></i> Daftar Kertas Kerja Pemeriksaan</h3>
                    <span class="text-xs text-gray-500">Menampilkan <strong class="text-gray-700" x-text="filtered.length">{{ $total }}</strong> dari {{ $total }} KKP</span>
                </div>
                <div class="flex flex-col lg:flex-row gap-3">
                    <div class="relative flex-1">
                        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                        <input type="search" x-model="search" placeholder="Cari judul, area, penyusun..." aria-label="Cari KKP"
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
                    @foreach (['All', ...array_keys(\App\Models\WorkingPaper::STATUSES)] as $tab)
                        <button type="button" @click="status = '{{ $tab }}'" role="tab" :aria-selected="status === '{{ $tab }}'"
                            class="px-3 py-1.5 rounded-lg text-[11px] font-bold border transition"
                            :class="status === '{{ $tab }}' ? 'bg-citilinkDarkGreen text-white border-citilinkDarkGreen' : 'bg-white text-gray-600 border-gray-200 hover:border-citilinkGreen'">
                            {{ $tab === 'All' ? 'Semua' : $tab }} <span class="ml-1 opacity-70">{{ $tab === 'All' ? $total : $counts[$tab] }}</span>
                        </button>
                    @endforeach
                    <button type="button" @click="search = ''; status = 'All'; year = ''; engagement = ''" x-show="search || status !== 'All' || year || engagement" x-cloak
                        class="px-3 py-1.5 bg-white border border-gray-200 hover:border-red-300 hover:text-red-600 text-gray-600 text-[11px] font-bold rounded-lg transition">
                        <i class="fa-solid fa-xmark mr-1"></i> Reset
                    </button>
                </div>
                @if ($mineCount)
                    <p class="text-[11px] text-gray-500"><i class="fa-solid fa-thumbtack mr-1 text-emerald-600"></i> Hanya KKP dari SPT yang mencantumkan nama Anda yang ditampilkan ({{ $mineCount }}), diurutkan dari tahun terbaru.</p>
                @endif
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-100/70 border-b border-gray-200 text-[11px] font-bold text-gray-600 uppercase tracking-wider">
                            <th class="py-3 px-4 whitespace-nowrap">ID KKP</th>
                            <th class="py-3 px-4 min-w-[16rem]">Judul Kertas Kerja</th>
                            <th class="py-3 px-4">Area</th>
                            <th class="py-3 px-4">Disusun / Direview Oleh</th>
                            <th class="py-3 px-4">File</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-xs text-gray-700">
                        <template x-for="row in pager.slice(filtered)" :key="row.id">
                            <tr class="transition border-l-4" :class="[barClasses[row.status], row.mine ? 'bg-emerald-50/40 hover:bg-emerald-50' : 'hover:bg-gray-50']">
                                <td class="py-3 px-4 align-top whitespace-nowrap">
                                    <a :href="row.url" class="font-mono font-bold text-citilinkDarkGreen hover:underline" x-text="row.code"></a>
                                    <div class="mt-1 flex items-center gap-1.5">
                                        <span class="px-1.5 py-0.5 rounded bg-gray-100 text-gray-600 font-bold text-[10px]" x-show="row.year" x-text="'FY ' + row.year"></span>
                                    </div>
                                    <p class="mt-1 text-[10px] text-gray-500 font-mono"><i class="fa-solid fa-briefcase mr-1 text-gray-400"></i><span x-text="row.engagement || '-'"></span></p>
                                    <p class="mt-0.5 text-[10px] text-gray-500"><i class="fa-regular fa-calendar mr-1 text-gray-400"></i><span x-text="row.date_label"></span></p>
                                </td>
                                <td class="py-3 px-4 align-top">
                                    <p class="font-bold text-gray-900 leading-snug" x-text="row.title"></p>
                                    <p class="mt-0.5 text-[10px] text-gray-400 font-mono" x-show="row.spt"><i class="fa-solid fa-file-signature mr-1"></i><span x-text="'SPT ' + row.spt"></span></p>
                                    {{-- Progres persetujuan per Judul KKP oleh Ketua Tim --}}
                                    <div class="mt-1.5 flex items-center gap-2 max-w-[18rem]">
                                        <span class="text-[10px] font-bold text-emerald-700 whitespace-nowrap" x-text="row.kkp_titles + ' Judul KKP'"></span>
                                        <div class="flex-1 h-1.5 rounded-full bg-gray-100 overflow-hidden flex" :title="row.sections.approved + ' disetujui · ' + row.sections.submitted + ' menunggu · ' + row.sections.returned + ' dikembalikan'">
                                            <div class="h-full bg-emerald-500" :style="'width:' + (row.sections.approved / row.kkp_titles * 100) + '%'"></div>
                                            <div class="h-full bg-amber-400" :style="'width:' + (row.sections.submitted / row.kkp_titles * 100) + '%'"></div>
                                            <div class="h-full bg-red-400" :style="'width:' + (row.sections.returned / row.kkp_titles * 100) + '%'"></div>
                                        </div>
                                        <span class="text-[10px] text-gray-500 whitespace-nowrap" x-text="row.sections.approved + '/' + row.kkp_titles + ' disetujui'"></span>
                                    </div>
                                    <div class="mt-1.5 flex flex-wrap items-center gap-1" x-show="row.roles.length || row.action">
                                        <template x-for="role in row.roles" :key="role">
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-emerald-100 text-emerald-800 font-bold text-[10px]"><i class="fa-solid fa-user-check text-[9px]"></i> <span x-text="'Anda: ' + role"></span></span>
                                        </template>
                                        <template x-if="row.action">
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-amber-100 text-amber-800 font-bold text-[10px]"><i class="fa-solid fa-bell text-[9px]"></i> <span x-text="row.action"></span></span>
                                        </template>
                                    </div>
                                </td>
                                <td class="py-3 px-4 align-top">
                                    <div class="flex flex-wrap gap-1 max-w-[11rem]">
                                        <template x-for="code in areaCodes(row.area)" :key="code">
                                            <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-mono font-bold text-[10px]" x-text="code"></span>
                                        </template>
                                        <span x-show="!areaCodes(row.area).length" class="text-gray-400">—</span>
                                    </div>
                                </td>
                                <td class="py-3 px-4 align-top min-w-[11rem]">
                                    <p class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Disusun</p>
                                    <p class="text-gray-800 font-semibold leading-snug" x-text="row.preparer"></p>
                                    <p class="text-[10px] text-gray-400" x-show="row.creator_role" x-text="row.creator_role"></p>
                                    {{-- Reviewer KKP selalu Ketua Tim engagement --}}
                                    <p class="mt-1.5 text-[10px] font-bold uppercase tracking-wider text-gray-400">Direview</p>
                                    <p :class="row.reviewer ? 'text-gray-800 font-semibold' : 'text-gray-400'" x-text="row.reviewer ? row.reviewer + ' (Ketua Tim)' : '—'"></p>
                                </td>
                                <td class="py-3 px-4 align-top whitespace-nowrap">
                                    <template x-if="row.file">
                                        <span class="inline-flex items-center gap-1.5 text-xs font-bold" :class="fileClasses[row.file] || 'text-gray-600'">
                                            <i class="fa-regular text-sm" :class="fileIcons[row.file] || 'fa-file'"></i><span x-text="row.file + (row.more_files ? ' +' + row.more_files : '')"></span>
                                        </span>
                                    </template>
                                    <template x-if="!row.file"><span class="text-gray-400">—</span></template>
                                </td>
                                <td class="py-3 px-4 align-top">
                                    <span class="inline-flex items-center gap-1.5 whitespace-nowrap px-2 py-0.5 rounded-md border text-[11px] font-bold" :class="statusClasses[row.status]">
                                        <span class="w-1.5 h-1.5 rounded-full" :class="dotClasses[row.status]"></span><span x-text="row.status"></span>
                                    </span>
                                    <p class="mt-1 text-[10px] text-gray-400" x-text="row.status_hint"></p>
                                </td>
                                <td class="py-3 px-4 align-top text-center whitespace-nowrap">
                                    <a :href="row.url" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen hover:bg-emerald-50 text-gray-700 text-[11px] font-semibold rounded-lg transition">
                                        <i class="fa-solid fa-folder-open text-citilinkDarkGreen"></i> Buka
                                    </a>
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
                                    <span x-text="rows.length ? 'Tidak ada kertas kerja yang cocok dengan filter.' : @js($canCreate ?'Belum ada kertas kerja. Klik Buat KKP Baru untuk menyusun KKP.' : 'Belum ada kertas kerja. Yang tampil di sini hanya dokumen dari SPT yang mencantumkan nama Anda.')"></span>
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
        // Daftar KKP: urutan baris dari server (KKP Saya lebih dulu, lalu tahun terbaru)
        window.workingPaperTable = function (config) {
            return {
                rows: config.rows,
                search: '',
                engagement: config.engagement || '',
                year: '',
                status: 'All',
                pager: amsPager(),
                statusClasses: @js($statusClasses),
                dotClasses: { 'In Progress': 'bg-blue-600', 'In Review': 'bg-amber-500', 'Reviewed': 'bg-green-600' },
                barClasses: @js($barClasses),
                fileClasses: @js($fileClasses),
                fileIcons: @js($fileIcons),

                init() {
                    // Ganti filter → kembali ke halaman 1
                    ['search', 'engagement', 'year', 'status'].forEach((key) => this.$watch(key, () => { this.pager.page = 1; }));
                },

                // Area tersimpan sebagai daftar kode Group Divisi dipisah koma
                areaCodes(area) {
                    return (area || '').split(',').map((code) => code.trim()).filter(Boolean);
                },

                get filtered() {
                    const q = this.search.trim().toLowerCase();

                    return this.rows.filter(row =>
                        (!this.engagement || row.engagement_id === this.engagement) &&
                        (!this.year || row.year === this.year) &&
                        (this.status === 'All' || row.status === this.status) &&
                        (!q || [row.code, row.title, row.engagement, row.area, row.preparer, row.reviewer, row.spt]
                            .some(value => (value || '').toLowerCase().includes(q)))
                    );
                },
            };
        };
    </script>
</x-app-layout>
