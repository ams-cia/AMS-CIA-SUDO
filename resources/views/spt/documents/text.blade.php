{{--
    Render isi bagian SPT sesuai template resmi.
    $style = 'letters'    -> butir berpenanda menjadi daftar a., b., c. (indentasi gantung)
    $style = 'paragraphs' -> butir menjadi paragraf tanpa nomor; butir penutup diberi jarak satu baris
--}}
@php
    $parsed = \App\Support\SptText::parse($text);
    $items = $parsed['items'];

    if ($parsed['list'] && $style === 'paragraphs' && count($items) >= 3) {
        array_splice($items, count($items) - 1, 0, [null]);
    }
@endphp
@if ($parsed['list'] && $style === 'letters')
@foreach ($items as $i => $item)<div class="spt-alpha"><span class="spt-alpha-marker">{{ \App\Support\SptText::letter($i) }}</span><span class="spt-alpha-text">{!! \App\Support\SptText::inline($item) !!}</span></div>@endforeach
@else
@foreach ($items as $item)@if ($item === null)<p class="spt-p spt-blank" aria-hidden="true"></p>@else<p class="spt-p">{!! \App\Support\SptText::inline($item) !!}</p>@endif @endforeach
@endif
