{{-- Satu baris tabel Annual Audit. Variabel: $plan. Dirender ulang lewat JSON setelah Edit Plan di side panel. --}}
@php
    $palette = require resource_path('views/audit-plan/partials/palette.blade.php');
    $statusStyle = $palette['status'][$plan->status] ?? $palette['fallback'];
    $priorityStyle = $palette['priority'][$plan->risk_level] ?? $palette['fallback'];
    // Sama dengan angka pada panel detail: tertinggi antara penilaian tahapan dan progress Audit Engagement
    $progress = $plan->display_progress;
@endphp
<tr data-plan-row="{{ $plan->id }}" class="hover:bg-gray-50/80 transition align-top"
    :class="open && planId === {{ $plan->id }} ? 'bg-emerald-50/70' : ''">
    <td class="py-4 px-4 font-mono font-bold text-citilinkDarkGreen whitespace-nowrap">{{ $plan->nomor_pkpt }}</td>

    <td class="py-4 px-4 font-semibold text-gray-700 whitespace-nowrap">{{ $plan->fiscal_year }}</td>

    <td class="py-4 px-4 font-semibold text-gray-900 min-w-[13rem] max-w-xs">
        <button type="button" @click="show({{ $plan->id }})" class="text-left hover:text-citilinkDarkGreen hover:underline transition line-clamp-2">{{ $plan->title }}</button>
    </td>

    <td class="py-4 px-4 text-gray-500 font-medium whitespace-nowrap">{{ $plan->type }}</td>

    <td class="py-4 px-4 font-medium text-gray-800">{{ $plan->division->name ?? '-' }}</td>

    <td class="py-4 px-4 whitespace-nowrap">
        <span class="inline-flex items-center gap-1 text-[11px] font-bold {{ $priorityStyle['text'] }}">
            <span class="w-1.5 h-1.5 rounded-full {{ $priorityStyle['dot'] }}"></span> {{ $plan->priority_label }}
        </span>
    </td>

    <td class="py-4 px-4 w-32">
        <div class="flex items-center gap-2">
            <div class="flex-1 bg-gray-200 h-1.5 rounded-full overflow-hidden">
                <div class="h-full {{ $progress >= 100 ? 'bg-citilinkGreen' : 'bg-blue-500' }}" style="width: {{ $progress }}%"></div>
            </div>
            <span class="text-[10px] font-bold text-gray-500 w-8 text-right">{{ $progress }}%</span>
        </div>
    </td>

    <td class="py-4 px-4 whitespace-nowrap">
        <span class="inline-flex items-center gap-1 font-bold px-2.5 py-0.5 rounded-full text-[10px] {{ $statusStyle['badge'] }}">
            <span class="w-1.5 h-1.5 rounded-full {{ $statusStyle['dot'] }}"></span> {{ $plan->status }}
        </span>
    </td>

    <td class="py-4 px-4 text-center whitespace-nowrap">
        <div class="inline-flex items-center gap-1">
            <button type="button" @click="show({{ $plan->id }})" aria-label="View {{ $plan->nomor_pkpt }}"
                class="px-3 py-1 bg-white hover:bg-gray-100 border border-gray-200 text-gray-700 font-semibold rounded shadow-xs transition text-[11px]">
                View
            </button>
            @can('manage-annual-audit', $plan)
                <button type="button" @click="show({{ $plan->id }}, true)" aria-label="Edit {{ $plan->nomor_pkpt }}"
                    class="px-3 py-1 bg-white hover:bg-gray-100 border border-gray-200 text-gray-700 font-semibold rounded shadow-xs transition text-[11px]">
                    Edit
                </button>
            @endcan
            @can('manage-data')
                <form method="POST" action="{{ route('audit-plans.destroy', $plan) }}" onsubmit="return confirm(@js("Hapus Annual Audit {$plan->nomor_pkpt} — {$plan->title}?"))">
                    @csrf
                    @method('DELETE')
                    <button type="submit" aria-label="Hapus {{ $plan->nomor_pkpt }}"
                        class="px-3 py-1 bg-white hover:bg-red-50 border border-red-200 text-red-600 font-semibold rounded shadow-xs transition text-[11px]">
                        Hapus
                    </button>
                </form>
            @endcan
        </div>
    </td>
</tr>
