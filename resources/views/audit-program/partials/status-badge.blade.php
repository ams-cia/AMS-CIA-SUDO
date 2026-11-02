@php
    $procedureStatusClasses = [
        'Not Started' => 'bg-gray-100 text-gray-600 border-gray-200',
        'In Progress' => 'bg-blue-50 text-blue-700 border-blue-200',
        'Completed' => 'bg-green-50 text-green-700 border-green-200',
        'Penyelia Reviewed' => 'bg-teal-50 text-teal-700 border-teal-200',
        'Reviewed' => 'bg-emerald-100 text-citilinkDarkGreen border-emerald-300',
    ];
    $procedureDotClasses = ['Not Started' => 'bg-gray-400', 'In Progress' => 'bg-blue-600', 'Completed' => 'bg-green-600', 'Penyelia Reviewed' => 'bg-teal-600', 'Reviewed' => 'bg-citilinkDarkGreen'];
@endphp
<span class="inline-flex items-center gap-1.5 whitespace-nowrap px-2 py-0.5 rounded-md border text-[11px] font-bold {{ $procedureStatusClasses[$status] ?? '' }}">
    <span class="w-1.5 h-1.5 rounded-full {{ $procedureDotClasses[$status] ?? 'bg-gray-400' }}"></span>{{ \App\Models\AuditProcedure::STEP_LABELS[$status][0] ?? $status }}
</span>
