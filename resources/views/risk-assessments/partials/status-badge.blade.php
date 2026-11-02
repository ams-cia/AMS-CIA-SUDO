{{-- Lencana status mitigasi. Variabel: $risk. Target yang sudah lewat dan belum selesai ditandai "Terlambat". --}}
<span class="inline-flex items-center whitespace-nowrap px-2 py-0.5 rounded-md border text-[11px] font-bold {{ \App\Support\Risk\RiskPalette::status($risk->status) }}">{{ $risk->status }}</span>
@if ($risk->is_overdue)
    <span class="mt-1 inline-flex items-center gap-1 whitespace-nowrap px-2 py-0.5 rounded-md border text-[11px] font-bold bg-red-50 text-red-700 border-red-200">
        <i class="fa-solid fa-clock text-[9px]"></i> Terlambat
    </span>
@endif
