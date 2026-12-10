{{-- Bandingkan isi dua file Word / dua spreadsheet (teks paragraf / nilai sel). Perilaku: resources/js/documents/compare.js --}}
<x-app-layout>
    @php
        $side = fn ($document) => ['title' => $document->title, 'code' => $document->doc_code, 'extension' => $document->extension, 'content' => route('documents.content', $document), 'open' => route('documents.open', $document)];
    @endphp
    <div class="dc" data-doc-compare data-kind="{{ $left->editor_kind }}" data-left="{{ json_encode($side($left)) }}" data-right="{{ json_encode($side($right)) }}">
        <header class="dc-head">
            <a href="{{ route('documents.index') }}" class="dw-icon" title="Kembali ke Documents" aria-label="Kembali"><i class="fa-solid fa-chevron-left"></i></a>
            <h1>Bandingkan {{ $left->editor_kind === 'word' ? 'Dokumen Word' : 'Spreadsheet' }} <small data-summary></small></h1>
            <p class="dc-legend"><span style="--c: #fca5a5">hanya di kiri</span><span style="--c: #86efac">hanya di kanan</span></p>
        </header>
        <div class="dc-scroll">
            <p class="dc-message" data-message><i class="fa-solid fa-spinner fa-spin"></i> Membandingkan…</p>
            <table hidden>
                <thead><tr><th class="is-ref" data-ref>Bagian</th><th><a href="{{ route('documents.open', $left) }}">{{ $left->title }}</a> <small>{{ $left->doc_code }}</small></th><th><a href="{{ route('documents.open', $right) }}">{{ $right->title }}</a> <small>{{ $right->doc_code }}</small></th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
    @vite('resources/js/documents/compare.js')
</x-app-layout>
