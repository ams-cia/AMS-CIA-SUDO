@use('App\Models\AuditEngagement')
<x-app-layout>
    <x-feature-banner
        badge="AUDIT LIFECYCLE"
        icon="fa-solid fa-handshake"
        title="Audit Engagement"
        description="Pantau siklus hidup setiap penugasan audit dari Planning hingga Closed, terhubung dengan Annual Audit, SPT, Audit Program, Temuan, LHP, dan Tindak Lanjut."
    >
        @can('manage-data')
            <x-slot name="actions">
                <a href="{{ route('audit-engagements.create') }}" class="px-4 py-2.5 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl shadow-md transition flex items-center gap-2">
                    <i class="fa-solid fa-plus"></i> New Engagement
                </a>
            </x-slot>
        @endcan
    </x-feature-banner>

    @if (session('status'))
        <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2 text-sm">
            <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
        </div>
    @endif

    @php
        $total = $counts['All'] ?? 0;
        $avgProgress = $engagements->count() ? (int) round($engagements->avg(fn ($e) => $e->progress)) : 0;
        $procTotal = (int) $engagements->sum('procedures_count');
        $procDone = (int) $engagements->sum('done_procedures_count');
        $share = fn ($value) => $total ? (int) round($value / $total * 100) : 0;
        $statusTones = ['Planned' => 'aa-tone-amber', 'In Progress' => 'aa-tone-blue', 'Closed' => 'aa-tone-green'];
        $statusIcons = ['Planned' => 'fa-calendar-plus', 'In Progress' => 'fa-person-running', 'Closed' => 'fa-flag-checkered'];
        $statusStripes = ['Planned' => 'border-l-amber-400', 'In Progress' => 'border-l-blue-500', 'Closed' => 'border-l-emerald-500'];
        $ringLength = 2 * M_PI * 22;
        $fmt = fn ($date) => $date ? $date->locale('id')->translatedFormat('d M Y') : '-';
    @endphp

    <div x-data="engagementList()" class="ams-aa3d ams-list3d ams-eng3d space-y-6">
        {{-- Ringkasan 3D: klik kartu status untuk menyaring --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 2xl:grid-cols-5 gap-4">
            <x-list3d.kpi tone="aa-tone-brand" label="Total Engagement" :value="$total" icon="fa-handshake"
                :hint="$engagements->pluck('department_id')->filter()->unique()->count().' Group Divisi'" :bar="$total ? 100 : 0"
                x-on:click="status = 'All'" active="status === 'All'" />
            @foreach (AuditEngagement::STATUSES as $index => $label)
                <x-list3d.kpi :tone="$statusTones[$label] ?? 'aa-tone-slate'" :label="$label" :value="$counts[$label] ?? 0" :icon="$statusIcons[$label] ?? 'fa-circle'"
                    :hint="$share($counts[$label] ?? 0).'% dari seluruh engagement'" :bar="$share($counts[$label] ?? 0)" :delay="($index + 1) * 60"
                    x-on:click="status = status === '{{ $label }}' ? 'All' : '{{ $label }}'" active="status === '{{ $label }}'" />
            @endforeach
            <x-list3d.hero title="Rata-rata Progress" icon="fa-route" :percent="$avgProgress" :value="$counts['In Progress'] ?? 0"
                spread-title="Sebaran Status Engagement"
                :spread="[['Closed', $counts['Closed'] ?? 0, 'bg-lime-300'], ['In Progress', $counts['In Progress'] ?? 0, 'bg-sky-300'], ['Planned', $counts['Planned'] ?? 0, 'bg-amber-300']]">
                <p>engagement sedang berjalan</p>
                <p class="text-white/70">Prosedur AP selesai {{ $procDone }}/{{ $procTotal }}</p>
            </x-list3d.hero>
        </div>

        <div class="aa-card overflow-hidden" style="animation-delay: 300ms">
            {{-- Panel filter --}}
            <div class="aa-table-head p-4 space-y-3.5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="font-bold text-gray-800 text-sm flex items-center gap-2.5"><span class="aa-icon aa-icon-sm aa-tone-brand"><i class="fa-solid fa-route"></i></span> Siklus Audit Engagement</h3>
                    <span class="px-2.5 py-1 rounded-full bg-white/80 border border-gray-200 text-[11px] font-semibold text-gray-600 shadow-sm"><i class="fa-solid fa-list-ol mr-1 text-citilinkDarkGreen"></i>Menampilkan <strong class="text-gray-700" x-text="matches.length">{{ $total }}</strong> dari {{ $total }} engagement</span>
                </div>
                <div class="flex flex-col lg:flex-row gap-3">
                    <div class="relative flex-1">
                        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                        <input type="search" x-model="search" placeholder="Cari kode, judul, Group Divisi, lead auditor..." aria-label="Cari engagement"
                            class="w-full pl-8 border border-gray-200 rounded-lg text-xs py-2 focus:ring-1 focus:ring-citilinkGreen focus:border-citilinkGreen">
                    </div>
                    <button type="button" @click="search = ''; status = 'All'" :disabled="!(search || status !== 'All')" title="Hapus pencarian & filter"
                        class="lg:w-32 min-h-[2.5rem] inline-flex items-center justify-center gap-1.5 px-4 bg-white border rounded-xl text-xs font-bold transition"
                        :class="search || status !== 'All' ? 'border-gray-300 text-gray-700 hover:border-red-300 hover:text-red-600' : 'border-gray-200 text-gray-400 cursor-default'">
                        <i class="fa-solid fa-xmark"></i> Reset
                    </button>
                </div>
                <div class="aa-tabs-fill flex flex-wrap items-center gap-1.5" role="tablist" aria-label="Filter status engagement">
                    <span class="aa-tabs-label text-[10px] font-bold uppercase tracking-wider text-gray-400">Status</span>
                    @foreach ($counts as $label => $count)
                        <button type="button" @click="status = '{{ $label }}'" role="tab" :aria-selected="status === '{{ $label }}'"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-[11px] font-bold border transition">
                            <i class="fa-solid {{ $label === 'All' ? 'fa-layer-group' : ($statusIcons[$label] ?? 'fa-circle') }} text-[10px]"></i> {{ $label === 'All' ? 'Semua' : $label }} <span>{{ $count }}</span>
                        </button>
                    @endforeach
                </div>
            </div>

            {{-- Daftar engagement (10 per halaman) --}}
            <div data-pager-rows>
                @foreach ($engagements as $engagement)
                    @php
                        $searchText = strtolower(implode(' ', [
                            $engagement->engagement_code, $engagement->auditPlan?->nomor_pkpt, $engagement->title,
                            $engagement->department?->name, $engagement->lead?->name, $engagement->current_stage,
                            $engagement->spt?->nomor_surat,
                        ]));
                        $progress = max(0, min(100, (int) $engagement->progress));
                        $currentMeta = AuditEngagement::stageMeta($engagement->current_stage);
                        $isClosed = $engagement->current_stage === AuditEngagement::CLOSED;
                        $procPct = $engagement->procedures_count ? (int) round($engagement->done_procedures_count / $engagement->procedures_count * 100) : 0;
                    @endphp
                    <a href="{{ route('audit-engagements.show', $engagement) }}"
                        data-status="{{ $engagement->status }}" data-search="{{ $searchText }}"
                        class="eng-row aa-row block border-l-4 {{ $statusStripes[$engagement->status] ?? 'border-l-gray-300' }} border-b border-b-gray-100 p-5">
                        <div class="flex flex-wrap items-start gap-4">
                            <span class="aa-icon {{ $statusTones[$engagement->status] ?? 'aa-tone-slate' }}" aria-hidden="true"><i class="fa-solid {{ $statusIcons[$engagement->status] ?? 'fa-handshake' }}"></i></span>
                            <div class="flex-1 min-w-[16rem]">
                                <p class="flex flex-wrap items-center gap-1.5 text-[11px]">
                                    <span class="aa-id">{{ $engagement->engagement_code }}</span>
                                    @if ($engagement->auditPlan)
                                        <span class="px-1.5 py-0.5 rounded-md bg-lime-50 border border-lime-200 text-lime-800 font-mono font-bold"><i class="fa-solid fa-calendar-check mr-1"></i>{{ $engagement->auditPlan->nomor_pkpt }}</span>
                                    @endif
                                    @if ($engagement->spt)
                                        <span class="px-1.5 py-0.5 rounded-md bg-sky-50 border border-sky-100 text-sky-800 font-mono"><i class="fa-solid fa-file-signature mr-1"></i>{{ $engagement->spt->nomor_surat }}</span>
                                    @endif
                                </p>
                                <h3 class="mt-1.5 text-base font-black text-gray-900 leading-snug eng-row-title">{{ $engagement->title }}</h3>
                                <p class="mt-1 text-xs text-gray-500 flex flex-wrap gap-x-4 gap-y-1">
                                    <span><i class="fa-solid fa-building mr-1 text-gray-400"></i>Group Divisi: <span class="text-gray-700 font-medium">{{ $engagement->department->name ?? '-' }}</span></span>
                                    <span><i class="fa-solid fa-user-tie mr-1 text-gray-400"></i>Lead: <span class="text-gray-700 font-medium">{{ $engagement->lead->name ?? '-' }}</span></span>
                                    <span><i class="fa-regular fa-calendar mr-1 text-gray-400"></i>Periode: <span class="text-gray-700 font-medium">{{ $fmt($engagement->start_date) }} — {{ $fmt($engagement->end_date) }}</span></span>
                                </p>
                            </div>
                            <div class="flex items-center gap-3">
                                <div class="eng-ring" title="Progress engagement {{ $progress }}%">
                                    <svg viewBox="0 0 56 56" class="w-14 h-14 -rotate-90">
                                        <circle cx="28" cy="28" r="22" class="eng-ring-track" fill="none" stroke-width="6"></circle>
                                        <circle cx="28" cy="28" r="22" class="eng-ring-bar" fill="none" stroke-width="6" stroke-linecap="round"
                                            stroke-dasharray="{{ round($ringLength, 2) }}" stroke-dashoffset="{{ round($ringLength * (1 - $progress / 100), 2) }}"></circle>
                                    </svg>
                                    <span class="eng-ring-label !text-[.8rem]">{{ $progress }}<small>%</small></span>
                                </div>
                                <div class="flex flex-col items-end gap-1.5">
                                    @include('audit-engagements.partials.status-badge', ['status' => $engagement->status])
                                    <span class="eng-open">Detail <i class="fa-solid fa-arrow-right"></i></span>
                                </div>
                            </div>
                        </div>

                        <div class="mt-4 eng-stepper-well !py-3">
                            @include('audit-engagements.partials.lifecycle', ['engagement' => $engagement])
                        </div>
                        <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                            <p class="text-xs font-bold text-gray-900 inline-flex items-center gap-2">
                                <span class="eng-stage-dot {{ $isClosed ? 'is-closed' : '' }}"></span>
                                Current Stage: {{ $isClosed ? 'Closed' : $currentMeta['label'].' ('.$currentMeta['code'].')' }}
                            </p>
                            @if ($engagement->procedures_count)
                                <div class="flex items-center gap-2 text-[11px] text-gray-500">
                                    <i class="fa-solid fa-list-check"></i> Audit Program: {{ $engagement->done_procedures_count }}/{{ $engagement->procedures_count }} prosedur selesai
                                    <span class="aa-bar !min-w-[5rem] w-20"><span class="aa-bar-fill block bg-gradient-to-r from-emerald-400 to-citilinkDarkGreen" style="width: {{ $procPct }}%"></span></span>
                                </div>
                            @endif
                        </div>
                    </a>
                @endforeach
            </div>

            @if ($engagements->isEmpty())
                <div class="py-14 text-center">
                    <span class="aa-icon aa-tone-slate mb-3"><i class="fa-solid fa-handshake"></i></span>
                    <p class="text-sm font-bold text-gray-700">Belum ada Audit Engagement</p>
                    <p class="text-xs text-gray-500 mt-1">Buat engagement dari Annual Audit untuk mulai memantau siklus audit.</p>
                    @can('manage-data')
                        <a href="{{ route('audit-engagements.create') }}" class="mt-3 inline-block text-xs font-bold text-citilinkDarkGreen hover:underline">+ New Engagement</a>
                    @endcan
                </div>
            @else
                <div x-show="matches.length === 0" x-cloak class="py-14 text-center text-gray-400 text-sm">
                    <span class="aa-icon aa-tone-slate mb-3"><i class="fa-solid fa-magnifying-glass"></i></span>
                    <p>Tidak ada engagement yang cocok dengan pencarian / filter.</p>
                </div>
            @endif

            <x-table-pager items="matches" label="engagement" />
        </div>
    </div>

    <script>
        // Kartu engagement dirender server; pencarian + filter status + 10 per halaman (sama seperti amsRowTable)
        window.engagementList = function () {
            return {
                search: '',
                status: 'All',
                rows: [],
                pager: window.amsPager(),

                init() {
                    const body = this.$el.querySelector('[data-pager-rows]');
                    this.rows = body ? Array.from(body.children) : [];
                    window.Alpine.effect(() => this.render());
                },

                get matches() {
                    const q = this.search.trim().toLowerCase();

                    return this.rows.filter(el => (this.status === 'All' || el.dataset.status === this.status)
                        && (!q || el.dataset.search.includes(q)));
                },

                render() {
                    const visible = new Set(this.pager.slice(this.matches));
                    this.rows.forEach(el => { el.style.display = visible.has(el) ? '' : 'none'; });
                },
            };
        };
    </script>
</x-app-layout>
