{{-- Lencana Risk Level: selalu disertai teks, tidak hanya warna. Variabel: $level (nama level). --}}
@php $levelStyle = \App\Support\Risk\RiskPalette::level($level); @endphp
<span class="inline-flex items-center gap-1.5 whitespace-nowrap px-2 py-0.5 rounded-md border text-[11px] font-bold {{ $levelStyle['badge'] }}">
    <span class="w-1.5 h-1.5 rounded-full {{ $levelStyle['dot'] }}"></span>{{ $level }}
</span>
