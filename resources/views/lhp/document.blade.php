{{--
    Dokumen LHP format resmi (acuan: LHP 005-2025):
    Sampul → Daftar Isi → Surat pengantar + I. Kesimpulan dan Rekomendasi → II. Hasil Pemeriksaan
    (A. Pendahuluan, B. Uraian Hasil Pemeriksaan, C. Lampiran: Surat Tugas, Surat Kuasa, Matriks Tindak Lanjut).
    Tiap bagian adalah tabel .lhp-sheet: <thead> berisi logo sehingga berulang di setiap halaman saat dicetak.
    Parameter: $lhp (spt + relasinya dimuat), $mtlRows.
--}}
@php
    use App\Models\Lhp;

    $spt = $lhp->spt;
    $judul = mb_strtoupper($lhp->judul_lhp);
    $tanggal = $lhp->tanggal_lhp?->locale('id')->translatedFormat('d F Y');
    $lampiran = $lhp->lampiranLines();
    $signerTitle = $lhp->signer_title ?: $lhp->dari;
    $signerName = $lhp->signer_name ?: $spt?->penanggungjawab?->name;
    $headings = $lhp->uraianHeadings();
    $logo = asset('images/logo-citilink.png');
    $address = ['PT Citilink Indonesia', 'Management Office', 'Citilink Management Building', 'Jalan M2, Soekarno - Hatta International Airport',
        'Tangerang, 15000, Banten Indonesia', 'Tromol Pos 123 TNG 15000', 'Phone   : +62 3950 9000', 'Website : www.citilink.co.id'];
@endphp

@once
    <style>
        .lhp-doc { color: #000; font-family: Calibri, Carlito, 'Segoe UI', Arial, sans-serif; font-size: 11pt; line-height: 1.35; }
        .lhp-doc * { font-family: inherit; }
        .lhp-sheet { width: 210mm; margin: 0 auto 8mm; background: #fff; border-collapse: collapse; table-layout: fixed; box-shadow: 0 1px 8px rgba(0, 0, 0, .18); }
        .lhp-sheet > thead > tr > td, .lhp-sheet > tbody > tr > td { padding: 0 25mm 0 30mm; vertical-align: top; }
        .lhp-sheet > tbody > tr > td { padding-bottom: 18mm; }
        .lhp-head { height: 34mm; position: relative; }
        .lhp-head img { position: absolute; top: 12mm; right: -8mm; width: 50mm; height: auto; }
        .lhp-head span { position: absolute; top: 7mm; right: -6mm; width: 46mm; text-align: center; font-size: 10pt; font-weight: 700; letter-spacing: .08em; color: rgba(0, 122, 94, .16); }
        .lhp-address { margin-top: -28mm; margin-left: -12mm; margin-bottom: 8mm; font-family: Tahoma, Verdana, Arial, sans-serif; font-size: 7.5pt; line-height: 1.25; white-space: pre; }
        .lhp-address * { font-family: inherit; }
        .lhp-cover-body { height: 240mm; display: flex; flex-direction: column; text-align: center; font-weight: 700; }
        .lhp-cover-title { margin-top: 14mm; font-size: 14pt; line-height: 1.9; }
        .lhp-cover-foot { margin-top: auto; font-size: 11pt; line-height: 1.5; }
        .lhp-title { text-align: center; font-weight: 700; text-decoration: underline; margin: 2mm 0 9mm; }
        .lhp-toc-title { text-align: center; font-size: 14pt; font-weight: 700; margin: 4mm 0 12mm; }
        .lhp-toc { font-weight: 700; margin: 0 6mm; }
        .lhp-toc div { padding: 1.6mm 0; }
        .lhp-toc .l1 { padding-left: 6mm; }
        .lhp-toc .l2 { padding-left: 14mm; }
        .lhp-meta { border-collapse: collapse; margin: 0 0 7mm 10mm; }
        .lhp-meta td { padding: .4mm 0; vertical-align: top; }
        .lhp-meta td:first-child { width: 27mm; }
        .lhp-meta td:nth-child(2) { width: 6mm; text-align: center; }
        .lhp-h1 { font-weight: 700; margin: 5mm 0 2mm; display: flex; gap: 5mm; }
        .lhp-h2 { font-weight: 700; margin: 3mm 0 2mm 8mm; }
        .lhp-h3 { font-weight: 700; margin: 4mm 0 1mm 13mm; }
        .lhp-in1 { margin-left: 10mm; }
        .lhp-in2 { margin-left: 19mm; }
        .lhp-in-b { margin-left: 13mm; }
        .lhp-rich { text-align: justify; overflow-wrap: anywhere; }
        .lhp-rich p { margin: 0 0 3mm; }
        .lhp-rich ol, .lhp-rich ul { margin: 0 0 3mm; padding-left: 6mm; }
        .lhp-rich ol { list-style: decimal; }
        .lhp-rich ul { list-style: disc; }
        .lhp-rich li { margin-bottom: .8mm; }
        .lhp-rich h2, .lhp-rich h3, .lhp-rich h4 { font-size: 11pt; font-weight: 700; margin: 4mm 0 1.5mm; text-align: left; break-after: avoid; }
        .lhp-rich table { border-collapse: collapse; max-width: 100%; margin: 0 auto 3mm; font-size: 8.5pt; }
        .lhp-rich td, .lhp-rich th { border: 1px solid #6b7280; padding: .6mm 1.6mm; vertical-align: top; text-align: left; }
        .lhp-rich img { max-width: 100%; height: auto; display: block; margin: 0 auto 3mm; }
        .lhp-rich a { color: #1d4ed8; text-decoration: underline; }
        .lhp-empty { color: #9ca3af; font-style: italic; }
        .lhp-sign { margin-top: 10mm; }
        .lhp-sign-title { font-weight: 700; text-transform: uppercase; }
        .lhp-sign-name { margin-top: 22mm; font-weight: 700; text-transform: uppercase; text-decoration: underline; }
        .lhp-frame { border: 1px solid #6b7280; padding: 3mm; overflow: hidden; }
        .lhp-frame .spt-paper { zoom: .7; margin: 0 auto; box-shadow: none; }
        .lhp-frame img.lhp-kuasa { max-width: 100%; height: auto; display: block; margin: 0 auto; }
        .lhp-frame iframe { width: 100%; height: 235mm; border: 0; }
        .lhp-break { break-before: page; }
        /* Lampiran 3: Matriks Tindak Lanjut (lanskap) */
        .lhp-sheet.lhp-mtl { width: 297mm; }
        .lhp-sheet.lhp-mtl > thead > tr > td, .lhp-sheet.lhp-mtl > tbody > tr > td { padding-left: 18mm; padding-right: 18mm; }
        .lhp-mtl .lhp-address { margin-left: 0; }
        .lhp-mtl-title { text-align: center; font-weight: 700; line-height: 1.5; margin-bottom: 4mm; }
        .lhp-mtl-title u { text-underline-offset: 1mm; }
        .lhp-mtl-table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 10pt; }
        .lhp-mtl-table th { background: #2fb24c; color: #fff; font-weight: 700; text-align: center; vertical-align: middle; border: 1px solid #1f7a34; padding: 1.5mm; }
        .lhp-mtl-table td { border: 1px solid #374151; padding: 1.5mm 2mm; vertical-align: top; text-align: justify; overflow-wrap: anywhere; }
        .lhp-mtl-table td.c { text-align: center; }
        .lhp-mtl-table ol { margin: 0; padding-left: 5mm; list-style: decimal; }

        @media print {
            @page { size: A4; margin: 0 0 14mm; @bottom-center { content: counter(page); font-family: Calibri, Arial, sans-serif; font-size: 11pt; } }
            @page lhp-plain { @bottom-center { content: none; } }
            @page lhp-landscape { size: A4 landscape; margin: 0 0 12mm; }
            .lhp-sheet { box-shadow: none; margin: 0 auto; break-before: page; }
            .lhp-sheet:first-child { break-before: auto; }
            .lhp-sheet.lhp-plain { page: lhp-plain; }
            .lhp-sheet.lhp-first { counter-reset: page 1; }
            .lhp-sheet.lhp-mtl { page: lhp-landscape; }
            .lhp-sheet > tbody > tr > td { padding-bottom: 4mm; }
            .lhp-frame iframe { display: none; }
            .lhp-print-note { display: block !important; }
        }
        .lhp-print-note { display: none; }
    </style>
@endonce

<div class="lhp-doc" data-lhp-document>
    {{-- ===== Sampul ===== --}}
    <table class="lhp-sheet lhp-plain" data-lhp-page="cover">
        <thead><tr><td><div class="lhp-head"><span>CONFIDENTIAL</span><img src="{{ $logo }}" alt="Citilink"></div></td></tr></thead>
        <tbody><tr><td>
            <div class="lhp-cover-body">
                <div class="lhp-cover-title">
                    <div>LAPORAN HASIL PEMERIKSAAN</div>
                    <div>{{ $judul }}</div>
                    <div style="margin-top: 7mm;">NOMOR: {{ $lhp->nomor_lhp }}</div>
                    <div>TANGGAL {{ mb_strtoupper((string) $tanggal) }}</div>
                </div>
                <div class="lhp-cover-foot">
                    <div>INTERNAL AUDIT</div>
                    <div>PT CITILINK INDONESIA</div>
                </div>
            </div>
        </td></tr></tbody>
    </table>

    {{-- ===== Daftar Isi ===== --}}
    <table class="lhp-sheet lhp-plain" data-lhp-page="toc">
        <thead><tr><td><div class="lhp-head"><span>CONFIDENTIAL</span><img src="{{ $logo }}" alt="Citilink"></div></td></tr></thead>
        <tbody><tr><td>
            <div class="lhp-address">{{ implode("\n", $address) }}</div>
            <div class="lhp-toc-title">DAFTAR ISI</div>
            <div class="lhp-toc">
                <div>I.&nbsp;&nbsp;KESIMPULAN DAN REKOMENDASI</div>
                <div>II.&nbsp;HASIL PEMERIKSAAN</div>
                <div class="l1">A.&nbsp;&nbsp;&nbsp;PENDAHULUAN</div>
                @foreach (Lhp::PENDAHULUAN as $index => $field)
                    <div class="l2">{{ $index + 1 }}.&nbsp;&nbsp;&nbsp;{{ Lhp::RICH_FIELDS[$field] }}</div>
                @endforeach
                <div class="l1">B.&nbsp;&nbsp;&nbsp;URAIAN HASIL PEMERIKSAAN</div>
                @foreach ($headings as $text)
                    <div class="l2">{{ preg_match('~^\s*(\d+|[a-z])[.)]~i', $text) ? $text : ($loop->iteration.'.   '.$text) }}</div>
                @endforeach
                <div class="l1">C.&nbsp;&nbsp;&nbsp;LAMPIRAN</div>
            </div>
        </td></tr></tbody>
    </table>

    {{-- ===== Surat pengantar + I. Kesimpulan dan Rekomendasi ===== --}}
    <table class="lhp-sheet lhp-first" data-lhp-page="letter">
        <thead><tr><td><div class="lhp-head"><span>CONFIDENTIAL</span><img src="{{ $logo }}" alt="Citilink"></div></td></tr></thead>
        <tbody><tr><td>
            <div class="lhp-address">{{ implode("\n", $address) }}</div>
            <div class="lhp-title">LAPORAN HASIL PEMERIKSAAN</div>

            <table class="lhp-meta">
                <tr><td>Kepada Yth</td><td>:</td><td>{{ $lhp->kepada ?: '-' }}</td></tr>
                <tr><td>Tembusan</td><td>:</td><td>{{ $lhp->tembusan ?: '-' }}</td></tr>
                <tr><td>Dari</td><td>:</td><td>{{ $lhp->dari ?: '-' }}</td></tr>
                <tr><td>Perihal</td><td>:</td><td>{{ $lhp->judul_lhp }}</td></tr>
                <tr><td>Nomor</td><td>:</td><td>{{ $lhp->nomor_lhp }}</td></tr>
                <tr><td>Lampiran</td><td>:</td><td>
                    @forelse ($lampiran as $line)
                        <div>{{ count($lampiran) > 1 ? $loop->iteration.'.   ' : '' }}{{ $line }}</div>
                    @empty
                        -
                    @endforelse
                </td></tr>
                <tr><td>Tanggal</td><td>:</td><td>{{ $tanggal }}</td></tr>
            </table>

            <div class="lhp-rich lhp-in1">{!! $lhp->rich('pembuka') !!}</div>

            <div class="lhp-h1 lhp-in1"><span>I.</span><span>KESIMPULAN DAN REKOMENDASI</span></div>
            <div class="lhp-rich lhp-in2">
                {!! $lhp->rich('kesimpulan') ?: '<p class="lhp-empty">Kesimpulan belum diisi.</p>' !!}
                {!! $lhp->rich('rekomendasi') !!}
            </div>

            @if ($lhp->penutup)
                <div class="lhp-rich lhp-in1" style="margin-top: 6mm;"><p>{!! nl2br(e($lhp->penutup), false) !!}</p></div>
            @endif

            <div class="lhp-sign lhp-in1" style="break-inside: avoid;">
                <div>Hormat kami,</div>
                <div class="lhp-sign-title" style="margin-top: 3mm;">{{ $signerTitle ?: 'Internal Audit' }}</div>
                <div class="lhp-sign-name">{{ $signerName ?: '........................................' }}</div>
            </div>
        </td></tr></tbody>
    </table>

    {{-- ===== II. Hasil Pemeriksaan: A. Pendahuluan, B. Uraian, C. Lampiran 1 & 2 ===== --}}
    <table class="lhp-sheet" data-lhp-page="result">
        <thead><tr><td><div class="lhp-head"><span>CONFIDENTIAL</span><img src="{{ $logo }}" alt="Citilink"></div></td></tr></thead>
        <tbody><tr><td>
            <div class="lhp-h1"><span>II.</span><span>HASIL PEMERIKSAAN</span></div>
            <div class="lhp-h2">A. PENDAHULUAN</div>
            @foreach (Lhp::PENDAHULUAN as $index => $field)
                <div class="lhp-h3">{{ $index + 1 }}. {{ Lhp::RICH_FIELDS[$field] }}</div>
                <div class="lhp-rich lhp-in2">{!! $lhp->rich($field) ?: '<p class="lhp-empty">Belum diisi.</p>' !!}</div>
            @endforeach

            <div class="lhp-h2 lhp-break">B. URAIAN HASIL PEMERIKSAAN</div>
            <div class="lhp-rich lhp-in-b" data-lhp-uraian>{!! $lhp->rich('uraian_hasil') ?: '<p class="lhp-empty">Uraian hasil pemeriksaan belum diisi.</p>' !!}</div>

            <div class="lhp-h2 lhp-break">C. LAMPIRAN</div>
            <div class="lhp-h3" style="margin-top: 0;">1. Surat Tugas</div>
            <div class="lhp-frame lhp-in-b" data-lhp-spt>
                @if ($spt)
                    @include('spt.documents.official', ['spt' => $spt, 'interactive' => false])
                @else
                    <p class="lhp-empty">SPT tidak ditemukan.</p>
                @endif
            </div>

            @if ($lhp->surat_kuasa_path)
                <div class="lhp-h3 lhp-break">2. Surat Kuasa</div>
                <div class="lhp-frame lhp-in-b" data-lhp-surat-kuasa>
                    @if ($lhp->suratKuasaIsImage())
                        <img class="lhp-kuasa" src="{{ route('lhps.surat-kuasa', $lhp) }}" alt="Surat Kuasa">
                    @else
                        <iframe src="{{ route('lhps.surat-kuasa', $lhp) }}" title="Surat Kuasa"></iframe>
                        <p class="lhp-print-note">Surat Kuasa terlampir sebagai berkas PDF terpisah: {{ $lhp->surat_kuasa_name }}.</p>
                    @endif
                </div>
            @endif
        </td></tr></tbody>
    </table>

    {{-- ===== C. Lampiran: Matriks Tindak Lanjut (lanskap) ===== --}}
    <table class="lhp-sheet lhp-mtl" data-lhp-page="mtl">
        <thead><tr><td><div class="lhp-head"><span>CONFIDENTIAL</span><img src="{{ $logo }}" alt="Citilink"></div></td></tr></thead>
        <tbody><tr><td>
            <div class="lhp-address">{{ implode("\n", $address) }}</div>
            <div class="lhp-mtl-title">
                <div><u>{{ $lhp->surat_kuasa_path ? 3 : 2 }}. MATRIKS TINDAK LANJUT</u></div>
                <div>{{ $judul }}</div>
                <div>REF. {{ $spt?->nomor_surat ?? '-' }}</div>
            </div>
            <table class="lhp-mtl-table">
                <colgroup>
                    <col style="width: 5%"><col style="width: 23%"><col style="width: 34%"><col style="width: 8%">
                    <col style="width: 8%"><col style="width: 7%"><col style="width: 9%"><col style="width: 6%">
                </colgroup>
                <thead>
                    <tr><th>No</th><th>Temuan</th><th>Rekomendasi</th><th>UIC</th><th>Direktorat</th><th>Status Tindak Lanjut</th><th>Keterangan Tindak Lanjut</th><th>Target Waktu</th></tr>
                </thead>
                <tbody>
                    @forelse ($mtlRows as $row)
                        <tr>
                            <td class="c">{{ $loop->iteration }}</td>
                            <td>{!! nl2br(e($row['temuan']), false) !!}</td>
                            <td>
                                @if (count($row['rekomendasi']) > 1)
                                    <ol>@foreach ($row['rekomendasi'] as $text)<li>{!! nl2br(e($text), false) !!}</li>@endforeach</ol>
                                @else
                                    {!! nl2br(e($row['rekomendasi'][0] ?? '-'), false) !!}
                                @endif
                            </td>
                            <td class="c">{{ $row['uic'] }}</td>
                            <td class="c">{{ $row['direktorat'] }}</td>
                            <td class="c"><em>{{ $row['status'] }}</em></td>
                            <td>{{ $row['keterangan'] }}</td>
                            <td class="c">{{ $row['target'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="c lhp-empty">Belum ada temuan (DTS) pada SPT ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </td></tr></tbody>
    </table>
</div>
