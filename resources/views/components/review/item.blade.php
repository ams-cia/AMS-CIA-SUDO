{{--
    Satu item yang ditinjau pada panel kiri ruang kerja review.
    $item   : key, mark, title, tone (done|wait|bad|info|idle)
    $status : label status · $badge : label abu-abu di kanan · $alert : ['title', 'text', 'tone'] (opsional)
    $blocks : [['label', 'text', 'target' => selector dokumen]] — teks dengan sorotan yang dapat diklik
    $verdict / $by : kesimpulan & siapa yang memutuskan
--}}
@props(['item', 'active' => false, 'status', 'badge' => null, 'meta' => null, 'alert' => null, 'blocks' => [], 'verdict' => null, 'by' => null])
@use('App\Support\ReviewText')
@php $icons = ['done' => 'fa-regular fa-circle-check', 'wait' => 'fa-regular fa-clock', 'bad' => 'fa-regular fa-circle-xmark', 'info' => 'fa-regular fa-eye', 'idle' => 'fa-regular fa-circle']; @endphp
<section class="rvw-item is-{{ $item['tone'] }}" data-rvw-item="{{ $item['key'] }}" @unless ($active) hidden @endunless>
    <h2 class="rvw-item-title"><span class="rvw-mark"><b>{{ $item['mark'] }}</b></span><span>{{ $item['title'] }}</span></h2>
    @if ($meta)<p class="rvw-item-meta">{{ $meta }}</p>@endif

    <div class="rvw-status">
        <span class="rvw-status-label"><i class="{{ $icons[$item['tone']] }}"></i> {{ $status }}</span>
        @if ($badge)<span class="rvw-badge">{{ $badge }}</span>@endif
    </div>

    @if ($alert)
        <div class="rvw-alert is-{{ $alert['tone'] ?? 'bad' }}">
            <i class="fa-solid fa-triangle-exclamation"></i>
            <div><strong>{{ $alert['title'] }}</strong>@if (! empty($alert['text']))<span>{{ $alert['text'] }}</span>@endif</div>
        </div>
    @endif

    @foreach ($blocks as $block)
        @php $text = ReviewText::plain($block['text'] ?? null); $fold = mb_strlen($text) > ReviewText::FOLD; @endphp
        <div class="rvw-block{{ $fold ? ' is-folded' : '' }}" data-target="{{ $block['target'] ?? '' }}">
            <button type="button" class="rvw-block-label" data-rvw-jump title="Tunjukkan di dokumen">{{ $block['label'] }} <i class="fa-regular fa-eye"></i></button>
            @if ($text !== '')
                <p class="rvw-block-text">{{ ReviewText::cites($text) }}</p>
                @if ($fold)<button type="button" class="rvw-more" data-rvw-more>Selengkapnya</button>@endif
            @else
                <p class="rvw-block-text is-empty">Belum diisi.</p>
            @endif
        </div>
    @endforeach

    @if ($verdict)<p class="rvw-verdict"><i class="{{ $icons[$item['tone']] }}"></i> {{ $verdict }}</p>@endif
    @if ($by)<div class="rvw-by"><i class="{{ $icons[$item['tone']] }}"></i> <span>{{ $by }}</span></div>@endif
    {{ $slot }}
</section>
