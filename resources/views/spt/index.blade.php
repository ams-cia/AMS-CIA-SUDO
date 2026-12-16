<x-app-layout>
    @php
        $riksus = \App\Support\Portal::isRiksus();
    @endphp
    <x-feature-banner
        :badge="$riksus ? 'AUDIT KHUSUS (RIKSUS)' : 'PENUGASAN AUDIT · IAM 2023'"
        icon="fa-solid fa-file-signature"
        :title="$riksus ? 'Surat Perintah Tugas Audit Khusus' : 'Surat Perintah Tugas (SPT)'"
        :description="$riksus
            ? 'SPT Pemeriksaan Khusus (DA-003SPT) dibuat langsung tanpa Annual Audit. Tim hanya dapat dipilih dari akun ber-Akses Audit Khusus.'
            : 'Kelola, terbitkan, dan pantaulah Surat Perintah Tugas (SPT) untuk penugasan tim auditor internal Citilink Indonesia sesuai standar Internal Audit Manual (IAM) 2023.'"
    >
        {{-- SPT hanya dibuat lewat "Add Draft Annual Audit" (oleh Penyelia Annual Audit); tidak ada SPT tanpa Annual Audit.
             Portal Audit Khusus: SPT dibuat langsung. --}}
        <x-slot name="actions">
            @if ($riksus)
                <a href="{{ route('spt.create') }}"
                    class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                    <i class="fa-solid fa-plus"></i> Buat SPT Audit Khusus
                </a>
            @else
            @php
                $planRows = $auditPlans->map(fn ($plan) => [
                    'id' => $plan->id,
                    'code' => $plan->nomor_pkpt,
                    'title' => $plan->title,
                    'type' => $plan->typeLabel(),
                    'spt_type' => $plan->sptType(),
                    'department' => $plan->division->name ?? '-',
                    'priority' => $plan->priority_label,
                    'status' => $plan->status,
                    'spt_count' => $plan->spts_count,
                    'penyelia' => $plan->penyelia?->name,
                    // Terkunci bila sudah punya SPT (tidak ada SPT kedua) atau user bukan Penyelia Annual Audit ini
                    'locked' => $plan->spts_count > 0 || ! $plan->canCreateSpt(auth()->user()),
                    'lock_reason' => match (true) {
                        $plan->spts_count > 0 => 'SPT sudah dibuat',
                        $plan->penyelia_id === null => 'Penyelia belum ditetapkan',
                        default => 'Hanya Penyelia',
                    },
                    'url' => route('spt.create', ['audit_plan' => $plan->id]),
                ])->values();
            @endphp
            <div x-data="{ open: false, search: '', plans: @js($planRows),
                    get filtered() {
                        const q = this.search.trim().toLowerCase();
                        return this.plans.filter(p => !q || [p.code, p.title, p.type, p.department, p.priority, p.status].some(v => (v || '').toLowerCase().includes(q)));
                    } }"
                @keydown.escape.window="open = false">
                <button type="button" @click="open = true"
                    class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                    <i class="fa-solid fa-calendar-check"></i> Add Draft Annual Audit
                </button>

                <!-- Modal pilih Annual Audit -->
                <template x-teleport="body">
                    <div x-show="open" x-cloak x-transition.opacity class="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4" @click.self="open = false">
                        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-4xl max-h-[85vh] flex flex-col overflow-hidden text-gray-800">
                            <div class="px-6 py-4 bg-citilinkDarkGreen text-white flex items-start justify-between gap-4">
                                <div>
                                    <h3 class="text-sm font-black">Add Draft Annual Audit</h3>
                                    <p class="text-[11px] text-emerald-100/90 mt-0.5">Pilih Annual Audit (Planned / In Progress) sebagai dasar draft SPT. SPT hanya dapat dibuat oleh Penyelia yang ditetapkan pada Annual Audit; yang sudah memiliki SPT tidak dapat dipilih lagi. Tipe Annual Audit menentukan form: PKPT (DA-001SPT), Desk Audit (DA-002SPT), atau Special Audit (DA-003SPT).</p>
                                </div>
                                <button type="button" @click="open = false" class="text-white/70 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
                            </div>
                            <div class="px-6 py-3 border-b border-gray-100">
                                <div class="relative">
                                    <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                                    <input type="search" x-model="search" placeholder="Cari nomor, program kerja audit, tipe, Group Divisi..."
                                        class="w-full pl-9 pr-3 py-2 border border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen">
                                </div>
                            </div>
                            <div class="flex-1 overflow-y-auto divide-y divide-gray-100">
                                <template x-for="plan in filtered" :key="plan.id">
                                    <a :href="plan.locked ? null : plan.url" :aria-disabled="plan.locked" @click="plan.locked && $event.preventDefault()"
                                        :title="plan.locked ? plan.lock_reason : ''"
                                        class="flex items-center gap-4 px-6 py-3.5 transition group"
                                        :class="plan.locked ? 'bg-gray-50 cursor-not-allowed opacity-60' : 'hover:bg-emerald-50/60'">
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <span class="font-mono text-[11px] font-bold text-citilinkDarkGreen" x-text="plan.code"></span>
                                                <span class="px-2 py-0.5 rounded-md text-[10px] font-extrabold uppercase"
                                                    :class="{ 'PKPT': 'bg-emerald-100 text-citilinkDarkGreen', 'Desk Audit': 'bg-blue-100 text-blue-700', 'Special Audit': 'bg-amber-100 text-amber-700' }[plan.type]"
                                                    x-text="plan.type + ' · ' + plan.spt_type"></span>
                                                <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-gray-100 text-gray-600" x-text="plan.status"></span>
                                                <template x-if="plan.spt_count > 0">
                                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-sky-50 text-sky-700" x-text="plan.spt_count + ' SPT sudah dibuat'"></span>
                                                </template>
                                            </div>
                                            <p class="mt-1 text-sm font-bold text-gray-900" :class="plan.locked ? '' : 'group-hover:text-citilinkDarkGreen'" x-text="plan.title"></p>
                                            <p class="text-[11px] text-gray-500">
                                                <i class="fa-solid fa-building mr-0.5"></i> <span x-text="plan.department"></span> ·
                                                <i class="fa-solid fa-flag mr-0.5"></i> Prioritas <span x-text="plan.priority"></span> ·
                                                <i class="fa-solid fa-user-tie mr-0.5"></i> Penyelia <span x-text="plan.penyelia || 'belum ditetapkan'"></span>
                                            </p>
                                        </div>
                                        <span x-show="!plan.locked" class="shrink-0 px-3 py-1.5 rounded-lg bg-citilinkDarkGreen text-white text-[11px] font-bold opacity-80 group-hover:opacity-100">Buat Draft SPT <i class="fa-solid fa-arrow-right text-[9px]"></i></span>
                                        <span x-show="plan.locked" class="shrink-0 px-3 py-1.5 rounded-lg bg-gray-200 text-gray-500 text-[11px] font-bold"><i class="fa-solid fa-lock text-[9px] mr-1"></i> <span x-text="plan.lock_reason"></span></span>
                                    </a>
                                </template>
                                <template x-if="filtered.length === 0">
                                    <div class="px-6 py-12 text-center text-sm text-gray-500">
                                        <i class="fa-regular fa-calendar-xmark text-2xl text-gray-300 mb-2 block"></i>
                                        <p x-text="plans.length ? 'Tidak ada Annual Audit yang cocok dengan pencarian.' : 'Belum ada Annual Audit berstatus Planned / In Progress.'"></p>
                                        <a x-show="!plans.length" href="{{ route('audit-plans.create') }}" class="mt-2 inline-block text-xs font-bold text-citilinkDarkGreen hover:underline">Buat Annual Audit terlebih dahulu</a>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
            @endif

        </x-slot>
    </x-feature-banner>

    @if (session('status'))
        <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2">
            <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
        </div>
    @endif
    @if (session('warning'))
        <div class="mb-6 bg-amber-50 text-amber-800 p-4 rounded-lg shadow-sm border border-amber-200 font-medium flex items-center gap-2">
            <i class="fa-solid fa-triangle-exclamation text-amber-600"></i> {{ session('warning') }}
        </div>
    @endif
    @if (session('error'))
        <div class="mb-6 bg-red-50 text-red-800 p-4 rounded-lg shadow-sm border border-red-200 font-medium flex items-center gap-2">
            <i class="fa-solid fa-circle-exclamation text-red-600"></i> {{ session('error') }}
        </div>
    @endif

    @php
        $currentUser = auth()->user();
        $statusMeta = [
            'REVIEW' => ['label' => 'Review', 'icon' => 'fa-clock-rotate-left', 'text' => 'text-amber-600', 'top' => 'border-t-amber-500', 'bar' => 'border-l-amber-400'],
            'APPROVED' => ['label' => 'Approved', 'icon' => 'fa-circle-check', 'text' => 'text-emerald-600', 'top' => 'border-t-emerald-500', 'bar' => 'border-l-emerald-300'],
            'COMPLETED' => ['label' => 'Completed', 'icon' => 'fa-flag-checkered', 'text' => 'text-citilinkDarkGreen', 'top' => 'border-t-citilinkDarkGreen', 'bar' => 'border-l-citilinkDarkGreen'],
        ];
        $statusOf = fn ($spt) => $spt->isCompleted() ? 'COMPLETED' : ($spt->status === 'APPROVED' ? 'APPROVED' : 'REVIEW');
        // Tindakan yang ditunggu dari user login: persetujuan Penanggungjawab (REVIEW) atau unggah SPT bertanda tangan (Penyelia)
        $actionOf = fn ($spt) => match (true) {
            $spt->isReview() && (int) $spt->penanggungjawab_id === (int) $currentUser->id => 'Menunggu persetujuan Anda',
            $spt->status === 'APPROVED' && ! $spt->signed_file_path && $spt->isAssignedPenyelia($currentUser) => 'Unggah SPT bertanda tangan',
            default => null,
        };
        $counts = $spts->countBy($statusOf);
        $mine = $spts->filter(fn ($spt) => ! empty($spt->my_roles));
        $myActions = $mine->filter(fn ($spt) => $actionOf($spt) !== null)->count();
        $years = $spts->pluck('list_year')->unique()->sortDesc()->values();
        $completedRate = $spts->count() ? (int) round(($counts['COMPLETED'] ?? 0) / $spts->count() * 100) : 0;
    @endphp

    @php
        $toneOf = ['All' => 'aa-tone-brand', 'REVIEW' => 'aa-tone-amber', 'APPROVED' => 'aa-tone-green', 'COMPLETED' => 'aa-tone-deep'];
        $ringLength = 2 * M_PI * 30;
        $tabs = ['All' => ['Semua', $spts->count()], 'REVIEW' => ['Review', $counts['REVIEW'] ?? 0], 'APPROVED' => ['Approved', $counts['APPROVED'] ?? 0], 'COMPLETED' => ['Completed', $counts['COMPLETED'] ?? 0]];
    @endphp
    {{-- Gaya 3D sama dengan Annual Audit: resources/css/app.css blok "ANNUAL AUDIT 3D" (scope .ams-aa3d) --}}
    <div x-data="sptList()" class="ams-aa3d space-y-6">
        {{-- Ringkasan: klik kartu untuk menyaring tabel; angka menghitung naik, garis bawah = porsi dari total SPT --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 2xl:grid-cols-5 gap-4" data-spt-stats>
            @foreach ([
                ['All', 'Total SPT', $spts->count(), 'fa-file-lines', null],
                ['REVIEW', 'Review', $counts['REVIEW'] ?? 0, 'fa-clock-rotate-left', 'menunggu persetujuan'],
                ['APPROVED', 'Approved', $counts['APPROVED'] ?? 0, 'fa-circle-check', 'menunggu SPT bertanda tangan'],
                ['COMPLETED', 'Completed', $counts['COMPLETED'] ?? 0, 'fa-flag-checkered', 'SPT bertanda tangan diunggah'],
            ] as $index => [$key, $label, $value, $icon, $hint])
                @php $share = $spts->count() ? (int) round($value / $spts->count() * 100) : 0; @endphp
                <button type="button" @click="status = @js($key)"
                    class="aa-card aa-kpi text-left {{ $toneOf[$key] }}" style="animation-delay: {{ $index * 60 }}ms"
                    :class="status === @js($key) && 'is-active'">
                    <div class="flex items-start justify-between gap-3">
                        <p class="aa-kpi-value" data-countup="{{ $value }}">{{ $value }}</p>
                        <span class="aa-icon aa-icon-sm"><i class="fa-solid {{ $icon }}"></i></span>
                    </div>
                    <p class="mt-2 aa-kpi-label">{{ $label }}</p>
                    <p class="mt-0.5 text-[10px] text-gray-400 truncate">{{ $hint ?? 'seluruh tahun' }}</p>
                    <div class="mt-2 flex items-center gap-2">
                        <div class="aa-kpi-track flex-1"><div class="aa-kpi-fill" style="width: {{ $key === 'All' ? ($spts->count() ? 100 : 0) : $share }}%"></div></div>
                        <span class="text-[10px] font-bold text-gray-400 tabular-nums">{{ $key === 'All' ? $years->count().' thn' : $share.'%' }}</span>
                    </div>
                </button>
            @endforeach

            {{-- Ringkasan saja (bukan filter): seluruh SPT tetap tampil, milik user di urutan teratas --}}
            <div data-spt-mine-card class="aa-card aa-hero col-span-2 lg:col-span-4 2xl:col-span-1 flex items-center gap-4" style="animation-delay: 240ms">
                <div class="aa-ring" x-data="{ shown: 0 }" x-init="requestAnimationFrame(() => shown = {{ $completedRate }})" title="{{ $completedRate }}% SPT Completed">
                    <svg width="76" height="76" viewBox="0 0 76 76" class="-rotate-90" aria-hidden="true">
                        <circle cx="38" cy="38" r="30" fill="none" stroke-width="8" class="aa-ring-track" />
                        <circle cx="38" cy="38" r="30" fill="none" stroke-width="8" class="aa-ring-bar"
                            stroke-dasharray="{{ $ringLength }}" stroke-dashoffset="{{ $ringLength }}"
                            :stroke-dashoffset="{{ $ringLength }} * (1 - shown / 100)" />
                    </svg>
                    <span class="aa-ring-label"><span data-countup="{{ $completedRate }}">{{ $completedRate }}</span><small>%</small></span>
                </div>
                <div class="min-w-0">
                    <p class="text-[10.5px] font-extrabold uppercase tracking-widest text-white/80"><i class="fa-solid fa-user-check mr-1"></i> SPT Saya</p>
                    <p class="mt-0.5 text-2xl font-black leading-none" data-countup="{{ $mine->count() }}">{{ $mine->count() }}</p>
                    <p class="mt-1.5 text-[10px] text-white/80 leading-snug">
                        @if ($myActions)
                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-amber-400 text-amber-950 font-bold"><i class="fa-solid fa-bell"></i> {{ $myActions }} perlu tindakan Anda</span>
                        @else
                            Anda terlibat sebagai Penanggungjawab / Penyelia / Tim
                        @endif
                    </p>
                    <p class="mt-1 text-[10px] text-white/70">{{ $completedRate }}% seluruh SPT sudah Completed</p>
                </div>
                {{-- Saat kartu ini selebar baris (layar menengah): sebaran status mengisi ruang kanan --}}
                <div class="hidden lg:block 2xl:hidden flex-1 min-w-0 pl-6 ml-2 border-l border-white/15">
                    <p class="text-[10.5px] font-extrabold uppercase tracking-widest text-white/80 mb-2">Sebaran Status SPT</p>
                    @php $spread = [['Review', $counts['REVIEW'] ?? 0, 'bg-amber-300'], ['Approved', $counts['APPROVED'] ?? 0, 'bg-sky-300'], ['Completed', $counts['COMPLETED'] ?? 0, 'bg-lime-300']]; @endphp
                    <div class="flex h-3 rounded-full overflow-hidden bg-white/15 shadow-inner">
                        @foreach ($spread as [$label, $count, $color])
                            @if ($count)
                                <div class="{{ $color }} border-r-2 border-white/30 last:border-r-0" style="width: {{ $spts->count() ? $count / $spts->count() * 100 : 0 }}%" title="{{ $label }}: {{ $count }}"></div>
                            @endif
                        @endforeach
                    </div>
                    <div class="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-[11px] text-white/90">
                        @foreach ($spread as [$label, $count, $color])
                            <span class="inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-full {{ $color }}"></span>{{ $label }} <strong class="tabular-nums">{{ $count }}</strong></span>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <div class="aa-card overflow-hidden" style="animation-delay: 300ms">
            {{-- Panel filter: grid selebar kartu (tanpa ruang kosong di kanan) --}}
            <div class="aa-table-head p-4 space-y-3.5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="font-bold text-gray-800 text-sm flex items-center gap-2.5">
                        <span class="aa-icon aa-icon-sm aa-tone-brand"><i class="fa-solid fa-list"></i></span> Daftar Surat Perintah Tugas
                    </h3>
                    <span class="px-2.5 py-1 rounded-full bg-white/80 border border-gray-200 text-[11px] font-semibold text-gray-600 shadow-sm">
                        <i class="fa-solid fa-list-ol mr-1 text-citilinkDarkGreen"></i>
                        Menampilkan <strong class="text-gray-800" x-text="matches.length">{{ $spts->count() }}</strong> dari {{ $spts->count() }} SPT
                    </span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-4 xl:grid-cols-12 gap-3">
                    <div class="relative sm:col-span-4 xl:col-span-8">
                        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                        <input type="search" x-model="search" placeholder="Cari No. SPT, judul, Group Divisi, tim, atau status..." aria-label="Cari SPT"
                            class="aa-input w-full h-10 pl-9 border border-gray-200 rounded-lg text-xs focus:ring-1 focus:ring-citilinkGreen focus:border-citilinkGreen">
                    </div>
                    <select x-model="year" aria-label="Filter Tahun"
                        class="aa-input w-full h-10 sm:col-span-3 xl:col-span-2 border border-gray-200 rounded-lg text-xs pl-3 pr-8 focus:ring-1 focus:ring-citilinkGreen focus:border-citilinkGreen">
                        <option value="">Semua Tahun</option>
                        @foreach ($years as $option)
                            <option value="{{ $option }}">Tahun {{ $option }}</option>
                        @endforeach
                    </select>
                    <button type="button" @click="search = ''; status = 'All'; year = ''" :disabled="!(search || status !== 'All' || year)" title="Hapus pencarian & filter"
                        class="h-10 xl:col-span-2 inline-flex items-center justify-center gap-1.5 px-4 bg-white border rounded-xl text-xs font-bold transition"
                        :class="search || status !== 'All' || year ? 'border-gray-300 text-gray-700 hover:border-red-300 hover:text-red-600' : 'border-gray-200 text-gray-400 cursor-default'">
                        <i class="fa-solid fa-xmark"></i> Reset
                    </button>
                </div>
                <div class="aa-segment grid grid-cols-2 sm:grid-cols-4 w-full" role="tablist" aria-label="Filter status">
                    @foreach ($tabs as $key => [$label, $value])
                        <button type="button" @click="status = @js($key)" role="tab" :aria-selected="status === @js($key)"
                            class="aa-tab justify-center {{ $toneOf[$key] }}" :class="status === @js($key) && 'is-active'">
                            {{ $label }} <span class="aa-tab-count">{{ $value }}</span>
                        </button>
                    @endforeach
                </div>
                @if ($mine->isNotEmpty())
                    <p class="text-[11px] text-gray-500"><i class="fa-solid fa-thumbtack mr-1 text-emerald-600"></i> Seluruh SPT ditampilkan: SPT tempat Anda terlibat ({{ $mine->count() }}) paling atas, lalu SPT lainnya — masing-masing diurutkan dari tahun terbaru.</p>
                @endif
            </div>

            <div class="overflow-x-auto">
                <table class="aa-table w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-100/70 border-b border-gray-200 text-[11px] font-bold text-gray-600 uppercase tracking-wider">
                            <th class="py-3 px-4">No. SPT</th>
                            <th class="py-3 px-4 min-w-[16rem]">Perihal / Judul Audit</th>
                            <th class="py-3 px-4">Penyelia</th>
                            <th class="py-3 px-4">Ditugaskan Oleh</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4">SPT Bertanda Tangan</th>
                            <th class="py-3 px-4 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody data-pager-rows class="divide-y divide-gray-100 text-xs text-gray-700">
                        @forelse($spts as $spt)
                            @php
                                $isApprover = $spt->isApprover($currentUser);
                                $canReview = $spt->isReviewParticipant($currentUser);
                                $key = $statusOf($spt);
                                $action = $actionOf($spt);
                                $isMine = ! empty($spt->my_roles);
                                [$typeTone, $typeIcon] = ['DA-002SPT' => ['aa-tone-sky', 'fa-magnifying-glass'], 'DA-003SPT' => ['aa-tone-violet', 'fa-user-shield']][$spt->tipe_spt] ?? ['aa-tone-brand', 'fa-clipboard-check'];
                            @endphp
                            <tr class="aa-row transition border-l-4 {{ $statusMeta[$key]['bar'] }} {{ $isMine ? 'bg-emerald-50/40 hover:bg-emerald-50' : 'hover:bg-gray-50' }}" style="--i: {{ $loop->index % 10 }}"
                                data-status="{{ $key }}" data-year="{{ $spt->list_year }}" data-mine="{{ $isMine ? '1' : '0' }}">
                                <td class="py-3 px-4 align-top whitespace-nowrap">
                                    @if ($spt->canView($currentUser))
                                        <a href="{{ route('spt.show', $spt->id) }}" class="aa-id text-[11px]">{{ $spt->nomor_surat }}</a>
                                    @else
                                        <span class="aa-id text-[11px]">{{ $spt->nomor_surat }}</span>
                                    @endif
                                    <div class="mt-1.5 flex items-center gap-1.5">
                                        <span class="px-1.5 py-0.5 rounded bg-gray-100 text-gray-600 font-bold text-[10px]">FY {{ $spt->list_year }}</span>
                                        @if ($spt->tipe_spt)
                                            <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 font-bold text-[10px]">{{ $spt->tipe_spt }}</span>
                                        @endif
                                    </div>
                                    <p class="mt-1 text-[10px] text-gray-500"><i class="fa-regular fa-calendar mr-1 text-gray-400"></i>{{ $spt->tanggal_surat?->locale('id')->translatedFormat('d M Y') ?? '-' }}</p>
                                </td>
                                <td class="py-3 px-4 align-top">
                                    <div class="flex items-start gap-3">
                                    <span class="aa-icon aa-icon-sm {{ $typeTone }}" aria-hidden="true"><i class="fa-solid {{ $typeIcon }}"></i></span>
                                    <div class="min-w-0">
                                    <p class="font-bold text-gray-900 leading-snug">{{ $spt->perihal ?? 'Audit Internal Operasional' }}</p>
                                    <p class="mt-1 text-[10px] text-gray-500">
                                        <i class="fa-solid fa-building mr-1 text-gray-400"></i>
                                        @if ($spt->department)
                                            {{ $spt->department->name }}
                                        @else
                                            <span class="italic text-gray-400">Group Divisi belum ditentukan</span>
                                        @endif
                                    </p>
                                    @if ($isMine || $action)
                                        <div class="mt-1.5 flex flex-wrap items-center gap-1">
                                            @foreach ($spt->my_roles as $role)
                                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-emerald-100 text-emerald-800 font-bold text-[10px]"><i class="fa-solid fa-user-check text-[9px]"></i> Anda: {{ $role }}</span>
                                            @endforeach
                                            @if ($action)
                                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-amber-100 text-amber-800 font-bold text-[10px]"><i class="fa-solid fa-bell text-[9px]"></i> {{ $action }}</span>
                                            @endif
                                        </div>
                                    @endif
                                    </div>
                                    </div>
                                </td>
                                <td class="py-3 px-4 align-top">
                                    @if ($spt->penyelia)
                                        <div class="flex items-center gap-2.5 min-w-[12rem]">
                                            <x-user-avatar :user="$spt->penyelia" class="h-8 w-8 rounded-full text-[10px]" />
                                            <div class="min-w-0">
                                                <div class="font-semibold text-gray-800 leading-snug">{{ $spt->penyelia->name }}</div>
                                                @if ($spt->penyelia->employee_code)
                                                    <div class="text-[10px] text-gray-500 font-mono">NIP {{ $spt->penyelia->employee_code }}</div>
                                                @endif
                                            </div>
                                        </div>
                                    @else
                                        <span class="text-gray-400 italic">Belum ditentukan</span>
                                    @endif
                                    @if ($spt->ketuaTim)
                                        <p class="mt-1.5 text-[10px] text-gray-500"><i class="fa-solid fa-user-group mr-1 text-gray-400"></i>Ketua Tim: <span class="font-semibold text-gray-700">{{ $spt->ketuaTim->name }}</span>@if ($spt->anggotaTim->isNotEmpty()) <span class="text-gray-400">+{{ $spt->anggotaTim->count() }} anggota</span>@endif</p>
                                    @endif
                                </td>
                                <td class="py-3 px-4 align-top min-w-[9rem]">
                                    @if ($spt->ditugaskan_oleh)
                                        <span class="font-semibold text-gray-800">{{ $spt->ditugaskan_oleh }}</span>
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4 align-top">
                                    @if ($spt->isCompleted())
                                        <span class="aa-pill inline-flex items-center gap-[0.4em] whitespace-nowrap leading-none bg-citilinkDarkGreen text-white font-bold px-[0.9em] py-[0.5em] rounded-full text-[10px]"><i class="fa-solid fa-flag-checkered w-[1em] text-[1em] leading-none text-center"></i><span>COMPLETED</span></span>
                                    @elseif($spt->status === 'APPROVED')
                                        <span class="aa-pill inline-flex items-center gap-[0.4em] whitespace-nowrap leading-none bg-green-100 text-citilinkDarkGreen font-bold px-[0.9em] py-[0.5em] rounded-full text-[10px]"><i class="fa-solid fa-circle-check w-[1em] text-[1em] leading-none text-center"></i><span>APPROVED</span></span>
                                    @else
                                        <span class="aa-pill inline-flex items-center gap-[0.5em] whitespace-nowrap leading-none bg-amber-100 text-amber-800 font-bold px-[0.9em] py-[0.5em] rounded-full text-[10px]"><span class="aa-live-dot w-1.5 h-1.5 rounded-full bg-amber-500 text-amber-500"></span><span>REVIEW</span></span>
                                        @if ($spt->open_comments_count)
                                            <div class="mt-1.5 inline-flex items-center gap-1 whitespace-nowrap text-[10px] font-semibold text-amber-700"><i class="fa-regular fa-comment-dots"></i> {{ $spt->open_comments_count }} komentar terbuka</div>
                                        @endif
                                    @endif
                                </td>
                                {{-- SPT bertanda tangan basah: diunggah Penyelia SPT setelah SPT disetujui (→ Completed) --}}
                                <td class="py-3 px-4 align-top min-w-[10rem]" data-spt-signed>
                                    @if ($spt->signed_file_path)
                                        <a href="{{ route('spt.signed', $spt) }}" target="_blank" class="aa-act" title="{{ $spt->signed_file_name }}">
                                            <i class="fa-solid fa-file-signature"></i> Lihat File
                                        </a>
                                        <div class="text-[10px] text-gray-400 mt-0.5">{{ $spt->signed_uploaded_at?->locale('id')->translatedFormat('d M Y H:i') }}</div>
                                        @if ($spt->canUploadSigned($currentUser))
                                            <form method="POST" action="{{ route('spt.signed.store', $spt) }}" enctype="multipart/form-data" class="inline">
                                                @csrf
                                                <label class="inline-flex items-center gap-1 text-[10px] font-semibold text-gray-500 hover:text-citilinkDarkGreen cursor-pointer whitespace-nowrap">
                                                    <i class="fa-solid fa-rotate"></i> Ganti file
                                                    <input type="file" name="signed_file" accept=".pdf,.png,.jpg,.jpeg" class="hidden" onchange="this.form.requestSubmit()">
                                                </label>
                                            </form>
                                        @endif
                                    @elseif ($spt->canUploadSigned($currentUser))
                                        <form method="POST" action="{{ route('spt.signed.store', $spt) }}" enctype="multipart/form-data" class="inline">
                                            @csrf
                                            <label class="aa-btn inline-flex items-center gap-1.5 px-3 py-1.5 font-bold text-[11px] cursor-pointer whitespace-nowrap">
                                                <i class="fa-solid fa-upload"></i> Upload SPT TTD
                                                <input type="file" name="signed_file" accept=".pdf,.png,.jpg,.jpeg" class="hidden" onchange="this.form.requestSubmit()">
                                            </label>
                                        </form>
                                        <div class="text-[10px] text-gray-400 mt-1">PDF / PNG / JPG, maks. 10 MB</div>
                                    @elseif ($spt->status === 'APPROVED')
                                        <span class="text-[11px] text-amber-700 whitespace-nowrap"><i class="fa-solid fa-hourglass-half"></i> Belum diunggah</span>
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4 align-top text-center">
                                    @if($spt->status === 'APPROVED')
                                        <a href="{{ route('spt.show', $spt->id) }}" class="aa-act aa-act-primary whitespace-nowrap">
                                            <i class="fa-solid fa-eye"></i> Cetak / Detail
                                        </a>
                                    @else
                                        @if($canReview)
                                            <div class="flex items-center justify-center gap-2">
                                                <a href="{{ route('spt.show', $spt->id) }}" class="aa-act whitespace-nowrap !text-blue-700 !border-blue-200">
                                                    <i class="fa-solid fa-comments text-blue-600"></i> Review
                                                </a>
                                                @if($isApprover)
                                                <form action="{{ route('spt.approve', $spt->id) }}" method="POST" class="inline">
                                                    @csrf
                                                    <button type="submit" data-confirm="Apakah Anda yakin ingin menyetujui (Approve) SPT ini?" class="aa-act aa-act-primary whitespace-nowrap cursor-pointer">
                                                        <i class="fa-solid fa-check-double"></i> Setujui
                                                    </button>
                                                </form>
                                                @endif
                                            </div>
                                        @else
                                            <button type="button" disabled title="Menunggu Approval Penanggungjawab" class="inline-flex items-center gap-1.5 whitespace-nowrap px-3 py-1.5 bg-gray-100 text-gray-400 font-semibold rounded-lg text-[11px] cursor-not-allowed opacity-60">
                                                <i class="fa-solid fa-lock text-gray-400"></i> Cetak / Detail
                                            </button>
                                        @endif
                                    @endif
                                    {{-- Edit SPT hanya dari dalam halaman review / detail; di daftar hanya Hapus (Administrator) --}}
                                    @can('manage-data')
                                        <div class="mt-2 flex items-center justify-center gap-2">
                                            <form action="{{ route('spt.destroy', $spt) }}" method="POST" class="inline" data-confirm="{{ "Hapus SPT {$spt->nomor_surat}?" }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="aa-act aa-act-danger">
                                                    <i class="fa-solid fa-trash-can"></i> Hapus
                                                </button>
                                            </form>
                                        </div>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr data-pager-skip>
                                <td colspan="7" class="text-center py-20 text-gray-400">
                                    <div class="w-16 h-16 rounded-full bg-gray-100 mx-auto flex items-center justify-center">
                                        <i class="fa-regular fa-folder-open text-3xl text-gray-400"></i>
                                    </div>
                                    <p class="mt-3 text-sm">Belum ada SPT. Buat lewat tombol {{ $riksus ? '"Buat SPT Audit Khusus"' : '"Add Draft Annual Audit"' }}.</p>
                                </td>
                            </tr>
                        @endforelse
                        <tr data-pager-skip x-show="rows.length && !matches.length" x-cloak>
                            <td colspan="7" class="text-center py-12 text-sm text-gray-400">
                                <i class="fa-solid fa-filter-circle-xmark text-2xl text-gray-300 mb-2 block"></i>
                                Tidak ada SPT yang cocok dengan pencarian / filter ini.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <x-table-pager items="matches" label="SPT" />
        </div>
    </div>

    <script>
        // Daftar SPT: pencarian + filter status / tahun / SPT Saya, 10 baris per halaman (urutan baris dari server)
        window.sptList = function () {
            return {
                search: '',
                status: 'All',
                year: '',
                rows: [],
                pager: window.amsPager(),

                init() {
                    const body = this.$el.querySelector('[data-pager-rows]');
                    this.rows = body ? Array.from(body.children).filter((row) => !row.hasAttribute('data-pager-skip')) : [];
                    // Ganti filter → kembali ke halaman 1
                    this.$watch('search', () => { this.pager.page = 1; });
                    this.$watch('status', () => { this.pager.page = 1; });
                    this.$watch('year', () => { this.pager.page = 1; });
                    window.Alpine.effect(() => this.render());
                },

                get matches() {
                    const query = this.search.trim().toLowerCase();

                    return this.rows.filter((row) => (this.status === 'All' || row.dataset.status === this.status)
                        && (!this.year || row.dataset.year === String(this.year))
                        && (!query || row.textContent.replace(/\s+/g, ' ').toLowerCase().includes(query)));
                },

                render() {
                    const visible = new Set(this.pager.slice(this.matches));
                    this.rows.forEach((row) => { row.style.display = visible.has(row) ? '' : 'none'; });
                },
            };
        };
    </script>
</x-app-layout>
