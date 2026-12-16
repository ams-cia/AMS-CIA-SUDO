{{-- Kartu hijau 3D dengan cincin persentase (mis. "KKP Saya", "Tingkat Penyelesaian").
     percent = isi cincin; ringLabel = teks di tengah cincin (default "{percent}%"); slot = baris keterangan.
     spread = [[label, jumlah, class warna], ...]: saat kartu selebar baris (layar menengah) tampil sebagai bar sebaran.
     span = class lebar kartu di grid; spreadClass = kapan bar sebaran tampil. --}}
@props(['percent' => 0, 'ringLabel' => null, 'title', 'icon' => 'fa-user-check', 'value' => null, 'delay' => 240, 'spread' => [], 'spreadTitle' => 'Sebaran Status',
    'span' => 'col-span-2 lg:col-span-4 2xl:col-span-1', 'spreadClass' => 'hidden lg:block 2xl:hidden'])
@php
    $percent = max(0, min(100, (int) round($percent)));
    $ringLength = 2 * M_PI * 30;
    $spreadTotal = array_sum(array_map(fn ($item) => (int) $item[1], $spread));
@endphp
<div {{ $attributes->class(['aa-card aa-hero flex items-center gap-4', $span]) }} style="animation-delay: {{ $delay }}ms">
    <div class="aa-ring" x-data="{ shown: 0 }" x-init="requestAnimationFrame(() => shown = {{ $percent }})">
        <svg width="76" height="76" viewBox="0 0 76 76" class="-rotate-90" aria-hidden="true">
            <circle cx="38" cy="38" r="30" fill="none" stroke-width="8" class="aa-ring-track" />
            <circle cx="38" cy="38" r="30" fill="none" stroke-width="8" class="aa-ring-bar"
                stroke-dasharray="{{ $ringLength }}" stroke-dashoffset="{{ $ringLength }}"
                x-bind:stroke-dashoffset="{{ $ringLength }} * (1 - shown / 100)" />
        </svg>
        <span class="aa-ring-label">
            @if ($ringLabel !== null)
                <span class="text-[.8rem]">{{ $ringLabel }}</span>
            @else
                <span data-countup="{{ $percent }}">{{ $percent }}</span><small>%</small>
            @endif
        </span>
    </div>
    <div class="min-w-0">
        <p class="text-[10.5px] font-extrabold uppercase tracking-widest text-white/80"><i class="fa-solid {{ $icon }} mr-1"></i> {{ $title }}</p>
        @if ($value !== null)
            <p class="mt-0.5 text-2xl font-black leading-none" data-countup="{{ (int) $value }}">{{ $value }}</p>
        @endif
        <div class="mt-1.5 text-[10px] text-white/80 leading-snug space-y-0.5">{{ $slot }}</div>
    </div>
    @if ($spread && $spreadTotal)
        <div class="{{ $spreadClass }} flex-1 min-w-0 pl-6 ml-2 border-l border-white/15">
            <p class="text-[10.5px] font-extrabold uppercase tracking-widest text-white/80 mb-2">{{ $spreadTitle }}</p>
            <div class="flex h-3 rounded-full overflow-hidden bg-white/15 shadow-inner">
                @foreach ($spread as [$label, $count, $color])
                    @if ($count)
                        <div class="{{ $color }} border-r-2 border-white/30 last:border-r-0" style="width: {{ $count / $spreadTotal * 100 }}%" title="{{ $label }}: {{ $count }}"></div>
                    @endif
                @endforeach
            </div>
            <div class="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-[11px] text-white/90">
                @foreach ($spread as [$label, $count, $color])
                    <span class="inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-full {{ $color }}"></span>{{ $label }} <strong class="tabular-nums">{{ $count }}</strong></span>
                @endforeach
            </div>
        </div>
    @endif
</div>
