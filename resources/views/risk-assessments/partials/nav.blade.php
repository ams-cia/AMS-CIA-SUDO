{{-- Menu modul Risk Assessment + pesan hasil aksi. Item hanya tampil sesuai hak akses (config/risk.php). --}}
@php
    $riskTab = fn (string ...$patterns) => request()->routeIs(...$patterns)
        ? 'bg-citilinkDarkGreen text-white border-citilinkDarkGreen'
        : 'bg-white text-gray-600 border-gray-200 hover:border-citilinkGreen';
    $riskTabClass = 'px-4 py-2 rounded-lg text-sm font-semibold border transition inline-flex items-center gap-2';
@endphp

<nav class="mb-6 flex flex-wrap items-center gap-2" aria-label="Menu Risk Assessment">
    @can('risk.dashboard')
        <a href="{{ route('risk-assessments.dashboard') }}" class="{{ $riskTabClass }} {{ $riskTab('risk-assessments.dashboard', 'risk-assessments.dashboard.*') }}">
            <i class="fa-solid fa-chart-column text-xs"></i> Dashboard Risk
        </a>
    @endcan
    @can('risk.view')
        <a href="{{ route('risk-assessments.index') }}" class="{{ $riskTabClass }} {{ $riskTab('risk-assessments.index', 'risk-assessments.create', 'risk-assessments.show', 'risk-assessments.edit') }}">
            <i class="fa-solid fa-list text-xs"></i> Risk Assessment List
        </a>
    @endcan
    @can('risk.import')
        <a href="{{ route('risk-assessments.import.create') }}" class="{{ $riskTabClass }} {{ $riskTab('risk-assessments.import.*') }}">
            <i class="fa-solid fa-file-import text-xs"></i> Import Risk Assessment
        </a>
    @endcan
    @can('risk.audit_trail')
        <a href="{{ route('risk-assessments.audit-trail') }}" class="{{ $riskTabClass }} {{ $riskTab('risk-assessments.audit-trail') }}">
            <i class="fa-solid fa-clock-rotate-left text-xs"></i> Audit Trail
        </a>
    @endcan
    @can('risk.settings')
        <a href="{{ route('risk-assessments.levels') }}" class="{{ $riskTabClass }} {{ $riskTab('risk-assessments.levels') }}">
            <i class="fa-solid fa-sliders text-xs"></i> Risk Level
        </a>
    @endcan
    @can('risk.template')
        <a href="{{ route('risk-assessments.template') }}" class="ml-auto text-xs font-semibold text-citilinkDarkGreen hover:underline inline-flex items-center gap-1.5">
            <i class="fa-solid fa-download"></i> Download Template
        </a>
    @endcan
</nav>

@if (session('status'))
    <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2 text-sm">
        <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
    </div>
@endif
@if (session('error'))
    <div class="mb-6 bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 font-medium flex items-center gap-2 text-sm">
        <i class="fa-solid fa-triangle-exclamation"></i> {{ session('error') }}
    </div>
@endif
