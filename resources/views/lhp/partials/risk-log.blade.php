{{-- Log Aktivitas perubahan Risk temuan oleh Penyelia dari form Laporan (audit_logs, aksi Lhp::RISK_LOG_ACTION) --}}
@php $riskTone = ['Extreme' => 'bg-red-600 text-white border-red-700', 'High' => 'bg-red-50 text-red-700 border-red-200', 'Medium' => 'bg-amber-50 text-amber-700 border-amber-200', 'Low' => 'bg-emerald-50 text-emerald-700 border-emerald-200']; @endphp
<div class="rounded-xl border border-gray-200 overflow-hidden" x-data="{ open: true }" data-lhp-risk-log>
    <button type="button" @click="open = !open" class="w-full flex items-center justify-between gap-2 px-4 py-2.5 bg-gray-50 text-left">
        <span class="text-xs font-bold text-gray-700">
            <i class="fa-solid fa-clock-rotate-left mr-1 text-citilinkDarkGreen"></i> Log Aktivitas — Perubahan Risk Temuan
            <span class="ml-1 inline-flex items-center px-1.5 py-px rounded-full bg-gray-200 text-gray-700 text-[10px] font-black">{{ $riskLogs->count() }}</span>
        </span>
        <i class="fa-solid fa-chevron-down text-gray-400 text-xs transition" :class="open && 'rotate-180'"></i>
    </button>
    <div x-show="open" class="px-4 py-3 max-h-72 overflow-y-auto">
        @forelse ($riskLogs as $log)
            @php $change = $log->changes ?? []; @endphp
            <div class="relative pl-6 pb-3 border-l-2 {{ $loop->last ? 'border-transparent pb-0' : 'border-gray-200' }}" data-lhp-risk-log-entry>
                <span class="absolute -left-[7px] top-0.5 w-3 h-3 rounded-full ring-4 ring-white bg-violet-500"></span>
                <p class="text-xs text-gray-800">
                    <span class="font-bold">{{ $log->user->name ?? 'Penyelia' }}</span> mengubah Risk
                    <span class="font-mono font-bold text-citilinkDarkGreen">{{ $change['nomor_dts'] ?? '-' }}</span>
                    <span class="px-1.5 py-px rounded border text-[10px] font-bold line-through opacity-70 {{ $riskTone[$change['before'] ?? ''] ?? 'bg-gray-50 text-gray-600 border-gray-200' }}">{{ $change['before'] ?? '-' }}</span>
                    <i class="fa-solid fa-arrow-right text-[9px] text-gray-400 mx-0.5"></i>
                    <span class="px-1.5 py-px rounded border text-[10px] font-bold {{ $riskTone[$change['after'] ?? ''] ?? 'bg-gray-50 text-gray-600 border-gray-200' }}">{{ $change['after'] ?? '-' }}</span>
                </p>
                <p class="mt-0.5 text-[11px] text-gray-500 leading-snug">{{ $change['title'] ?? '' }}</p>
                <p class="mt-0.5 text-[10px] text-gray-400">
                    {{ $log->timestamp?->locale('id')->translatedFormat('d M Y H:i') }}
                    @if (! empty($change['nomor_lhp'])) · Laporan {{ $change['nomor_lhp'] }} @endif
                    · diberitahukan ke Ketua Tim &amp; Anggota Tim
                </p>
            </div>
        @empty
            <p class="text-xs text-gray-400">Belum ada perubahan Risk. Perubahan Risk oleh Penyelia akan tercatat di sini.</p>
        @endforelse
    </div>
</div>
