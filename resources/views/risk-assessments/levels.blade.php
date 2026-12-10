@use('App\Models\RiskLevel')
@use('App\Support\Risk\RiskPalette')
<x-app-layout>
    @php $inputClass = 'w-full border-gray-300 rounded-lg shadow-sm text-sm focus:border-citilinkGreen focus:ring-citilinkGreen'; @endphp

    <x-feature-banner
        badge="RISK ASSESSMENT"
        icon="fa-solid fa-sliders"
        title="Pengaturan Risk Level"
        description="Rentang Risk Score untuk setiap Risk Level. Perubahan langsung berlaku untuk input manual, import, daftar, dan dashboard."
    >
        @can('manage-system')
            <x-slot name="actions">
                @include('backend.partials.export-button', ['dataset' => 'risk-levels'])
            </x-slot>
        @endcan
    </x-feature-banner>

    @include('risk-assessments.partials.nav')

    @if ($errors->any())
        <div class="mb-6 bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 text-xs">
            <p class="font-bold mb-1"><i class="fa-solid fa-triangle-exclamation mr-1"></i> Pengaturan belum dapat disimpan:</p>
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach (array_unique($errors->all()) as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('risk-assessments.levels.update') }}" class="max-w-3xl bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-5">
        @csrf
        @method('PUT')

        <p class="text-sm text-gray-600">
            Risk Score = Likelihood × Impact, dengan nilai 1 sampai {{ RiskLevel::MAX_SCORE }}.
            Rentang seluruh level harus mencakup skor 1 sampai {{ RiskLevel::MAX_SCORE }} tanpa celah dan tanpa tumpang tindih.
        </p>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="text-[11px] font-bold uppercase tracking-wider text-gray-600 border-b border-gray-200">
                    <tr>
                        <th class="py-2 pr-3 w-10"></th>
                        <th class="py-2 pr-3">Nama Level</th>
                        <th class="py-2 pr-3 w-32">Skor Minimum</th>
                        <th class="py-2 w-32">Skor Maksimum</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($levels as $level)
                        <tr>
                            <td class="py-3 pr-3"><span class="block w-7 h-5 rounded border {{ RiskPalette::level($level->name)['legend'] }}"></span></td>
                            <td class="py-3 pr-3">
                                <input type="text" name="levels[{{ $level->id }}][name]" required maxlength="30" aria-label="Nama level"
                                    value="{{ old("levels.{$level->id}.name", $level->name) }}" class="{{ $inputClass }}">
                            </td>
                            <td class="py-3 pr-3">
                                <input type="number" name="levels[{{ $level->id }}][min_score]" required min="1" max="{{ RiskLevel::MAX_SCORE }}" aria-label="Skor minimum {{ $level->name }}"
                                    value="{{ old("levels.{$level->id}.min_score", $level->min_score) }}" class="{{ $inputClass }}">
                            </td>
                            <td class="py-3">
                                <input type="number" name="levels[{{ $level->id }}][max_score]" required min="1" max="{{ RiskLevel::MAX_SCORE }}" aria-label="Skor maksimum {{ $level->name }}"
                                    value="{{ old("levels.{$level->id}.max_score", $level->max_score) }}" class="{{ $inputClass }}">
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <p class="text-xs text-gray-500 bg-gray-50 border border-gray-200 rounded-lg p-3">
            <i class="fa-solid fa-circle-info mr-1"></i> Setelah disimpan, Risk Level seluruh data risiko dihitung ulang mengikuti rentang baru. Perubahan dicatat pada audit trail.
        </p>

        <button type="submit" class="px-5 py-2.5 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-sm font-bold rounded-xl shadow-md inline-flex items-center gap-2">
            <i class="fa-solid fa-floppy-disk"></i> Simpan Risk Level
        </button>
    </form>
</x-app-layout>
