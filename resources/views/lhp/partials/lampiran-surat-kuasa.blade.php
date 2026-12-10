{{-- Isi Lampiran 2 Surat Kuasa. Parameter: $lhp. --}}
@if ($lhp->suratKuasaIsImage())
    <img class="lhp-kuasa" src="{{ route('lhps.surat-kuasa', $lhp) }}" alt="Surat Kuasa">
@else
    <div class="lhp-pdf-pages" data-pdf-pages="{{ route('lhps.surat-kuasa', $lhp) }}">
        <p class="lhp-empty" data-pdf-loading>Memuat Surat Kuasa…</p>
    </div>
@endif
