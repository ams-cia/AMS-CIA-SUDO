<x-app-layout form3d>
    <x-feature-banner
        :badge="'RISK ASSESSMENT · ' . $risk->risk_code"
        icon="fa-solid fa-shield-halved"
        title="Edit Risk Assessment"
        :description="$risk->title"
    >
        <x-slot name="actions">
            <a href="{{ route('risk-assessments.show', $risk) }}" class="px-4 py-2 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition flex items-center gap-1.5 border border-white/20">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
        </x-slot>
    </x-feature-banner>

    @include('risk-assessments.partials.nav')

    @include('risk-assessments.partials.form', ['action' => route('risk-assessments.update', $risk), 'method' => 'PUT'])
</x-app-layout>
