{{--
    Dokumen Executive Summary format resmi DA-010 (contoh: docs/DA-010 EXSUM 2025.docx):
    kop → EXECUTIVE SUMMARY + Nomor → Kepada/Tembusan/Dari/Perihal/Tanggal → pembuka → poin hasil pemeriksaan
    (bernomor, masing-masing diberi rating High / Moderate / Low) → rekomendasi "(UIC) agar …" → penutup → tanda tangan.
    Lesson learned TIDAK dicetak. Dibagi per halaman A4 oleh resources/js/doc-paginate.js (data-lhp-document,
    "Halaman x dari y"). Parameter: $exsum (items dimuat).
--}}
@php
    use App\Models\Exsum;

    $logo = asset('images/logo-citilink.png');
    $address = ['PT Citilink Indonesia', 'Management Office', 'Citilink Management Building', 'Jalan M2, Soekarno - Hatta International Airport',
        'Tangerang, 15000, Banten Indonesia', 'Tromol Pos 123 TNG 15000', 'Phone   : +62 3950 9000', 'Website : www.citilink.co.id'];
    $items = $exsum->items;
    $recommendations = $items->filter(fn ($item) => filled($item->rekomendasi))->values();
    $para = fn (?string $text) => nl2br(e(trim((string) $text)), false);
@endphp

@once
    @include('lhp.document-styles')
    <style>
        .exsum-title { text-align: center; font-weight: 700; font-size: 13pt; text-decoration: underline; margin: 0 0 1mm; letter-spacing: .02em; }
        .exsum-number { text-align: center; margin: 0 0 7mm; }
        .exsum-doc .lhp-meta { margin-left: 0; }
        .exsum-doc .lhp-meta td:first-child { width: 22mm; }
        .exsum-p { text-align: justify; margin: 0 0 3mm; }
        .exsum-list { margin: 0 0 4mm; padding-left: 7mm; list-style: decimal; text-align: justify; }
        .exsum-list li { margin-bottom: 2mm; padding-left: 1mm; }
        .exsum-rating { display: inline-block; margin-left: 1.5mm; padding: 0 1.6mm; border: 1px solid currentColor; border-radius: 1mm; font-size: 8.5pt; font-weight: 700; line-height: 1.45; white-space: nowrap; vertical-align: 1px; }
        .exsum-rating-empty { color: #9ca3af; font-style: italic; font-weight: 400; }
    </style>
@endonce

<div class="lhp-doc exsum-doc" data-lhp-document data-exsum-document>
    <table class="lhp-sheet lhp-first" data-exsum-page="letter">
        <thead><tr><td><div class="lhp-head"><span>CONFIDENTIAL</span><img src="{{ $logo }}" alt="Citilink"></div></td></tr></thead>
        <tbody><tr><td>
            <div class="lhp-address">{{ implode("\n", $address) }}</div>
            <div class="exsum-title">EXECUTIVE SUMMARY</div>
            <div class="exsum-number" data-exsum-field="nomor">Nomor: {{ $exsum->nomor }}</div>

            <table class="lhp-meta" data-exsum-meta>
                <tr><td>Kepada</td><td>:</td><td>{{ $exsum->kepada ?: '-' }}</td></tr>
                <tr><td>Tembusan</td><td>:</td><td>{{ $exsum->tembusan ?: '-' }}</td></tr>
                <tr><td>Dari</td><td>:</td><td>{{ $exsum->dari ?: '-' }}</td></tr>
                <tr><td>Perihal</td><td>:</td><td>{{ $exsum->perihal }}</td></tr>
                <tr><td>Tanggal</td><td>:</td><td>{{ $exsum->tanggal?->locale('id')->translatedFormat('d F Y') }}</td></tr>
            </table>

            <p class="exsum-p">Dengan hormat,</p>
            <p class="exsum-p" data-exsum-field="pembuka">{!! $para($exsum->pembuka) !!}</p>

            <p class="exsum-p">Berdasarkan hasil pemeriksaan atas dokumen-dokumen yang ada dapat disampaikan sebagai berikut:</p>
            <ol class="exsum-list" data-exsum-points>
                @forelse ($items as $item)
                    <li data-exsum-item="{{ $item->id }}">
                        {!! $para($item->poin) ?: '<span class="lhp-empty">Poin belum diisi.</span>' !!}
                        @if (in_array($item->rating, Exsum::RATINGS, true))
                            <span class="exsum-rating" style="color: {{ Exsum::RATING_STYLES[$item->rating]['hex'] }};" data-exsum-rating>{{ $item->rating }}</span>
                        @else
                            <span class="exsum-rating exsum-rating-empty">rating belum diisi</span>
                        @endif
                    </li>
                @empty
                    <li class="lhp-empty">Belum ada poin hasil pemeriksaan.</li>
                @endforelse
            </ol>

            @if ($recommendations->isNotEmpty())
                <p class="exsum-p">Sehubungan dengan hal tersebut kami merekomendasikan kepada:</p>
                <ol class="exsum-list" data-exsum-recommendations>
                    @foreach ($recommendations as $item)
                        <li><strong>{{ $item->uic ?: 'Divisi terkait' }}</strong> agar {!! $para(Exsum::withoutAgar($item->rekomendasi)) !!}</li>
                    @endforeach
                </ol>
            @endif

            @if ($exsum->penutup)
                <p class="exsum-p" style="margin-top: 5mm;" data-exsum-field="penutup">{!! $para($exsum->penutup) !!}</p>
            @endif

            <div class="lhp-sign" style="break-inside: avoid;">
                <div>Hormat kami,</div>
                <div class="lhp-sign-title" style="margin-top: 3mm;">{{ $exsum->signer_title ?: 'Internal Audit Group Head' }}</div>
                <div class="lhp-sign-name">{{ $exsum->signer_name ?: '........................................' }}</div>
            </div>
        </td></tr></tbody>
    </table>
</div>
