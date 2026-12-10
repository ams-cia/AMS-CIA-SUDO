{{-- Satu baris tabel Annual Audit. Variabel: $plan. Dirender ulang lewat JSON setelah Edit Plan di side panel. --}}
@php
    $palette = require resource_path('views/audit-plan/partials/palette.blade.php');
    $statusStyle = $palette['status'][$plan->status] ?? $palette['fallback'];
    $priorityStyle = $palette['priority'][$plan->risk_level] ?? $palette['fallback'];
    // Sama dengan angka pada panel detail: tertinggi antara penilaian tahapan dan progress Audit Engagement
    $progress = $plan->display_progress;
    // Garis warna kiri baris & chip tipe audit
    $rowBar = ['Completed' => 'border-l-emerald-400', 'In Progress' => 'border-l-blue-400', 'Planned' => 'border-l-gray-300'][$plan->status] ?? 'border-l-gray-200';
    $typeChip = ['PKPT' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'Desk Audit' => 'bg-sky-50 text-sky-700 border-sky-200', 'Special Audit' => 'bg-purple-50 text-purple-700 border-purple-200'][$plan->type] ?? 'bg-gray-50 text-gray-600 border-gray-200';
    $progressBar = $progress >= 100 ? 'bg-emerald-500' : ($progress >= 50 ? 'bg-blue-500' : ($progress > 0 ? 'bg-sky-400' : 'bg-gray-300'));
@endphp
<tr data-plan-row="{{ $plan->id }}" class="hover:bg-gray-50/80 transition align-top border-l-4 {{ $rowBar }}"
    :class="open && planId === {{ $plan->id }} ? 'bg-emerald-50/70' : ''">
    <td class="py-3.5 px-4 whitespace-nowrap">
        <button type="button" @click="show({{ $plan->id }})" class="font-mono font-bold text-citilinkDarkGreen hover:underline">{{ $plan->nomor_pkpt }}</button>
        <p class="mt-1 text-[10px] font-semibold text-gray-400"><i class="fa-regular fa-calendar mr-1"></i>FY {{ $plan->fiscal_year }}</p>
    </td>

    <td class="py-3.5 px-4 min-w-[15rem] max-w-md">
        <button type="button" @click="show({{ $plan->id }})" class="text-left font-bold text-gray-900 leading-snug hover:text-citilinkDarkGreen hover:underline transition line-clamp-2">{{ $plan->title }}</button>
        <span class="mt-1.5 inline-flex px-1.5 py-0.5 rounded border text-[10px] font-bold {{ $typeChip }}">{{ $plan->type }}</span>
    </td>

    <td class="py-3.5 px-4 min-w-[10rem]">
        <p class="font-semibold text-gray-800">{{ $plan->division->name ?? '-' }}</p>
        @if ($plan->division?->code)
            <span class="mt-1 inline-block px-1.5 py-0.5 rounded bg-gray-100 text-gray-600 font-mono font-bold text-[10px]">{{ $plan->division->code }}</span>
        @endif
    </td>

    <td class="py-3.5 px-4 whitespace-nowrap">
        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-bold {{ $priorityStyle['badge'] }}">
            <span class="w-1.5 h-1.5 rounded-full {{ $priorityStyle['dot'] }}"></span> {{ $plan->priority_label }}
        </span>
    </td>

    <td class="py-3.5 px-4 w-36">
        <div class="flex items-center gap-2">
            <div class="flex-1 bg-gray-200 h-2 rounded-full overflow-hidden">
                <div class="h-full rounded-full {{ $progressBar }}" style="width: {{ $progress }}%"></div>
            </div>
            <span class="text-[11px] font-black text-gray-700 w-9 text-right">{{ $progress }}%</span>
        </div>
    </td>

    <td class="py-3.5 px-4 whitespace-nowrap">
        <span class="inline-flex items-center gap-1.5 font-bold px-2.5 py-1 rounded-full text-[10px] {{ $statusStyle['badge'] }}">
            <span class="w-1.5 h-1.5 rounded-full {{ $statusStyle['dot'] }}"></span> {{ $plan->status }}
        </span>
    </td>

    <td class="py-4 px-4 text-center whitespace-nowrap">
        <div class="inline-flex items-center gap-1">
            <button type="button" @click="show({{ $plan->id }})" aria-label="View {{ $plan->nomor_pkpt }}"
                class="inline-flex items-center gap-1 px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 font-semibold rounded-lg transition text-[11px]">
                <i class="fa-solid fa-eye text-blue-600"></i> View
            </button>
            @can('manage-annual-audit', $plan)
                <button type="button" @click="show({{ $plan->id }}, true)" aria-label="Edit {{ $plan->nomor_pkpt }}"
                    class="inline-flex items-center gap-1 px-3 py-1.5 bg-white hover:border-citilinkGreen border border-gray-200 text-gray-700 font-semibold rounded-lg transition text-[11px]">
                    <i class="fa-solid fa-pen"></i> Edit
                </button>
            @endcan
            @can('manage-data')
                <form method="POST" action="{{ route('audit-plans.destroy', $plan) }}" data-confirm="{{ "Hapus Annual Audit {$plan->nomor_pkpt} — {$plan->title}?" }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" aria-label="Hapus {{ $plan->nomor_pkpt }}"
                        class="inline-flex items-center gap-1 px-3 py-1.5 bg-white hover:bg-red-50 border border-red-200 text-red-600 font-semibold rounded-lg transition text-[11px]">
                        <i class="fa-solid fa-trash-can"></i> Hapus
                    </button>
                </form>
            @endcan
        </div>
    </td>
</tr>
