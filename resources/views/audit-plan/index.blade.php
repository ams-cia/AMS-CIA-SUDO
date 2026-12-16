@use('App\Models\AuditPlan')
<x-app-layout>
    <x-slot name="header">Annual Audit</x-slot>

    @php
        $palette = require resource_path('views/audit-plan/partials/palette.blade.php');
        // Tahun selalu ikut di tautan tab status (null = Semua Tahun); default daftar = Semua Tahun (tahun terbaru di atas)
        $yearParam = $year ?? \App\Http\Controllers\AuditPlanController::ALL_YEARS;
        $filterQuery = array_filter(['search' => $search, 'division' => $divisionId], fn ($value) => filled($value)) + ['year' => $yearParam];
        $hasFilter = filled($search) || $divisionId || $selectedStatus !== 'All' || $year !== null;
        $inputClass = 'w-full border-gray-300 rounded-lg text-xs py-2 focus:border-citilinkGreen focus:ring-1 focus:ring-citilinkGreen';
        $labelClass = 'block text-[11px] font-bold text-gray-600 mb-1';
    @endphp

    <div class="ams-aa3d" x-data="auditPlanPanel(@js([
            'showUrl' => route('audit-plans.show', '__ID__'),
            'openId' => $openDetailId,
            'editMode' => $openInEditMode,
            'palette' => $palette,
            'types' => array_keys(AuditPlan::TYPES),
            'csrf' => csrf_token(),
        ]))"
        @keydown.escape.window="close()">

        {{-- Halaman utama tetap terlihat dan dapat dipakai saat side panel terbuka; di layar lebar isinya bergeser ke kiri --}}
        <div class="transition-[margin] duration-200" :class="open ? 'lg:mr-[24.5rem]' : ''">
            <x-feature-banner
                badge="PKPT · RISK-BASED AUDIT PLANNING"
                icon="fa-solid fa-calendar-check"
                title="Annual Audit"
                description="Penyusunan, pengawasan, dan pemantauan rencana pemeriksaan tahunan (PKPT) berbasis penilaian risiko (Risk-Based Audit Planning) PT Citilink Indonesia FY {{ date('Y') }}."
            >
                <x-slot name="actions">
                    {{-- Progress Audit (timeline): dapat dibuka semua user; mengikuti tahun yang sedang dipilih --}}
                    <a href="{{ route('audit-plans.charter', array_filter(['year' => $year])) }}" data-charter-link class="px-4 py-2.5 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-2 border border-white/20">
                        <i class="fa-solid fa-chart-gantt"></i> Progress Audit
                    </a>
                    @can('manage-annual-audit')
                        <a href="{{ route('audit-plans.create') }}" class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                            <i class="fa-solid fa-plus"></i> New Annual Audit
                        </a>
                    @endcan
                </x-slot>
            </x-feature-banner>

            @if (session('status'))
                <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium text-xs flex items-center gap-2">
                    <i class="fa-solid fa-circle-check text-sm"></i> {{ session('status') }}
                </div>
            @endif
            @if (session('error'))
                <div class="mb-6 bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 font-medium text-xs flex items-center gap-2">
                    <i class="fa-solid fa-circle-exclamation text-sm"></i> {{ session('error') }}
                </div>
            @endif

            <!-- Ringkasan: klik kartu untuk menyaring status (filter tahun / Group Divisi / pencarian tetap).
                 Angka menghitung naik saat halaman dibuka; garis bawah = porsi dari total Annual Audit. -->
            @php
                $statusTone = ['All' => 'aa-tone-brand', 'Planned' => 'aa-tone-slate', 'In Progress' => 'aa-tone-blue', 'Completed' => 'aa-tone-green'];
                $ringLength = 2 * M_PI * 30;
            @endphp
            <div class="grid grid-cols-2 lg:grid-cols-4 2xl:grid-cols-5 gap-4 mb-6" data-plan-stats>
                @foreach ([
                    ['All', 'Total Annual Audit', $totalPlans, 'fa-calendar-check'],
                    ['Planned', 'Planned', $plannedCount, 'fa-clipboard-list'],
                    ['In Progress', 'In Progress', $inProgressCount, 'fa-person-running'],
                    ['Completed', 'Completed', $completedCount, 'fa-circle-check'],
                ] as $index => [$key, $label, $value, $icon])
                    @php $share = $totalPlans ? (int) round($value / $totalPlans * 100) : 0; @endphp
                    <a href="{{ route('audit-plans.index', $filterQuery + ($key === 'All' ? [] : ['status' => $key])) }}"
                        class="aa-card aa-kpi {{ $statusTone[$key] }} {{ $selectedStatus === $key ? 'is-active' : '' }}" style="animation-delay: {{ $index * 60 }}ms">
                        <div class="flex items-start justify-between gap-3">
                            <p class="aa-kpi-value" data-countup="{{ $value }}">{{ $value }}</p>
                            <span class="aa-icon aa-icon-sm"><i class="fa-solid {{ $icon }}"></i></span>
                        </div>
                        <p class="mt-2 aa-kpi-label">{{ $label }}</p>
                        <div class="mt-2.5 flex items-center gap-2">
                            <div class="aa-kpi-track flex-1"><div class="aa-kpi-fill" style="width: {{ $key === 'All' ? ($totalPlans ? 100 : 0) : $share }}%"></div></div>
                            <span class="text-[10px] font-bold text-gray-400 tabular-nums">{{ $key === 'All' ? ($year ? 'FY '.$year : 'Semua') : $share.'%' }}</span>
                        </div>
                    </a>
                @endforeach
                <div class="aa-card aa-hero col-span-2 lg:col-span-4 2xl:col-span-1 flex items-center gap-4" style="animation-delay: 240ms" data-plan-progress>
                    <div class="aa-ring" x-data="{ shown: 0 }" x-init="requestAnimationFrame(() => shown = {{ (int) $avgProgress }})">
                        <svg width="76" height="76" viewBox="0 0 76 76" class="-rotate-90" aria-hidden="true">
                            <circle cx="38" cy="38" r="30" fill="none" stroke-width="8" class="aa-ring-track" />
                            <circle cx="38" cy="38" r="30" fill="none" stroke-width="8" class="aa-ring-bar"
                                stroke-dasharray="{{ $ringLength }}" stroke-dashoffset="{{ $ringLength }}"
                                :stroke-dashoffset="{{ $ringLength }} * (1 - shown / 100)" />
                        </svg>
                        <span class="aa-ring-label"><span data-countup="{{ (int) $avgProgress }}">{{ $avgProgress }}</span><small>%</small></span>
                    </div>
                    <div class="min-w-0">
                        <p class="text-[10.5px] font-extrabold uppercase tracking-widest text-white/80">Rata-rata Progress</p>
                        <p class="mt-1 text-[11px] font-semibold text-white/90 leading-snug">{{ $year ? 'Tahun '.$year : 'Semua tahun' }}</p>
                        <p class="mt-0.5 text-[10px] text-white/70">{{ $completedCount }} dari {{ $totalPlans }} Completed</p>
                    </div>
                    {{-- Saat kartu ini selebar baris (layar menengah): sebaran status mengisi ruang kanan --}}
                    <div class="hidden lg:block 2xl:hidden flex-1 min-w-0 pl-6 ml-2 border-l border-white/15" data-plan-status-spread>
                        <p class="text-[10.5px] font-extrabold uppercase tracking-widest text-white/80 mb-2">Sebaran Status</p>
                        <div class="flex h-3 rounded-full overflow-hidden bg-white/15 shadow-inner">
                            @foreach ([['Planned', $plannedCount, 'bg-slate-300'], ['In Progress', $inProgressCount, 'bg-sky-300'], ['Completed', $completedCount, 'bg-lime-300']] as [$label, $count, $color])
                                @if ($count)
                                    <div class="{{ $color }} border-r-2 border-white/30 last:border-r-0" style="width: {{ $totalPlans ? $count / $totalPlans * 100 : 0 }}%" title="{{ $label }}: {{ $count }}"></div>
                                @endif
                            @endforeach
                        </div>
                        <div class="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-[11px] text-white/90">
                            @foreach ([['Planned', $plannedCount, 'bg-slate-300'], ['In Progress', $inProgressCount, 'bg-sky-300'], ['Completed', $completedCount, 'bg-lime-300']] as [$label, $count, $color])
                                <span class="inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-full {{ $color }}"></span>{{ $label }} <strong class="tabular-nums">{{ $count }}</strong></span>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <!-- Search, Filter Group Divisi, Status Tabs: grid selebar kartu (tanpa ruang kosong di kanan) -->
            @php $tabCounts = ['All' => $totalPlans, 'Planned' => $plannedCount, 'In Progress' => $inProgressCount, 'Completed' => $completedCount]; @endphp
            <div class="aa-card p-4 mb-6 space-y-3.5" style="animation-delay: 300ms">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="font-bold text-gray-700 text-sm flex items-center gap-2.5">
                        <span class="aa-icon aa-icon-sm aa-tone-brand"><i class="fa-solid fa-filter"></i></span> Cari &amp; Saring Annual Audit
                    </h3>
                    <span class="px-2.5 py-1 rounded-full bg-gray-50 border border-gray-200 text-[11px] font-semibold text-gray-600" data-plan-result-count>
                        <i class="fa-solid fa-list-ol mr-1 text-citilinkDarkGreen"></i>
                        @if ($auditPlans->total())
                            Menampilkan {{ $auditPlans->firstItem() }}–{{ $auditPlans->lastItem() }} dari {{ $auditPlans->total() }} Annual Audit
                        @else
                            0 Annual Audit
                        @endif
                    </span>
                </div>

                <form action="{{ route('audit-plans.index') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-12 gap-3" role="search">
                    @if ($selectedStatus !== 'All')
                        <input type="hidden" name="status" value="{{ $selectedStatus }}">
                    @endif

                    <div class="relative sm:col-span-2 xl:col-span-4 2xl:col-span-5">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                            <i class="fa-solid fa-magnifying-glass text-xs"></i>
                        </div>
                        <input type="search" name="search" value="{{ $search }}" placeholder="Search Annual Audit..." aria-label="Search Annual Audit"
                            title="Cari berdasarkan Audit ID, judul, Group Divisi, tipe, lead auditor, status, priority, atau area audit"
                            class="aa-input w-full h-10 pl-9 pr-4 border border-gray-200 rounded-lg text-xs focus:ring-1 focus:ring-citilinkGreen focus:border-citilinkGreen">
                    </div>

                    <select name="division" aria-label="Filter Group Divisi" onchange="this.form.submit()"
                        class="aa-input w-full h-10 xl:col-span-3 border border-gray-200 rounded-lg text-xs pl-3 pr-8 focus:ring-1 focus:ring-citilinkGreen focus:border-citilinkGreen">
                        <option value="">Semua Group Divisi</option>
                        @foreach ($divisions as $division)
                            <option value="{{ $division->id }}" @selected($divisionId === $division->id)>{{ $division->option_label }}</option>
                        @endforeach
                    </select>

                    {{-- Default Semua Tahun (tahun terbaru di atas, mulai halaman 1); pilih tahun untuk menyaring --}}
                    <select name="year" aria-label="Filter Tahun" onchange="this.form.submit()"
                        class="aa-input w-full h-10 xl:col-span-2 border border-gray-200 rounded-lg text-xs pl-3 pr-8 focus:ring-1 focus:ring-citilinkGreen focus:border-citilinkGreen">
                        <option value="{{ \App\Http\Controllers\AuditPlanController::ALL_YEARS }}" @selected($year === null)>Semua Tahun</option>
                        @foreach ($years as $option)
                            <option value="{{ $option }}" @selected($year === $option)>Tahun {{ $option }}</option>
                        @endforeach
                    </select>

                    <div class="flex gap-2 sm:col-span-2 xl:col-span-3 2xl:col-span-2">
                        <button type="submit" class="aa-btn flex-1 h-10 px-4 text-xs font-bold inline-flex items-center justify-center"><i class="fa-solid fa-magnifying-glass mr-1.5"></i>Search</button>
                        <a href="{{ route('audit-plans.index') }}" title="Hapus semua pencarian & filter"
                            class="h-10 px-4 inline-flex items-center justify-center text-xs font-bold rounded-xl border transition {{ $hasFilter ? 'border-gray-300 text-gray-700 hover:bg-gray-100' : 'border-gray-200 text-gray-400' }}">Reset</a>
                    </div>
                </form>

                <div class="aa-segment grid grid-cols-2 sm:grid-cols-4 w-full" role="tablist" aria-label="Saring status">
                    @foreach (['All', ...AuditPlan::STATUSES] as $st)
                        <a href="{{ route('audit-plans.index', $filterQuery + ($st === 'All' ? [] : ['status' => $st])) }}" role="tab" aria-selected="{{ $selectedStatus === $st ? 'true' : 'false' }}"
                            class="aa-tab justify-center {{ $statusTone[$st] ?? 'aa-tone-slate' }} {{ $selectedStatus === $st ? 'is-active' : '' }}">
                            {{ $st === 'All' ? 'Semua' : $st }} <span class="aa-tab-count">{{ $tabCounts[$st] ?? 0 }}</span>
                        </a>
                    @endforeach
                </div>
            </div>

            <!-- Main Annual Audit Data Table -->
            <div class="aa-card overflow-hidden" style="animation-delay: 360ms">
                <div class="aa-table-head px-4 py-3.5 flex flex-wrap items-center justify-between gap-2">
                    <h3 class="font-bold text-gray-800 text-sm flex items-center gap-2.5">
                        <span class="aa-icon aa-icon-sm aa-tone-brand"><i class="fa-solid fa-list-check"></i></span> Daftar Program Kerja Pengawasan Tahunan
                    </h3>
                    <span class="px-2.5 py-1 rounded-full bg-white/80 border border-gray-200 text-[11px] font-semibold text-gray-600 shadow-sm">
                        <i class="fa-regular fa-calendar mr-1 text-citilinkDarkGreen"></i>{{ $year ? 'Tahun '.$year : 'Semua tahun' }} · {{ $auditPlans->total() }} Annual Audit
                    </span>
                </div>
                <div class="overflow-x-auto">
                    <table class="aa-table w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-gray-100/70 border-b border-gray-200 text-[11px] font-bold text-gray-600 uppercase tracking-wider">
                                <th class="py-3 px-4">Audit ID</th>
                                <th class="py-3 px-4">Program Kerja Audit</th>
                                <th class="py-3 px-4">Group Divisi</th>
                                <th class="py-3 px-4">Prioritas</th>
                                <th class="py-3 px-4">Progress</th>
                                <th class="py-3 px-4">Status</th>
                                <th class="py-3 px-4 text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-xs text-gray-700">
                            @forelse ($auditPlans as $plan)
                                @include('audit-plan.partials.row', ['plan' => $plan, 'rowIndex' => $loop->index])
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center py-12 text-gray-500">
                                        <i class="fa-regular fa-folder-open text-3xl mb-2 block text-gray-400"></i>
                                        @if ($hasFilter)
                                            Annual Audit tidak ditemukan untuk pencarian atau filter ini.
                                            <a href="{{ route('audit-plans.index') }}" class="font-bold text-citilinkDarkGreen hover:underline">Reset</a>
                                        @else
                                            Belum ada Annual Audit.
                                        @endif
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{ $auditPlans->links(null, ['label' => 'Annual Audit']) }}
            </div>
        </div>

        <!-- ============================================================ SIDE PANEL: AUDIT DETAIL -->
        <aside x-show="open" x-cloak
            x-transition:enter="transition ease-out duration-200" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
            x-transition:leave="transition ease-in duration-150" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full"
            class="fixed top-20 right-0 bottom-0 z-30 w-full sm:w-[26rem] bg-white border-l border-gray-200 shadow-2xl flex flex-col"
            role="complementary" aria-label="Audit Detail">

            <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100 shrink-0">
                <h2 class="text-sm font-black text-gray-900" x-text="mode === 'edit' ? 'Edit Annual Audit' : 'Audit Detail'"></h2>
                <button type="button" @click="close()" aria-label="Close" title="Close"
                    class="w-8 h-8 rounded-lg text-gray-500 hover:bg-gray-100 hover:text-gray-800 flex items-center justify-center transition">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <!-- Loading -->
            <div x-show="loading" class="flex-1 flex flex-col items-center justify-center gap-3 text-gray-500 text-sm" role="status">
                <i class="fa-solid fa-spinner fa-spin text-xl text-citilinkDarkGreen"></i>
                Loading Audit Detail...
            </div>

            <!-- Error -->
            <div x-show="!loading && error" class="flex-1 flex flex-col items-center justify-center gap-3 px-6 text-center" role="alert">
                <i class="fa-solid fa-triangle-exclamation text-2xl text-red-500"></i>
                <p class="text-sm font-semibold text-gray-800">Unable to load audit details.</p>
                <button type="button" @click="load()" class="px-4 py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg transition">Try Again</button>
            </div>

            <!-- Detail -->
            <template x-if="!loading && !error && plan && mode === 'detail'">
                <div class="flex-1 flex flex-col min-h-0">
                    <div class="flex-1 overflow-y-auto px-5 py-4 space-y-5">
                        <div x-show="savedMessage" class="bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold rounded-lg px-3 py-2">
                            <i class="fa-solid fa-circle-check mr-1"></i><span x-text="savedMessage"></span>
                        </div>

                        <div>
                            <p class="font-mono text-xs font-bold text-citilinkDarkGreen" x-text="plan.audit_id"></p>
                            <h3 class="mt-1 text-base font-extrabold text-gray-900 leading-snug" x-text="plan.title"></h3>
                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                <span class="inline-flex items-center gap-1 font-bold px-2.5 py-0.5 rounded-full text-[11px]" :class="statusStyle(plan.status).badge">
                                    <span class="w-1.5 h-1.5 rounded-full" :class="statusStyle(plan.status).dot"></span><span x-text="plan.status"></span>
                                </span>
                                <span class="inline-flex items-center gap-1 font-bold px-2.5 py-0.5 rounded-full text-[11px]" :class="priorityStyle(plan.priority).badge">
                                    <span class="w-1.5 h-1.5 rounded-full" :class="priorityStyle(plan.priority).dot"></span><span x-text="plan.priority_label"></span>
                                </span>
                            </div>
                        </div>

                        <!-- Progress Keseluruhan = Σ (bobot × penilaian ÷ 100) -->
                        <div>
                            <h4 class="text-[10px] font-bold uppercase tracking-widest text-gray-500 mb-1.5">Progress Keseluruhan</h4>
                            <div class="flex items-center justify-between text-xs mb-1.5">
                                <span class="font-semibold text-gray-600">Progress Keseluruhan</span>
                                <span class="font-black text-gray-900 tabular-nums" x-text="percent(shownProgress()) + '%'"></span>
                            </div>
                            <div class="w-full bg-gray-200 h-2 rounded-full overflow-hidden" role="progressbar" :aria-valuenow="shownProgress()" aria-valuemin="0" aria-valuemax="100" aria-label="Progress Keseluruhan">
                                <div class="h-full rounded-full transition-all" :class="shownProgress() >= 100 ? 'bg-citilinkGreen' : 'bg-blue-500'" :style="'width: ' + Math.min(100, shownProgress()) + '%'"></div>
                            </div>
                            <p class="mt-1.5 text-[10px] text-gray-500" x-show="!assessing && plan.display_progress > plan.overall_progress && plan.engagements.length" data-progress-from-engagement>
                                Mengikuti progress Audit Engagement <span class="font-mono font-semibold" x-text="plan.engagements[0]?.code"></span>
                                (tahap <span x-text="plan.engagements[0]?.stage"></span>); penilaian tahapan di bawah baru <span x-text="plan.overall_progress + '%'"></span>.
                            </p>

                            <div x-show="assessMessage" class="mt-3 bg-red-50 border border-red-200 text-red-700 text-[11px] font-semibold rounded-lg px-3 py-2" role="alert" x-text="assessMessage"></div>

                            <table class="mt-3 w-full text-[11px]">
                                <thead>
                                    <tr class="text-[10px] font-bold uppercase tracking-wider text-gray-500 border-b border-gray-200">
                                        <th class="py-1.5 pr-2 text-left font-bold">Tahapan</th>
                                        <th class="py-1.5 px-2 text-right font-bold">Bobot</th>
                                        <th class="py-1.5 px-2 text-right font-bold">Penilaian</th>
                                        <th class="py-1.5 pl-2 text-right font-bold">Progress</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <template x-for="stage in plan.assessment" :key="stage.key">
                                        <tr>
                                            <td class="py-1.5 pr-2 text-gray-800 leading-snug" x-text="stage.label"></td>
                                            <td class="py-1.5 px-2 text-right text-gray-600 tabular-nums whitespace-nowrap" x-text="percent(stage.weight) + '%'"></td>
                                            <td class="py-1.5 px-2 text-right tabular-nums">
                                                <span x-show="!assessing" :class="stage.score ? 'font-semibold text-gray-900' : 'text-gray-400'" x-text="stage.score"></span>
                                                <input x-show="assessing" type="number" min="0" max="100" step="1" x-model.number="scores[stage.key]" :aria-label="'Penilaian ' + stage.label"
                                                    class="w-16 border-gray-300 rounded-md text-[11px] text-right py-1 px-1.5 focus:border-citilinkGreen focus:ring-1 focus:ring-citilinkGreen"
                                                    :class="scoreInvalid(stage.key) ? 'border-red-400 bg-red-50' : ''">
                                            </td>
                                            <td class="py-1.5 pl-2 text-right font-semibold tabular-nums whitespace-nowrap" :class="stageProgress(stage) ? 'text-gray-900' : 'text-gray-400'" x-text="percent(stageProgress(stage)) + '%'"></td>
                                        </tr>
                                    </template>
                                </tbody>
                                <tfoot>
                                    <tr class="border-t border-gray-300 font-black text-gray-900">
                                        <td class="py-1.5 pr-2">Total</td>
                                        <td class="py-1.5 px-2 text-right tabular-nums" x-text="percent(totalWeight()) + '%'"></td>
                                        <td></td>
                                        <td class="py-1.5 pl-2 text-right tabular-nums" x-text="percent(shownTotal()) + '%'"></td>
                                    </tr>
                                </tfoot>
                            </table>

                            @if (auth()->user()->isAdministrator())
                                <div class="mt-2.5">
                                    <button type="button" x-show="!assessing" @click="startAssess()" class="px-3 py-1.5 bg-white border border-gray-300 hover:border-citilinkGreen hover:text-citilinkDarkGreen text-gray-700 text-[11px] font-bold rounded-lg transition">
                                        <i class="fa-solid fa-sliders mr-1"></i>Ubah Penilaian
                                    </button>
                                    <div x-show="assessing" class="flex items-center gap-2">
                                        <button type="button" @click="saveAssess()" :disabled="savingAssess" class="px-3 py-1.5 bg-citilinkDarkGreen hover:bg-emerald-800 disabled:opacity-60 text-white text-[11px] font-bold rounded-lg transition">
                                            <span x-text="savingAssess ? 'Menyimpan...' : 'Simpan Penilaian'"></span>
                                        </button>
                                        <button type="button" @click="cancelAssess()" :disabled="savingAssess" class="px-3 py-1.5 bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 text-[11px] font-bold rounded-lg transition">Batal</button>
                                        <span class="text-[10px] text-gray-400">Penilaian 0–100 per tahap</span>
                                    </div>
                                </div>
                            @endif
                            <p class="mt-2 text-[10px] text-gray-400 leading-snug">Progress tahap = bobot × penilaian ÷ 100. Penilaian diisi Admin; progress tidak diketik manual.</p>

                            <div class="mt-3 grid grid-cols-2 gap-3">
                                <div>
                                    <p class="text-[10px] font-bold uppercase tracking-widest text-gray-500">Current Stage</p>
                                    <p class="mt-0.5 text-xs font-bold" :class="plan.current_stage ? 'text-gray-900' : 'text-gray-400'" x-text="plan.current_stage || 'Belum dimulai'"></p>
                                </div>
                                <div>
                                    <p class="text-[10px] font-bold uppercase tracking-widest text-gray-500">Status</p>
                                    <p class="mt-0.5 text-xs font-bold text-gray-900 flex items-center gap-1.5">
                                        <span class="w-1.5 h-1.5 rounded-full" :class="statusStyle(plan.status).dot"></span><span x-text="plan.status"></span>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <dl class="divide-y divide-gray-100 border-y border-gray-100 text-xs">
                            <template x-for="row in infoRows()" :key="row[0]">
                                <div class="flex items-start justify-between gap-4 py-2.5">
                                    <dt class="text-gray-500 shrink-0" x-text="row[0]"></dt>
                                    <dd class="font-semibold text-gray-900 text-right" x-text="row[1]"></dd>
                                </div>
                            </template>
                        </dl>

                        <template x-for="section in textSections()" :key="section[0]">
                            <div>
                                <h4 class="text-[10px] font-bold uppercase tracking-widest text-gray-500 mb-1.5" x-text="section[0]"></h4>
                                <p class="text-xs leading-relaxed whitespace-pre-line" :class="section[1] ? 'text-gray-800' : 'text-gray-400 italic'" x-text="section[1] || section[2]"></p>
                            </div>
                        </template>

                        <div x-show="plan.engagements.length">
                            <h4 class="text-[10px] font-bold uppercase tracking-widest text-gray-500 mb-1.5">Audit Engagement</h4>
                            <template x-for="engagement in plan.engagements" :key="engagement.code">
                                <div class="rounded-lg border border-gray-100 p-3 mb-2">
                                    <p class="text-[11px] font-mono font-bold text-citilinkDarkGreen" x-text="engagement.code"></p>
                                    <p class="text-xs font-bold text-gray-900" x-text="engagement.title"></p>
                                    <p class="text-[11px] text-gray-500">
                                        Tahap: <strong x-text="engagement.stage"></strong> · <span x-text="engagement.status"></span>
                                        <strong class="text-gray-900 tabular-nums" x-text="engagement.progress + '%'"></strong>
                                    </p>
                                    <div class="mt-1.5 w-full bg-gray-200 h-1.5 rounded-full overflow-hidden" role="progressbar" :aria-valuenow="engagement.progress" aria-valuemin="0" aria-valuemax="100" :aria-label="'Progress ' + engagement.code">
                                        <div class="h-full rounded-full" :class="engagement.progress >= 100 ? 'bg-citilinkGreen' : 'bg-blue-500'" :style="'width: ' + engagement.progress + '%'"></div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div class="shrink-0 border-t border-gray-100 px-5 py-3 space-y-2 bg-white">
                        {{-- Edit Plan: Administrator & Penanggungjawab Annual Audit ini (plan.can_edit) --}}
                        <div class="grid gap-2" :class="plan.can_edit ? 'grid-cols-2' : 'grid-cols-1'">
                            <template x-if="plan.can_edit">
                                <button type="button" @click="startEdit()" class="py-2.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-xs font-bold rounded-lg transition flex items-center justify-center gap-1.5">
                                    <i class="fa-solid fa-pen"></i> Edit Plan
                                </button>
                            </template>
                            <template x-if="plan.urls.engagement">
                                <a :href="plan.urls.engagement" class="py-2.5 bg-white border border-gray-300 hover:bg-gray-50 text-gray-800 text-xs font-bold rounded-lg transition flex items-center justify-center gap-1.5">
                                    <i class="fa-solid fa-handshake"></i> View Engagement
                                </a>
                            </template>
                            <template x-if="!plan.urls.engagement">
                                <button type="button" disabled title="Belum ada Audit Engagement untuk rencana ini"
                                    class="py-2.5 bg-gray-50 border border-gray-200 text-gray-400 text-xs font-bold rounded-lg cursor-not-allowed flex items-center justify-center gap-1.5">
                                    <i class="fa-solid fa-handshake"></i> View Engagement
                                </button>
                            </template>
                        </div>
                        @can('manage-data')
                            <div class="flex items-center justify-between gap-2 text-[11px]">
                                <form method="POST" :action="plan.urls.destroy"
                                    :data-confirm="'Hapus Annual Audit ' + plan.audit_id + ' — ' + plan.title + '?'">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="font-bold text-red-600 hover:underline"><i class="fa-solid fa-trash-can mr-1"></i>Hapus Annual Audit</button>
                                </form>
                                <a x-show="!plan.urls.engagement" :href="plan.urls.create_engagement" class="font-bold text-citilinkDarkGreen hover:underline">+ Buat Engagement</a>
                            </div>
                        @endcan
                    </div>
                </div>
            </template>

            <!-- Edit (tetap di side panel, daftar tidak ditinggalkan) -->
            <template x-if="!loading && !error && plan && mode === 'edit'">
                <form @submit.prevent="save()" class="flex-1 flex flex-col min-h-0" novalidate>
                    <div class="flex-1 overflow-y-auto px-5 py-4 space-y-3.5">
                        <p class="font-mono text-xs font-bold text-citilinkDarkGreen" x-text="plan.audit_id"></p>

                        <div x-show="formMessage" class="bg-red-50 border border-red-200 text-red-700 text-xs font-semibold rounded-lg px-3 py-2" role="alert" x-text="formMessage"></div>

                        <div>
                            <label for="plan-title" class="{{ $labelClass }}">Program Kerja Audit (Judul Audit) <span class="text-red-500">*</span></label>
                            <input id="plan-title" type="text" x-model="form.title" maxlength="255" class="{{ $inputClass }}">
                            <p class="mt-1 text-[11px] text-red-600" x-show="fieldError('title')" x-text="fieldError('title')"></p>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label for="plan-type" class="{{ $labelClass }}">Tipe Audit <span class="text-red-500">*</span></label>
                                <select id="plan-type" x-model="form.type" class="{{ $inputClass }}">
                                    {{-- Tipe lama (mis. Financial) tetap tampil untuk rencana yang sudah memakainya --}}
                                    <template x-for="type in typeOptions()" :key="type">
                                        <option :value="type" x-text="type"></option>
                                    </template>
                                </select>
                                <p class="mt-1 text-[11px] text-red-600" x-show="fieldError('type')" x-text="fieldError('type')"></p>
                            </div>
                            <div>
                                <label for="plan-priority" class="{{ $labelClass }}">Prioritas <span class="text-red-500">*</span></label>
                                <select id="plan-priority" x-model="form.risk_level" class="{{ $inputClass }}">
                                    @foreach (AuditPlan::PRIORITIES as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                                <p class="mt-1 text-[11px] text-red-600" x-show="fieldError('risk_level')" x-text="fieldError('risk_level')"></p>
                            </div>
                        </div>

                        <div>
                            <label for="plan-division" class="{{ $labelClass }}">Group Divisi <span class="text-red-500">*</span></label>
                            <select id="plan-division" x-model="form.division_id" class="{{ $inputClass }}">
                                <option value="">Pilih Group Divisi</option>
                                {{-- Hanya Group Divisi aktif; Group Divisi lama (nonaktif) milik rencana ini tetap tampil --}}
                                @foreach ($divisions->filter->isActive() as $division)
                                    <option value="{{ $division->id }}">{{ $division->name }}</option>
                                @endforeach
                                <template x-if="plan.division && !@js($divisions->filter->isActive()->pluck('id')->values()).includes(plan.division.id)">
                                    <option :value="String(plan.division.id)" x-text="plan.division.name + ' (' + plan.division.code + ') — Nonaktif'"></option>
                                </template>
                            </select>
                            <p class="mt-1 text-[11px] text-red-600" x-show="fieldError('division_id')" x-text="fieldError('division_id')"></p>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label for="plan-year" class="{{ $labelClass }}">Tahun <span class="text-red-500">*</span></label>
                                <select id="plan-year" x-model="form.fiscal_year" class="{{ $inputClass }}">
                                    @foreach (AuditPlan::yearOptions() as $year)
                                        <option value="{{ $year }}">{{ $year }}</option>
                                    @endforeach
                                </select>
                                <p class="mt-1 text-[10px] text-gray-400" x-show="form.fiscal_year && Number(form.fiscal_year) !== Number(plan.fiscal_year)">Audit ID akan diganti ke nomor tahun ini.</p>
                                <p class="mt-1 text-[11px] text-red-600" x-show="fieldError('fiscal_year')" x-text="fieldError('fiscal_year')"></p>
                            </div>
                            <div>
                                <label for="plan-status" class="{{ $labelClass }}">Status <span class="text-red-500">*</span></label>
                                <select id="plan-status" x-model="form.status" class="{{ $inputClass }}">
                                    @foreach (AuditPlan::STATUSES as $status)
                                        <option value="{{ $status }}">{{ $status }}</option>
                                    @endforeach
                                </select>
                                <p class="mt-1 text-[11px] text-red-600" x-show="fieldError('status')" x-text="fieldError('status')"></p>
                            </div>
                        </div>

                        <div x-show="plan.can_change_penanggungjawab">
                            <label for="plan-penanggungjawab" class="{{ $labelClass }}">Penanggungjawab <span class="text-red-500">*</span></label>
                            <select id="plan-penanggungjawab" x-model="form.penanggungjawab_id" class="{{ $inputClass }}">
                                <option value="">Pilih Penanggungjawab</option>
                                @foreach ($penanggungjawabOptions as $option)
                                    <option value="{{ $option->id }}">{{ $option->formatted_name }}</option>
                                @endforeach
                                {{-- Penanggungjawab lama yang sudah keluar dari daftar tetap tampil --}}
                                <template x-if="plan.penanggungjawab_id && !@js($penanggungjawabOptions->pluck('id')).includes(plan.penanggungjawab_id)">
                                    <option :value="String(plan.penanggungjawab_id)" x-text="plan.penanggungjawab"></option>
                                </template>
                            </select>
                            <p class="mt-1 text-[10px] text-gray-400">Dipilih dari daftar Penanggungjawab; hanya Administrator yang dapat menggantinya.</p>
                            <p class="mt-1 text-[11px] text-red-600" x-show="fieldError('penanggungjawab_id')" x-text="fieldError('penanggungjawab_id')"></p>
                        </div>
                        <div x-show="!plan.can_change_penanggungjawab" class="text-xs">
                            <p class="{{ $labelClass }}">Penanggungjawab</p>
                            <p class="px-3 py-2 rounded-lg bg-gray-50 border border-gray-200 text-gray-700" x-text="plan.penanggungjawab || 'Belum ditetapkan'"></p>
                        </div>

                        <div>
                            <label for="plan-penyelia" class="{{ $labelClass }}">Penyelia</label>
                            {{-- Belum ditetapkan: isian oranye terang; Penanggungjawab diberi notifikasi untuk memilih Penyelia --}}
                            <select id="plan-penyelia" x-model="form.penyelia_id" class="{{ $inputClass }}" data-penyelia-empty
                                :class="!form.penyelia_id ? '!bg-orange-200 !border-orange-500 !text-orange-900 font-semibold' : ''">
                                <option value="">Belum ditetapkan</option>
                                @foreach ($penyeliaOptions as $option)
                                    <option value="{{ $option->id }}">{{ $option->formatted_name }}</option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-[10px] font-semibold text-orange-700" x-show="!form.penyelia_id"><i class="fa-solid fa-bell mr-1"></i>Penyelia belum ditetapkan — Penanggungjawab diberi notifikasi untuk memilih Penyelia.</p>
                            <p class="mt-1 text-[10px] text-gray-400">Hanya Penyelia yang dipilih di sini yang dapat membuat SPT dari Annual Audit ini.</p>
                            <p class="mt-1 text-[11px] text-red-600" x-show="fieldError('penyelia_id')" x-text="fieldError('penyelia_id')"></p>
                        </div>

                        <p class="text-[11px] text-gray-500 bg-gray-50 border border-gray-200 rounded-lg px-3 py-2">
                            <i class="fa-solid fa-circle-info mr-1"></i>Progress Keseluruhan (<span x-text="plan.overall_progress + '%'"></span>) dihitung otomatis dari bobot dan penilaian tahapan audit, tidak diisi manual.
                        </p>

                        <div>
                            <label for="plan-remarks" class="{{ $labelClass }}">Catatan</label>
                            <textarea id="plan-remarks" rows="2" x-model="form.remarks" maxlength="5000" class="{{ $inputClass }} leading-relaxed"></textarea>
                        </div>
                    </div>

                    <div class="shrink-0 border-t border-gray-100 px-5 py-3 grid grid-cols-2 gap-2 bg-white">
                        <button type="button" @click="cancelEdit()" :disabled="saving" class="py-2.5 bg-white border border-gray-300 hover:bg-gray-50 text-gray-800 text-xs font-bold rounded-lg transition">Cancel</button>
                        <button type="submit" :disabled="saving" class="py-2.5 bg-citilinkDarkGreen hover:bg-emerald-800 disabled:opacity-60 text-white text-xs font-bold rounded-lg transition flex items-center justify-center gap-1.5">
                            <i class="fa-solid" :class="saving ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i>
                            <span x-text="saving ? 'Saving...' : 'Save Changes'"></span>
                        </button>
                    </div>
                </form>
            </template>
        </aside>
    </div>

    <script>
        window.auditPlanPanel = function (config) {
            return {
                config,
                open: false,
                loading: false,
                error: false,
                plan: null,
                planId: null,
                mode: 'detail',
                form: {},
                formErrors: {},
                formMessage: '',
                saving: false,
                savedMessage: '',
                assessing: false,
                savingAssess: false,
                assessMessage: '',
                scores: {},
                requestToken: 0,

                init() {
                    if (config.openId) {
                        this.show(config.openId, config.editMode);
                    }
                },

                detailUrl(id) {
                    return config.showUrl.replace('__ID__', id);
                },

                // Buka side panel dan ambil detail dari backend; daftar tidak dimuat ulang
                async show(id, edit = false) {
                    this.open = true;
                    this.planId = id;
                    this.mode = 'detail';
                    this.savedMessage = '';
                    this.cancelAssess();
                    this.syncAddress(id);
                    await this.load();

                    if (edit && this.plan && this.plan.can_edit) {
                        this.startEdit();
                    }
                },

                async load() {
                    const token = ++this.requestToken;
                    this.loading = true;
                    this.error = false;
                    this.plan = null;

                    try {
                        const response = await fetch(this.detailUrl(this.planId), {
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        });
                        if (!response.ok) throw new Error('HTTP ' + response.status);
                        const data = await response.json();
                        if (token !== this.requestToken) return; // sudah digantikan oleh klik View berikutnya
                        this.plan = data.plan;
                    } catch (exception) {
                        if (token !== this.requestToken) return;
                        this.error = true;
                    } finally {
                        if (token === this.requestToken) this.loading = false;
                    }
                },

                close() {
                    if (!this.open) return;
                    this.open = false;
                    this.mode = 'detail';
                    this.assessing = false;
                    this.requestToken++;
                    this.syncAddress(null);
                },

                // Simpan ID yang sedang dibuka di alamat (tanpa reload) agar dapat dibagikan / di-refresh
                syncAddress(id) {
                    const url = new URL(window.location.href);
                    url.searchParams.delete('edit');
                    id ? url.searchParams.set('detail', id) : url.searchParams.delete('detail');
                    window.history.replaceState({}, '', url);
                },

                statusStyle(status) {
                    return config.palette.status[status] || config.palette.fallback;
                },

                priorityStyle(priority) {
                    return config.palette.priority[priority] || config.palette.fallback;
                },

                infoRows() {
                    const plan = this.plan;

                    return [
                        ['Tahun', plan.fiscal_year || '-'],
                        ['Group Divisi', plan.division ? plan.division.name + ' (' + plan.division.code + ')' : '-'],
                        ['Tipe Audit', plan.type || '-'],
                        ['Prioritas', plan.priority_label || '-'],
                        ['Penanggungjawab', plan.penanggungjawab || 'Belum ditetapkan'],
                        ['Penyelia', plan.penyelia || 'Belum ditetapkan'],
                    ];
                },

                // ---- Progress Keseluruhan: Σ (bobot × penilaian ÷ 100)

                // Angka tanpa desimal berlebih, koma sebagai pemisah desimal (mis. 6,6)
                percent(value) {
                    return String(Math.round(Number(value || 0) * 10) / 10).replace('.', ',');
                },

                // Penilaian yang sedang ditampilkan: isian form saat mengubah, selain itu nilai tersimpan
                stageScore(stage) {
                    if (!this.assessing) return stage.score;
                    const value = Number(this.scores[stage.key]);

                    return Number.isFinite(value) ? Math.max(0, Math.min(100, value)) : 0;
                },

                stageProgress(stage) {
                    return stage.weight * this.stageScore(stage) / 100;
                },

                totalWeight() {
                    return this.plan.assessment.reduce((sum, stage) => sum + Number(stage.weight), 0);
                },

                // Angka utama (sama dengan kolom Progress pada daftar): tertinggi antara penilaian tahapan dan
                // progress Audit Engagement; saat penilaian diubah, mengikuti pratinjau isian
                shownProgress() {
                    return this.assessing ? this.shownTotal() : this.plan.display_progress;
                },

                // Saat tidak mengubah: angka resmi dari backend. Saat mengubah: pratinjau dari isian form.
                shownTotal() {
                    if (!this.assessing) return this.plan.overall_progress;

                    return Math.round(this.plan.assessment.reduce((sum, stage) => sum + this.stageProgress(stage), 0));
                },

                scoreInvalid(key) {
                    const raw = this.scores[key];
                    const value = Number(raw);

                    return raw === '' || raw === null || !Number.isInteger(value) || value < 0 || value > 100;
                },

                startAssess() {
                    this.scores = Object.fromEntries(this.plan.assessment.map(stage => [stage.key, stage.score]));
                    this.assessMessage = '';
                    this.savedMessage = '';
                    this.assessing = true;
                },

                cancelAssess() {
                    this.assessing = false;
                    this.assessMessage = '';
                },

                async saveAssess() {
                    if (this.plan.assessment.some(stage => this.scoreInvalid(stage.key))) {
                        this.assessMessage = 'Penilaian setiap tahap harus berupa angka bulat 0–100.';
                        return;
                    }

                    this.savingAssess = true;
                    this.assessMessage = '';

                    try {
                        const response = await fetch(this.plan.urls.assessment, {
                            method: 'PATCH',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': config.csrf,
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify({ scores: this.scores }),
                        });
                        const data = await response.json().catch(() => ({}));

                        if (response.status === 422) {
                            this.assessMessage = Object.values(data.errors || {}).flat()[0] || 'Penilaian tidak valid.';
                            return;
                        }
                        if (!response.ok) throw new Error('HTTP ' + response.status);

                        this.plan = data.plan;
                        this.assessing = false;
                        this.savedMessage = data.message;

                        // Progress bar pada baris daftar ikut diperbarui tanpa memuat ulang halaman
                        const row = document.querySelector('[data-plan-row="' + this.plan.id + '"]');
                        if (row && data.row) row.outerHTML = data.row;
                    } catch (exception) {
                        this.assessMessage = 'Penilaian gagal disimpan. Silakan coba lagi.';
                    } finally {
                        this.savingAssess = false;
                    }
                },

                textSections() {
                    return [
                        ['Catatan', this.plan.remarks, 'Tidak ada catatan.'],
                    ];
                },

                startEdit() {
                    const plan = this.plan;
                    const value = date => (date ? date.value : '');

                    this.form = {
                        title: plan.title || '',
                        fiscal_year: plan.fiscal_year ? String(plan.fiscal_year) : '',
                        type: plan.type || '',
                        risk_level: plan.priority || '',
                        division_id: plan.division_id ? String(plan.division_id) : '',
                        status: plan.status || '',
                        penyelia_id: plan.penyelia_id ? String(plan.penyelia_id) : '',
                        remarks: plan.remarks || '',
                    };
                    // Penanggungjawab hanya dikirim (dan dapat diganti) oleh Administrator
                    if (plan.can_change_penanggungjawab) {
                        this.form.penanggungjawab_id = plan.penanggungjawab_id ? String(plan.penanggungjawab_id) : '';
                    }
                    this.formErrors = {};
                    this.formMessage = '';
                    this.savedMessage = '';
                    this.mode = 'edit';
                    // Setelah form tampil, terapkan ulang nilainya agar dropdown memilih opsi yang benar
                    this.$nextTick(() => { this.form = { ...this.form }; });
                },

                typeOptions() {
                    const types = [...config.types];
                    if (this.plan && this.plan.type && !types.includes(this.plan.type)) types.push(this.plan.type);

                    return types;
                },

                cancelEdit() {
                    this.mode = 'detail';
                    this.formErrors = {};
                    this.formMessage = '';
                },

                fieldError(field) {
                    return this.formErrors[field] ? this.formErrors[field][0] : '';
                },

                async save() {
                    this.saving = true;
                    this.formErrors = {};
                    this.formMessage = '';

                    try {
                        const response = await fetch(this.plan.urls.update, {
                            method: 'PUT',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': config.csrf,
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify(this.form),
                        });
                        const data = await response.json().catch(() => ({}));

                        if (response.status === 422) {
                            this.formErrors = data.errors || {};
                            this.formMessage = 'Periksa kembali isian yang ditandai.';
                            return;
                        }
                        if (!response.ok) throw new Error('HTTP ' + response.status);

                        this.plan = data.plan;
                        this.mode = 'detail';
                        this.savedMessage = data.message;

                        // Perbarui baris pada daftar tanpa memuat ulang halaman
                        const row = document.querySelector('[data-plan-row="' + this.plan.id + '"]');
                        if (row && data.row) row.outerHTML = data.row;
                    } catch (exception) {
                        this.formMessage = 'Perubahan gagal disimpan. Silakan coba lagi.';
                    } finally {
                        this.saving = false;
                    }
                },
            };
        };
    </script>
</x-app-layout>
