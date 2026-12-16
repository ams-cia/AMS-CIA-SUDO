{{-- Kartu ringkasan 3D untuk halaman daftar (gaya "ANNUAL AUDIT 3D" di app.css, scope .ams-aa3d).
     Klik = filter: kirim aksi lewat x-on:click, dan ekspresi Alpine status aktif lewat :active="...".
     bar = porsi 0–100 (garis bawah), barLabel = teks kecil di kanan garis. --}}
@props(['tone' => 'aa-tone-brand', 'label', 'value', 'icon', 'hint' => null, 'bar' => null, 'barLabel' => null, 'delay' => 0, 'active' => null, 'static' => false])
{{-- static = ringkasan saja (bukan filter): dirender sebagai <div> --}}
<{{ $static ? 'div' : 'button type=button' }} {{ $attributes->class(['aa-card aa-kpi text-left', $tone]) }} style="animation-delay: {{ $delay }}ms"
    @if ($active) x-bind:class="({{ $active }}) && 'is-active'" @endif>
    <div class="flex items-start justify-between gap-3">
        <p class="aa-kpi-value" data-countup="{{ (int) $value }}">{{ $value }}</p>
        <span class="aa-icon aa-icon-sm" aria-hidden="true"><i class="fa-solid {{ $icon }}"></i></span>
    </div>
    <p class="mt-2 aa-kpi-label">{{ $label }}</p>
    @if ($hint)
        <p class="mt-0.5 text-[10px] text-gray-400 truncate" title="{{ $hint }}">{{ $hint }}</p>
    @endif
    @if ($bar !== null)
        <div class="mt-2 flex items-center gap-2">
            <div class="aa-kpi-track flex-1"><div class="aa-kpi-fill" style="width: {{ max(0, min(100, (int) $bar)) }}%"></div></div>
            <span class="text-[10px] font-bold text-gray-400 tabular-nums whitespace-nowrap">{{ $barLabel ?? ((int) $bar).'%' }}</span>
        </div>
    @endif
    {{ $slot }}
</{{ $static ? 'div' : 'button' }}>
