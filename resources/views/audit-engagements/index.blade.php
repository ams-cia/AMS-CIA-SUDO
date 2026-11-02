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

    <div x-data="{ search: '', status: 'All',
            matches(el) {
                const q = this.search.trim().toLowerCase();
                return (this.status === 'All' || el.dataset.status === this.status)
                    && (!q || el.dataset.search.includes(q));
            } }" class="space-y-4">

        <!-- Pencarian & filter status -->
        <div class="flex flex-wrap items-center gap-2">
            <div class="relative w-full sm:w-80">
                <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                <input type="search" x-model="search" placeholder="Cari kode, judul, Group Divisi, lead auditor..."
                    class="w-full pl-9 pr-3 py-2 bg-white border border-gray-200 rounded-lg text-sm focus:border-citilinkGreen focus:ring-citilinkGreen">
            </div>
            @foreach ($counts as $label => $count)
                <button type="button" @click="status = '{{ $label }}'"
                    class="px-4 py-2 rounded-lg text-sm font-semibold border transition inline-flex items-center gap-1.5"
                    :class="status === '{{ $label }}' ? 'bg-citilinkDarkGreen text-white border-citilinkDarkGreen' : 'bg-white text-gray-600 border-gray-200 hover:border-citilinkGreen'">
                    {{ $label }} <span class="text-[11px] opacity-70">({{ $count }})</span>
                </button>
            @endforeach
        </div>

        @forelse ($engagements as $engagement)
            @php
                $searchText = strtolower(implode(' ', [
                    $engagement->engagement_code, $engagement->auditPlan?->nomor_pkpt, $engagement->title,
                    $engagement->department?->name, $engagement->lead?->name, $engagement->current_stage,
                    $engagement->spt?->nomor_surat,
                ]));
            @endphp
            <a href="{{ route('audit-engagements.show', $engagement) }}" x-show="matches($el)"
                data-status="{{ $engagement->status }}" data-search="{{ $searchText }}"
                class="block bg-white rounded-xl border border-gray-200 shadow-sm hover:shadow-md hover:border-citilinkGreen/60 transition p-5">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-[11px] font-mono">
                            <span class="font-bold text-citilinkDarkGreen">{{ $engagement->engagement_code }}</span>
                            @if ($engagement->auditPlan)
                                <span class="text-gray-300 mx-1">•</span><span class="text-gray-500">{{ $engagement->auditPlan->nomor_pkpt }}</span>
                            @endif
                            @if ($engagement->spt)
                                <span class="text-gray-300 mx-1">•</span><span class="text-gray-500">{{ $engagement->spt->nomor_surat }}</span>
                            @endif
                        </p>
                        <h3 class="mt-1 text-base font-black text-gray-900">{{ $engagement->title }}</h3>
                        <p class="mt-1 text-xs text-gray-500 flex flex-wrap gap-x-4 gap-y-1">
                            <span>Group Divisi: <span class="text-gray-700 font-medium">{{ $engagement->department->name ?? '-' }}</span></span>
                            <span>Lead: <span class="text-gray-700 font-medium">{{ $engagement->lead->name ?? '-' }}</span></span>
                            <span>Period: <span class="text-gray-700 font-medium">{{ $engagement->start_date->format('Y-m-d') }} — {{ $engagement->end_date->format('Y-m-d') }}</span></span>
                        </p>
                    </div>
                    @include('audit-engagements.partials.status-badge', ['status' => $engagement->status])
                </div>

                <p class="mt-4 mb-2 text-[10px] font-bold tracking-wider text-gray-400 uppercase">Audit Lifecycle</p>
                @include('audit-engagements.partials.lifecycle', ['engagement' => $engagement])
                <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                    @php $currentMeta = \App\Models\AuditEngagement::stageMeta($engagement->current_stage); @endphp
                    <p class="text-xs font-bold text-gray-900">Current Stage: {{ $engagement->current_stage === \App\Models\AuditEngagement::CLOSED ? 'Closed' : $currentMeta['label'].' ('.$currentMeta['code'].')' }}</p>
                    @if ($engagement->procedures_count)
                        <p class="text-[11px] text-gray-500"><i class="fa-solid fa-list-check mr-1"></i> Audit Program: {{ $engagement->done_procedures_count }}/{{ $engagement->procedures_count }} prosedur selesai</p>
                    @endif
                </div>
            </a>
        @empty
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm py-14 text-center">
                <i class="fa-solid fa-handshake text-3xl text-gray-300 mb-3 block"></i>
                <p class="text-sm font-bold text-gray-700">Belum ada Audit Engagement</p>
                <p class="text-xs text-gray-500 mt-1">Buat engagement dari Annual Audit untuk mulai memantau siklus audit.</p>
                @can('manage-data')
                    <a href="{{ route('audit-engagements.create') }}" class="mt-3 inline-block text-xs font-bold text-citilinkDarkGreen hover:underline">+ New Engagement</a>
                @endcan
            </div>
        @endforelse
    </div>
</x-app-layout>
