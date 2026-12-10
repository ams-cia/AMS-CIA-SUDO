{{-- Isi Lampiran 1 Surat Tugas. Parameter: $spt. --}}
@if ($spt && $spt->signed_file_path)
    @php $signedUrl = route('spt.signed', $spt); @endphp
    @if (in_array(strtolower(pathinfo($spt->signed_file_path, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg'], true))
        <img class="lhp-kuasa" src="{{ $signedUrl }}" alt="SPT bertanda tangan {{ $spt->nomor_surat }}" data-lhp-spt-signed>
    @else
        <div class="lhp-pdf-pages" data-pdf-pages="{{ $signedUrl }}" data-lhp-spt-signed>
            <p class="lhp-empty" data-pdf-loading>Memuat SPT bertanda tangan…</p>
        </div>
    @endif
@elseif ($spt)
    <p class="lhp-spt-warning" data-lhp-spt-unsigned>SPT bertanda tangan belum diunggah oleh Penyelia — sementara ditampilkan versi sistem (draft) SPT.</p>
    @include('spt.documents.official', ['spt' => $spt, 'interactive' => false])
@else
    <p class="lhp-empty">SPT tidak ditemukan.</p>
@endif
