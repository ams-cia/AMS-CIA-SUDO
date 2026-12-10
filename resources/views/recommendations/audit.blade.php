{{--
    Detail seluruh rekomendasi satu audit (REC-YYYY-NNN): ringkasan status audit, lalu setiap sub rekomendasi
    (REC-YYYY-NNN-NN) lengkap. Ubah status / bukti tetap di detail masing-masing sub rekomendasi.
--}}
@use('App\Models\Recommendation')
<x-app-layout>
    @php
        $total = $recommendations->count();
        $statusMeta = [
            'Open' => ['badge' => 'bg-sky-50 text-sky-700 border-sky-200', 'dot' => 'bg-sky-500', 'bar' => 'border-l-sky-400', 'icon' => 'fa-circle-dot', 'text' => 'text-sky-600', 'top' => 'border-t-sky-500'],
            'In Progress' => ['badge' => 'bg-amber-50 text-amber-700 border-amber-200', 'dot' => 'bg-amber-500', 'bar' => 'border-l-amber-400', 'icon' => 'fa-hourglass-half', 'text' => 'text-amber-600', 'top' => 'border-t-amber-500'],
            'Overdue' => ['badge' => 'bg-red-50 text-red-700 border-red-200', 'dot' => 'bg-red-500', 'bar' => 'border-l-red-400', 'icon' => 'fa-triangle-exclamation', 'text' => 'text-red-600', 'top' => 'border-t-red-500'],
            'Closed' => ['badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'dot' => 'bg-emerald-500', 'bar' => 'border-l-emerald-400', 'icon' => 'fa-circle-check', 'text' => 'text-emerald-600', 'top' => 'border-t-emerald-500'],
        ];
        $levelClasses = [
            'Extreme' => 'bg-red-50 text-red-700 border-red-200',
            'High' => 'bg-orange-50 text-orange-700 border-orange-200',
            'Medium' => 'bg-amber-50 text-amber-800 border-amber-200',
            'Low' => 'bg-green-50 text-green-700 border-green-200',
        ];
        $levelDots = ['Extreme' => 'bg-red-500', 'High' => 'bg-orange-500', 'Medium' => 'bg-amber-500', 'Low' => 'bg-green-500'];
    @endphp

    <x-feature-banner
        :badge="'REKOMENDASI AUDIT · ' . $code"
        icon="fa-regular fa-lightbulb"
        :title="$title"
        :description="collect([$spt?->nomor_surat ? 'SPT '.$spt->nomor_surat : null, $dts, $department, $total.' rekomendasi'])->filter()->implode(' · ')"
    >
        <x-slot name="actions">
            <a href="{{ route('recommendations.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
        </x-slot>
    </x-feature-banner>

    {{-- Ringkasan status rekomendasi audit --}}
    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-4 mb-6" data-rec-audit-stats>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 border-t-4 border-t-citilinkDarkGreen p-4">
            <p class="text-3xl font-black text-citilinkDarkGreen">{{ $total }}</p>
            <p class="mt-1 text-[11px] font-bold uppercase tracking-wider text-gray-500"><i class="fa-regular fa-lightbulb mr-1"></i> Total</p>
        </div>
        @foreach (Recommendation::DISPLAY_STATUSES as $key)
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 border-t-4 {{ $statusMeta[$key]['top'] }} p-4">
                <p class="text-3xl font-black {{ $statusMeta[$key]['text'] }}">{{ $counts[$key] }}</p>
                <p class="mt-1 text-[11px] font-bold uppercase tracking-wider text-gray-500"><i class="fa-solid {{ $statusMeta[$key]['icon'] }} mr-1"></i> {{ $key }}</p>
            </div>
        @endforeach
        <div class="col-span-2 md:col-span-1 bg-gradient-to-br from-citilinkDarkGreen to-emerald-700 rounded-xl shadow-sm p-4 text-white">
            <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-100">Implementasi</p>
            <p class="mt-1 text-3xl font-black">{{ $closedRate }}%</p>
            <div class="mt-2 h-1.5 rounded-full bg-white/20 overflow-hidden">
                <div class="h-full bg-citilinkGreen" style="width: {{ $closedRate }}%"></div>
            </div>
            <p class="mt-1.5 text-[10px] text-emerald-100">{{ $counts['Closed'] }} dari {{ $total }} rekomendasi Closed</p>
        </div>
    </div>

    {{-- Informasi audit --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm mb-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-px bg-gray-100 overflow-hidden text-sm">
        <div class="bg-white px-5 py-3">
            <p class="text-[10px] font-bold uppercase tracking-wider text-gray-400">ID Recommendations</p>
            <p class="mt-0.5 font-mono font-bold text-citilinkDarkGreen">{{ $code }}</p>
        </div>
        <div class="bg-white px-5 py-3">
            <p class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Nomor SPT</p>
            <p class="mt-0.5 font-mono text-xs font-semibold text-gray-800">{{ $spt?->nomor_surat ?? '-' }}</p>
        </div>
        <div class="bg-white px-5 py-3">
            <p class="text-[10px] font-bold uppercase tracking-wider text-gray-400">DTS</p>
            @if ($dtsUrl)
                <a href="{{ $dtsUrl }}" class="mt-0.5 inline-flex items-center gap-1.5 font-mono text-xs font-bold text-citilinkDarkGreen hover:underline">{{ $dts }} <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i></a>
            @else
                <p class="mt-0.5 font-mono text-xs text-gray-800">{{ $dts ?? '-' }}</p>
            @endif
        </div>
        <div class="bg-white px-5 py-3">
            <p class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Engagement · Group Divisi</p>
            <p class="mt-0.5 text-xs font-semibold text-gray-800"><span class="font-mono">{{ $engagement?->engagement_code ?? '-' }}</span> · {{ $department ?? '-' }}</p>
        </div>
    </div>

    {{-- Seluruh sub rekomendasi --}}
    <div class="space-y-5">
        @foreach ($recommendations as $recommendation)
            @php
                $status = $recommendation->display_status;
                $finding = $recommendation->finding;
                $daysLeft = (int) today()->diffInDays($recommendation->target_date, false);
                $notes = array_filter([
                    'Rencana Aksi / Tanggapan Manajemen' => $recommendation->action_plan,
                    'Catatan Progres' => $recommendation->progress_note,
                    'Bukti / Verifikasi Penyelesaian' => $recommendation->closure_note,
                ], 'filled');
            @endphp
            <article class="bg-white rounded-xl border border-gray-200 border-l-4 {{ $statusMeta[$status]['bar'] }} shadow-sm overflow-hidden" id="{{ $recommendation->rec_code }}" data-rec-item>
                {{-- Kepala: kode, status, risk/priority, target, aksi --}}
                <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 bg-gray-50/70 border-b border-gray-100">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-mono text-sm font-black text-citilinkDarkGreen">{{ $recommendation->rec_code }}</span>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full border text-[10px] font-bold {{ $statusMeta[$status]['badge'] }}">
                            <span class="w-1.5 h-1.5 rounded-full {{ $statusMeta[$status]['dot'] }}"></span> {{ $status }}
                        </span>
                        @foreach (['Risk' => $recommendation->risk_level, 'Priority' => $recommendation->priority] as $label => $level)
                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded border text-[10px] font-bold {{ $levelClasses[$level] ?? 'bg-gray-50 text-gray-600 border-gray-200' }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ $levelDots[$level] ?? 'bg-gray-400' }}"></span> {{ $label }} {{ $level }}
                            </span>
                        @endforeach
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="text-xs">
                            <i class="fa-regular fa-calendar mr-1 text-gray-400"></i>
                            <strong class="{{ $status === 'Overdue' ? 'text-red-600' : 'text-gray-800' }}">{{ $recommendation->target_date->locale('id')->translatedFormat('d M Y') }}</strong>
                            @if ($recommendation->status !== 'Closed')
                                <span class="ml-1 text-[10px] font-semibold {{ $daysLeft < 0 ? 'text-red-500' : ($daysLeft <= 14 ? 'text-amber-600' : 'text-gray-400') }}">
                                    {{ \App\Support\Overdue::dueLabel($recommendation->target_date) }}
                                </span>
                            @endif
                        </span>
                        <a href="{{ route('recommendations.show', $recommendation) }}" class="inline-flex items-center gap-1 px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 text-xs font-semibold rounded-lg transition"><i class="fa-solid fa-eye text-citilinkDarkGreen"></i> Detail</a>
                        @if ($canEdit[$recommendation->id] ?? false)
                            <a href="{{ route('recommendations.edit', $recommendation) }}" class="inline-flex items-center gap-1 px-3 py-1.5 bg-white border border-gray-200 hover:border-citilinkGreen text-gray-700 text-xs font-semibold rounded-lg transition"><i class="fa-solid fa-pen"></i> Edit</a>
                        @endif
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-[1fr_20rem]">
                    <div class="px-5 py-4 min-w-0">
                        {{-- Temuan terkait --}}
                        @if ($finding)
                            <a @if ($dtsUrl) href="{{ route('findings.show', $finding) }}" @endif class="group inline-block mb-3">
                                <span class="font-mono text-[10px] font-bold text-gray-400 group-hover:text-citilinkDarkGreen">{{ $finding->nomor_dts }}</span>
                                <span class="block text-sm font-bold text-gray-900 leading-snug group-hover:underline">{{ $finding->title }}</span>
                            </a>
                        @endif
                        @if (filled($recommendation->temuan))
                            <div class="mb-4 rounded-lg border border-gray-100 bg-gray-50/60 px-3 py-2">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Temuan (Matriks Tindak Lanjut)</p>
                                <p class="mt-1 text-xs text-gray-700 leading-relaxed whitespace-pre-line">{{ $recommendation->temuan }}</p>
                            </div>
                        @endif
                        @include('recommendations.partials.items', ['text' => $recommendation->recommendation])

                        @if ($notes)
                            <div class="mt-4 grid grid-cols-1 {{ [1 => 'md:grid-cols-1', 2 => 'md:grid-cols-2', 3 => 'md:grid-cols-3'][count($notes)] }} gap-3">
                                @foreach ($notes as $label => $text)
                                    <div class="rounded-lg border border-gray-100 bg-gray-50/60 p-3">
                                        <p class="text-[10px] font-bold uppercase tracking-wider text-gray-400">{{ $label }}</p>
                                        <p class="mt-1 text-xs text-gray-700 leading-relaxed whitespace-pre-line">{{ $text }}</p>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    {{-- PIC, Direktorat, bukti --}}
                    <dl class="px-5 py-4 bg-gray-50/40 lg:border-l border-t lg:border-t-0 border-gray-100 space-y-3 text-xs">
                        <div>
                            <dt class="text-[10px] font-bold uppercase tracking-wider text-gray-400">PIC</dt>
                            <dd class="mt-1 flex flex-wrap items-center gap-1.5">
                                @if ($finding?->uicCodes())
                                    <span class="px-2 py-0.5 rounded bg-gray-100 text-gray-700 font-mono font-bold text-[11px]">{{ $finding->uicCodes() }}</span>
                                @endif
                                <span class="font-semibold text-gray-800">{{ $recommendation->pic }}</span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Direktorat</dt>
                            <dd class="mt-1 font-semibold text-gray-800">{{ $finding?->directorateLabels() ?: '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Bukti Tindak Lanjut</dt>
                            <dd class="mt-1 text-gray-700">{{ $recommendation->documents->count() ? $recommendation->documents->count().' dokumen' : 'Belum ada' }}</dd>
                        </div>
                        @if ($recommendation->closed_at)
                            <div>
                                <dt class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Closed</dt>
                                <dd class="mt-1 text-gray-700">{{ $recommendation->closed_at->locale('id')->translatedFormat('d M Y H:i') }}</dd>
                            </div>
                        @endif
                    </dl>
                </div>
            </article>
        @endforeach
    </div>
</x-app-layout>
