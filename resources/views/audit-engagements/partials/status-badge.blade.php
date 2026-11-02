@php
    $statusClasses = [
        'Closed' => 'bg-green-50 text-green-700 border-green-200',
        'In Progress' => 'bg-blue-50 text-blue-700 border-blue-200',
        'Planned' => 'bg-amber-50 text-amber-700 border-amber-200',
    ];
    $dotClasses = ['Closed' => 'bg-green-600', 'In Progress' => 'bg-blue-600', 'Planned' => 'bg-amber-500'];
@endphp
<span class="inline-flex items-center gap-1.5 whitespace-nowrap px-2.5 py-1 rounded-md border text-xs font-bold {{ $statusClasses[$status] ?? 'bg-gray-50 text-gray-600 border-gray-200' }}">
    <span class="w-1.5 h-1.5 rounded-full {{ $dotClasses[$status] ?? 'bg-gray-400' }}"></span>{{ $status }}
</span>
