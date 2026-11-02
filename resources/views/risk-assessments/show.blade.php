@use('App\Models\RiskAssessment')
@use('App\Models\RiskLevel')
@use('App\Support\Risk\RiskPalette')
<x-app-layout>
    @php
        $level = RiskPalette::level($risk->risk_level);
        $range = RiskLevel::map()[$risk->risk_level] ?? null;
        $text = fn (?string $value, string $empty = '-') => filled($value) ? $value : $empty;
    @endphp

    <x-feature-banner
        :badge="'RISK ASSESSMENT · ' . $risk->risk_code"
        icon="fa-solid fa-shield-halved"
        :title="$risk->title"
        :description="$risk->division_name . ' · ' . ($risk->process ?: 'Proses belum diisi') . ' · ' . $risk->year"
    >
        <x-slot name="actions">
            <a href="{{ route('risk-assessments.index') }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
            @if ($canEdit)
                <a href="{{ route('risk-assessments.edit', $risk) }}" class="px-4 py-2 bg-citilinkGreen hover:bg-emerald-400 text-citilinkDarkGreen text-xs font-black rounded-xl transition flex items-center gap-1.5">
                    <i class="fa-solid fa-pen"></i> Edit
                </a>
            @endif
        </x-slot>
    </x-feature-banner>

    @include('risk-assessments.partials.nav')

    <div class="grid grid-cols-1 xl:grid-cols-[1fr_22rem] gap-6 items-start">
        <div class="space-y-6">
            <!-- A. Identitas -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6">
                <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2 mb-4"><i class="fa-solid fa-id-card mr-2"></i> Identitas Risiko</h3>
                <dl class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
                    <div>
                        <dt class="text-xs text-gray-500">Risk ID</dt>
                        <dd class="font-mono font-bold text-citilinkDarkGreen">{{ $risk->risk_code }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500">Tahun/Periode</dt>
                        <dd class="font-semibold text-gray-900">{{ $risk->year }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500">Jenis Risiko</dt>
                        <dd class="font-semibold text-gray-900">{{ $text($risk->category) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500">Group Divisi</dt>
                        <dd class="font-bold text-gray-900">{{ $risk->division_name }}</dd>
                        @if ($risk->department?->code)
                            <dd class="text-xs text-gray-600">{{ $risk->department->code }}</dd>
                        @endif
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500">Unit/Departemen</dt>
                        <dd class="font-semibold text-gray-900">{{ $text($risk->unit_name) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500">Pemilik Risiko/Risk Owner</dt>
                        <dd class="font-semibold text-gray-900">{{ $text($risk->risk_owner) }}</dd>
                    </div>
                    <div class="sm:col-span-3">
                        <dt class="text-xs text-gray-500">Aktivitas/Proses</dt>
                        <dd class="font-semibold text-gray-900">{{ $text($risk->process) }}</dd>
                    </div>
                </dl>
            </div>

            <!-- B. Identifikasi -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6">
                <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2 mb-4"><i class="fa-solid fa-align-left mr-2"></i> Identifikasi Risiko</h3>
                <p class="text-base font-bold text-gray-900">{{ $risk->title }}</p>
                @if ($risk->description)
                    <p class="mt-2 text-sm text-gray-700 leading-relaxed whitespace-pre-line">{{ $risk->description }}</p>
                @endif

                <dl class="mt-5 grid grid-cols-1 sm:grid-cols-2 gap-5 text-sm">
                    <div>
                        <dt class="text-xs text-gray-500 mb-1">Penyebab Risiko</dt>
                        <dd class="text-gray-800 leading-relaxed whitespace-pre-line">{{ $text($risk->cause, 'Belum diisi.') }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500 mb-1">Dampak Risiko</dt>
                        <dd class="text-gray-800 leading-relaxed whitespace-pre-line">{{ $text($risk->impact_description, 'Belum diisi.') }}</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-xs text-gray-500 mb-1">Existing Control</dt>
                        <dd class="text-gray-800 leading-relaxed whitespace-pre-line">{{ $text($risk->control_description, 'Belum ada kontrol yang dicatat.') }}</dd>
                        <dd class="mt-2">
                            <span class="text-xs text-gray-500">Efektivitas:</span>
                            <span class="font-bold {{ RiskPalette::effectiveness($risk->control_effectiveness) }}">{{ $risk->control_effectiveness }}</span>
                            <span class="text-xs text-gray-500">— {{ RiskAssessment::CONTROL_EFFECTIVENESS[$risk->control_effectiveness] ?? '' }}</span>
                        </dd>
                    </div>
                </dl>
            </div>

            <!-- C. Likelihood & Impact -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                @foreach (['Likelihood' => [$risk->likelihood, RiskAssessment::LIKELIHOOD], 'Impact' => [$risk->impact, RiskAssessment::IMPACT]] as $label => [$value, $scale])
                    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2 mb-4">{{ $label }}</h3>
                        <div class="flex items-baseline gap-2">
                            <span class="text-4xl font-black text-gray-900">{{ $value }}</span>
                            <span class="text-sm font-bold text-gray-700">{{ $scale[$value]['label'] ?? '-' }}</span>
                        </div>
                        <p class="mt-1 text-xs text-gray-600 leading-relaxed">{{ $scale[$value]['description'] ?? '' }}</p>
                        <div class="mt-4 flex gap-1">
                            @foreach ($scale as $step => $meta)
                                <span title="{{ $step }} — {{ $meta['label'] }}"
                                    class="flex-1 h-2 rounded-full {{ $step <= $value ? 'bg-citilinkDarkGreen' : 'bg-gray-200' }}"></span>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>

            <!-- D. Mitigasi -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6">
                <h3 class="text-xs font-bold uppercase tracking-wider text-citilinkDarkGreen border-b pb-2 mb-4"><i class="fa-solid fa-shield-heart mr-2"></i> Mitigasi</h3>
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-5 text-sm">
                    <div>
                        <dt class="text-xs text-gray-500 mb-1">Rencana Mitigasi</dt>
                        <dd class="text-gray-800 leading-relaxed whitespace-pre-line">{{ $text($risk->mitigation, 'Belum ada rencana mitigasi.') }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500 mb-1">Action Plan</dt>
                        <dd class="text-gray-800 leading-relaxed whitespace-pre-line">{{ $text($risk->action_plan, 'Belum diisi.') }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500 mb-1">PIC</dt>
                        <dd class="font-semibold text-gray-900">{{ $text($risk->pic) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500 mb-1">Target Penyelesaian</dt>
                        <dd class="font-semibold text-gray-900">{{ $risk->target_date?->locale('id')->translatedFormat('d F Y') ?? '-' }}</dd>
                    </div>
                    @if ($risk->notes)
                        <div class="sm:col-span-2">
                            <dt class="text-xs text-gray-500 mb-1">Catatan</dt>
                            <dd class="text-gray-800 leading-relaxed whitespace-pre-line">{{ $risk->notes }}</dd>
                        </div>
                    @endif
                </dl>
            </div>
        </div>

        <!-- Skor, level, status -->
        <aside class="space-y-4">
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <h3 class="text-sm font-black text-gray-900 mb-4">Risk Score</h3>
                <div class="flex items-center gap-4">
                    <span class="w-16 h-16 rounded-full border-2 flex items-center justify-center text-2xl font-black {{ $level['circle'] }}">{{ $risk->risk_score }}</span>
                    <div>
                        <p class="text-xs text-gray-500">{{ $risk->likelihood }} × {{ $risk->impact }} = {{ $risk->risk_score }}</p>
                        <span class="mt-1 inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md border text-xs font-bold {{ $level['badge'] }}">
                            <span class="w-1.5 h-1.5 rounded-full {{ $level['dot'] }}"></span>{{ $risk->risk_level }} Risk
                        </span>
                        @if ($range)
                            <p class="mt-1 text-[11px] text-gray-400">Rentang {{ $risk->risk_level }}: {{ $range['min'] }}–{{ $range['max'] }}</p>
                        @endif
                    </div>
                </div>

                <div class="mt-5 grid grid-cols-5 gap-1">
                    @foreach (array_reverse(RiskAssessment::LIKELIHOOD, true) as $l => $likelihood)
                        @foreach (RiskAssessment::IMPACT as $i => $impact)
                            @php $active = $l === $risk->likelihood && $i === $risk->impact; @endphp
                            <span title="{{ $likelihood['label'] }} × {{ $impact['label'] }}"
                                class="h-8 rounded border text-[10px] font-bold flex items-center justify-center {{ RiskPalette::level(RiskAssessment::levelForScore($l * $i))['cell'] }} {{ $active ? 'ring-2 ring-offset-1 ring-citilinkDarkGreen scale-110' : 'opacity-50' }}">{{ $l * $i }}</span>
                        @endforeach
                    @endforeach
                </div>
                <p class="mt-2 text-[10px] text-gray-400">Baris = Likelihood (5 → 1), kolom = Impact (1 → 5).</p>
            </div>

            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 text-sm space-y-3">
                <div class="flex items-start justify-between gap-3">
                    <span class="text-xs text-gray-500">Status Mitigasi</span>
                    <span class="text-right">@include('risk-assessments.partials.status-badge', ['risk' => $risk])</span>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <span class="text-xs text-gray-500">Dicatat oleh</span>
                    <span class="font-semibold text-gray-800 text-right">{{ $risk->creator?->name ?? '-' }}</span>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <span class="text-xs text-gray-500">Tanggal dicatat</span>
                    <span class="font-semibold text-gray-800">{{ $risk->created_at->locale('id')->translatedFormat('d F Y') }}</span>
                </div>
                @if ($risk->updater)
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-xs text-gray-500">Terakhir diubah</span>
                        <span class="font-semibold text-gray-800 text-right">{{ $risk->updater->name }}<br><span class="text-xs font-normal text-gray-500">{{ $risk->updated_at->locale('id')->translatedFormat('d F Y H:i') }}</span></span>
                    </div>
                @endif
            </div>

            @if ($canDelete)
                <form method="POST" action="{{ route('risk-assessments.destroy', $risk) }}"
                    onsubmit="return confirm('Hapus risk assessment {{ $risk->risk_code }}? Penghapusan dicatat pada audit trail.')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="w-full py-2.5 bg-white border border-red-200 hover:bg-red-50 text-red-600 text-sm font-bold rounded-xl transition flex items-center justify-center gap-2">
                        <i class="fa-solid fa-trash"></i> Delete Risk Assessment
                    </button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
