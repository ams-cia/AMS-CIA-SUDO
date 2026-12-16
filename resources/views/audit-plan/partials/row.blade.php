{{-- Satu baris tabel Annual Audit. Variabel: $plan (+ $rowIndex untuk jeda animasi). Dirender ulang lewat JSON setelah Edit Plan di side panel.
     Gaya 3D: resources/css/app.css blok "ANNUAL AUDIT 3D" (scope .ams-aa3d). --}}
@php
    $palette = require resource_path('views/audit-plan/partials/palette.blade.php');
    $statusStyle = $palette['status'][$plan->status] ?? $palette['fallback'];
    $priorityStyle = $palette['priority'][$plan->risk_level] ?? $palette['fallback'];
    // Sama dengan angka pada panel detail: tertinggi antara penilaian tahapan dan progress Audit Engagement
    $progress = $plan->display_progress;
    // Garis warna kiri baris, ikon kubus & chip tipe audit
    $rowBar = ['Completed' => 'border-l-emerald-400', 'In Progress' => 'border-l-blue-400', 'Planned' => 'border-l-gray-300'][$plan->status] ?? 'border-l-gray-200';
    $typeChip = ['PKPT' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'Desk Audit' => 'bg-sky-50 text-sky-700 border-sky-200', 'Special Audit' => 'bg-purple-50 text-purple-700 border-purple-200'][$plan->type] ?? 'bg-gray-50 text-gray-600 border-gray-200';
    [$typeTone, $typeIcon] = ['PKPT' => ['aa-tone-brand', 'fa-clipboard-check'], 'Desk Audit' => ['aa-tone-sky', 'fa-magnifying-glass'], 'Special Audit' => ['aa-tone-violet', 'fa-user-shield']][$plan->type] ?? ['aa-tone-slate', 'fa-folder'];
    $priorityIcon = ['CRITICAL' => 'fa-fire-flame-curved', 'HIGH' => 'fa-angles-up', 'MEDIUM' => 'fa-equals', 'LOW' => 'fa-angle-down'][$plan->risk_level] ?? 'fa-minus';
    $statusIcon = ['Completed' => 'fa-circle-check', 'Planned' => 'fa-clock'][$plan->status] ?? null;
    $progressBar = $progress >= 100 ? 'bg-gradient-to-r from-emerald-400 to-emerald-600'
        : ($progress >= 50 ? 'bg-gradient-to-r from-blue-400 to-blue-600' : ($progress > 0 ? 'bg-gradient-to-r from-sky-300 to-sky-500' : 'bg-gray-300'));
    $progressText = $progress >= 100 ? 'text-emerald-700' : ($progress > 0 ? 'text-gray-800' : 'text-gray-400');
@endphp
<tr data-plan-row="{{ $plan->id }}" class="aa-row hover:bg-gray-50/80 transition align-top border-l-4 {{ $rowBar }}" style="--i: {{ $rowIndex ?? 0 }}"
    :class="open && planId === {{ $plan->id }} ? 'bg-emerald-50/70' : ''">
    <td class="py-3.5 px-4 whitespace-nowrap">
        <button type="button" @click="show({{ $plan->id }})" class="aa-id text-xs">{{ $plan->nomor_pkpt }}</button>
        <p class="mt-1.5 text-[10px] font-semibold text-gray-400"><i class="fa-regular fa-calendar mr-1"></i>FY {{ $plan->fiscal_year }}</p>
    </td>

    <td class="py-3.5 px-4 min-w-[15rem] max-w-md">
        <div class="flex items-start gap-3">
            <span class="aa-icon aa-icon-sm {{ $typeTone }}" aria-hidden="true"><i class="fa-solid {{ $typeIcon }}"></i></span>
            <div class="min-w-0">
                <button type="button" @click="show({{ $plan->id }})" class="text-left font-bold text-gray-900 leading-snug hover:text-citilinkDarkGreen hover:underline transition line-clamp-2">{{ $plan->title }}</button>
                <span class="mt-1.5 inline-flex px-1.5 py-0.5 rounded border text-[10px] font-bold {{ $typeChip }}">{{ $plan->type }}</span>
            </div>
        </div>
    </td>

    <td class="py-3.5 px-4 min-w-[10rem]">
        <p class="font-semibold text-gray-800"><i class="fa-regular fa-building mr-1 text-gray-400"></i>{{ $plan->division->name ?? '-' }}</p>
        @if ($plan->division?->code)
            <span class="mt-1 inline-block px-1.5 py-0.5 rounded bg-gray-100 text-gray-600 font-mono font-bold text-[10px]">{{ $plan->division->code }}</span>
        @endif
    </td>

    <td class="py-3.5 px-4 whitespace-nowrap">
        <span class="aa-pill inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-bold {{ $priorityStyle['badge'] }}">
            <i class="fa-solid {{ $priorityIcon }} text-[9px] {{ $priorityStyle['text'] ?? '' }}"></i> {{ $plan->priority_label }}
        </span>
    </td>

    <td class="py-3.5 px-4 w-40">
        <div class="flex items-center gap-2">
            <div class="aa-bar flex-1">
                <div class="aa-bar-fill {{ $progressBar }} {{ $plan->status === 'In Progress' && $progress > 0 ? 'is-live' : '' }}" style="width: {{ $progress }}%"></div>
            </div>
            <span class="text-[11px] font-black w-9 text-right tabular-nums {{ $progressText }}">{{ $progress }}%</span>
        </div>
    </td>

    <td class="py-3.5 px-4 whitespace-nowrap">
        <span class="aa-pill inline-flex items-center gap-1.5 font-bold px-2.5 py-1 rounded-full text-[10px] {{ $statusStyle['badge'] }}">
            @if ($statusIcon)
                <i class="fa-solid {{ $statusIcon }} text-[10px]"></i>
            @else
                <span class="aa-live-dot w-1.5 h-1.5 rounded-full {{ $statusStyle['dot'] }} {{ str_replace('bg-', 'text-', $statusStyle['dot']) }}"></span>
            @endif
            {{ $plan->status }}
        </span>
    </td>

    <td class="py-3.5 px-4 text-center whitespace-nowrap">
        <div class="inline-flex items-center gap-1.5">
            <button type="button" @click="show({{ $plan->id }})" aria-label="View {{ $plan->nomor_pkpt }}" class="aa-act aa-act-primary">
                <i class="fa-solid fa-eye"></i> View
            </button>
            @can('manage-annual-audit', $plan)
                <button type="button" @click="show({{ $plan->id }}, true)" aria-label="Edit {{ $plan->nomor_pkpt }}" class="aa-act">
                    <i class="fa-solid fa-pen"></i> Edit
                </button>
            @endcan
            @can('manage-data')
                <form method="POST" action="{{ route('audit-plans.destroy', $plan) }}" data-confirm="{{ "Hapus Annual Audit {$plan->nomor_pkpt} — {$plan->title}?" }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" aria-label="Hapus {{ $plan->nomor_pkpt }}" class="aa-act aa-act-danger">
                        <i class="fa-solid fa-trash-can"></i> Hapus
                    </button>
                </form>
            @endcan
        </div>
    </td>
</tr>
