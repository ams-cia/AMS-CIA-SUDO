{{--
    Kertas Kerja Pemeriksaan (KKP) — meniru template resmi DA-005KKP:
    A4, margin 25,4 mm (1 inci) semua sisi, header 12,5 mm.
    Header : logo Citilink rata kanan + "Satuan Pengawasan Intern" (Calibri 9 pt, tebal miring).
    Halaman 1 : judul, identitas pemeriksaan, rencana pengujian, tabel Nomor KKP | Tanggal,
                lalu tabel Judul KKP / Disiapkan oleh / Direview oleh dan HASIL ANALISIS bagian 1.
    Halaman 2 dst. : satu halaman per Judul KKP berikutnya (tabel Judul KKP + HASIL ANALISIS).
--}}
@php
    $engagement = $paper->engagement;
    $dash = '.................';
    $person = fn ($user) => $user?->formatted_name;
    $obyek = $engagement?->department?->name;
    $planRows = [
        'tujuan' => 'Tujuan Pemeriksaan',
        'ruang_lingkup' => 'Ruang Lingkup Pemeriksaan',
        'identifikasi_risiko' => 'Identifikasi Resiko',
        'teknik' => 'Teknik Pengumpulan dan Pengujian Data',
    ];
    // Isian panjang/bernomor: label sebaris sendiri, isi dimulai di bawahnya selebar halaman
    $planBlocks = ['tujuan', 'ruang_lingkup', 'identifikasi_risiko'];
    // KKP tanpa data bagian (sebelum migrasi) memakai kolom KKP sebagai bagian 1
    $sections = $paper->sections->isNotEmpty() ? $paper->sections : collect([$paper]);
    $reviewer = $paper->reviewer ?? $paper->ketuaTim;
    // data-section = bagian yang dapat diblok & dikomentari saat reviu (WorkingPaper::commentableSections)
    $anchor = fn (?string $key) => $key ? 'data-section="'.e($key).'"' : '';
    $sectionKey = fn ($section, string $field) => $section instanceof \App\Models\WorkingPaperSection ? "s{$section->id}.{$field}" : null;
@endphp

@once
    <style>
        .kkp-paper { position: relative; width: 210mm; min-height: 297mm; box-sizing: border-box; padding: 25.4mm; background: #fff; color: #000; font-family: Calibri, Carlito, "Segoe UI", Arial, sans-serif; font-size: 12pt; line-height: 1.17; text-align: left; }
        .kkp-paper + .kkp-paper { margin-top: 8mm; }
        .kkp-paper p { margin: 0; }
        .kkp-arial { font-family: Arial, "Liberation Sans", Helvetica, sans-serif; }
        .kkp-logo { position: absolute; top: 5.1mm; right: 25.4mm; width: 52.3mm; height: auto; }
        .kkp-unit { position: absolute; top: 16.6mm; right: 25.4mm; font-size: 9pt; font-weight: 700; font-style: italic; }
        .kkp-center { text-align: center; }
        .kkp-title { font-weight: 700; text-decoration: underline; }
        .kkp-blank { height: 1.17em; }
        .kkp-row { display: flex; }
        .kkp-row-label { flex: 0 0 50.8mm; font-weight: 700; }
        .kkp-plan .kkp-row-label { flex-basis: 76.2mm; font-weight: 400; }
        .kkp-row-colon { flex: 0 0 auto; white-space: pre; }
        .kkp-row-value { flex: 1 1 auto; min-width: 0; white-space: pre-line; text-align: justify; }
        .kkp-plan .kkp-row-colon { font-weight: 400; }
        .kkp-identity .kkp-row-colon { font-weight: 700; }
        .kkp-plan-block + .kkp-plan-block, .kkp-plan-block + .kkp-row { margin-top: 1.17em; }
        .kkp-plan-value { text-align: justify; }
        /* Baris bernomor: nomor di kiri, baris lanjutan sejajar huruf pertama sesudah nomor */
        .rt-hang { display: flex; }
        .rt-hang-marker { flex: 0 0 auto; margin-right: 0.3em; }
        .rt-hang-text { flex: 1 1 auto; min-width: 0; }
        .rt-line-blank { height: 1.17em; }
        .kkp-table { border-collapse: collapse; table-layout: fixed; width: 159mm; }
        .kkp-table td { border: 0.5pt solid #000; padding: 0 1.9mm; vertical-align: top; overflow-wrap: anywhere; }
        .kkp-text { white-space: pre-line; text-align: justify; }
        /* Isian rich text (editor KKP): daftar, tabel, judul, dan tautan di dalam dokumen */
        .kkp-rich { white-space: normal; overflow-wrap: anywhere; }
        .kkp-rich ul, .kkp-rich ol { margin: 0; padding-left: 1.5em; }
        .kkp-rich ul { list-style: disc; }
        .kkp-rich ol { list-style: decimal; }
        .kkp-rich h1, .kkp-rich h2 { font-size: 14pt; font-weight: 700; }
        .kkp-rich h3 { font-size: 13pt; font-weight: 700; }
        .kkp-rich h4 { font-size: 12pt; font-weight: 700; }
        .kkp-rich blockquote { margin: 0 0 0 1.5em; font-style: italic; }
        .kkp-rich pre, .kkp-rich code { font-family: Consolas, "Courier New", monospace; font-size: 10pt; white-space: pre-wrap; }
        .kkp-rich table { border-collapse: collapse; max-width: 100%; }
        .kkp-rich td, .kkp-rich th { border: 0.5pt solid #000; padding: 0 1.5mm; vertical-align: top; text-align: left; }
        .kkp-rich a:not(.kkp-mention) { color: #1d4ed8; text-decoration: underline; }
        /* Pembungkus isi: spacer .kkp-gap (tinggi 0 di layar) berulang di atas & bawah tiap halaman cetak */
        .kkp-flow { width: 100%; border-collapse: collapse; border-spacing: 0; }
        .kkp-flow > thead > tr > td, .kkp-flow > tfoot > tr > td, .kkp-flow > tbody > tr > td { padding: 0; border: 0; }
        .kkp-gap { height: 0; }
        @media print {
            /* Isi yang panjang berlanjut ke halaman berikutnya dengan margin atas & bawah 18mm */
            .kkp-gap { height: 18mm; }
            .kkp-paper { padding-top: 7.4mm !important; padding-bottom: 7.4mm !important; min-height: 0 !important; }
            .kkp-paper { box-shadow: none !important; border: 0 !important; border-radius: 0 !important; break-after: page; }
            .kkp-paper:last-child { break-after: auto; }
            .kkp-paper + .kkp-paper { margin-top: 0; }
        }
    </style>
@endonce

@foreach ($sections as $section)
    <div class="kkp-paper" data-kkp-page="{{ $loop->iteration }}">
        <img src="{{ asset('images/logo-citilink.png') }}" alt="Citilink" class="kkp-logo">
        <p class="kkp-unit">Satuan Pengawasan Intern</p>
        <table class="kkp-flow"><thead><tr><td class="kkp-gap"></td></tr></thead><tfoot><tr><td class="kkp-gap"></td></tr></tfoot><tbody><tr><td>

        @if ($loop->first)
            {{-- Judul --}}
            <div class="kkp-arial">
                <p class="kkp-center kkp-title">KERTAS KERJA PEMERIKSAAN</p>
                <p class="kkp-center"><i>{{ $engagement?->title ?? '(JUDUL PEMERIKSAAN)' }}</i></p>
                <p class="kkp-center"><b>Ref. : </b><i>{{ $engagement?->spt?->nomor_surat ?? '(SURAT TUGAS)' }}</i></p>
                <p class="kkp-blank"></p>

                {{-- Identitas pemeriksaan --}}
                <div class="kkp-identity">
                    <div class="kkp-row"><span class="kkp-row-label">Obyek Pemeriksaan</span><span class="kkp-row-colon">: </span><span class="kkp-row-value">{{ $obyek ?: '(Nama Divisi Auditee)' }}</span></div>
                    <div class="kkp-row"><span class="kkp-row-label">Periode Pemeriksaan</span><span class="kkp-row-colon">: </span><span class="kkp-row-value" {!! $anchor('paper.periode_pemeriksaan') !!}>{{ $paper->periode_pemeriksaan ?: $dash }}</span></div>
                    <div class="kkp-row"><span class="kkp-row-label">Sasaran Pemeriksaan</span><span class="kkp-row-colon">: </span><div class="kkp-row-value kkp-rich" {!! $anchor('paper.sasaran_pemeriksaan') !!}>{!! $paper->rich($paper->sasaran_pemeriksaan) ?: $dash !!}</div></div>
                </div>
            </div>
            <p class="kkp-blank"></p>

            {{-- Rencana pengujian --}}
            <div class="kkp-plan">
                @foreach ($planRows as $field => $label)
                    @if (in_array($field, $planBlocks, true))
                        <div class="kkp-plan-block"><p>{{ $label }} :</p><div class="kkp-plan-value kkp-rich" {!! $anchor("paper.{$field}") !!}>{!! \App\Support\RichText::hanging($paper->{$field}, fn (string $ref) => $paper->attachments->firstWhere('id', (int) $ref)?->viewerData()) ?: '...................' !!}</div></div>
                        @continue
                    @endif
                    <div class="kkp-row"><span class="kkp-row-label">{{ $label }}</span><span class="kkp-row-colon">: </span><div class="kkp-row-value kkp-rich" {!! $anchor("paper.{$field}") !!}>{!! $paper->rich($paper->{$field}) ?: '...................' !!}</div></div>
                @endforeach
            </div>
            <p class="kkp-blank"></p>

            {{-- Nomor KKP | Tanggal --}}
            <table class="kkp-table">
                <colgroup><col style="width: 42.4mm"><col style="width: 40mm"><col style="width: 30mm"><col style="width: 46.6mm"></colgroup>
                <tr>
                    <td>Nomor KKP</td>
                    <td>{{ $paper->wp_code }}</td>
                    <td>Tanggal</td>
                    <td>{{ $paper->prepared_date?->locale('id')->translatedFormat('d F Y') }}</td>
                </tr>
            </table>
            <p class="kkp-blank"></p>
        @else
            {{-- Halaman lanjutan: ruang header seperti template --}}
            <p class="kkp-blank"></p>
        @endif

        {{-- Judul KKP / Disiapkan oleh / Direview oleh --}}
        <table class="kkp-table">
            <colgroup><col style="width: 42.4mm"><col style="width: 116.6mm"></colgroup>
            <tr><td>Judul KKP</td><td {!! $anchor($sectionKey($section, 'title')) !!}>{{ $section->title }}</td></tr>
            <tr><td>Disiapkan oleh</td><td>{{ $person($section->preparer) }}</td></tr>
            <tr><td>Direview oleh</td><td>{{ $person($reviewer) }}</td></tr>
        </table>
        <p class="kkp-blank"></p>
        <p class="kkp-blank"></p>

        {{-- Hasil analisis --}}
        <p><b>HASIL ANALISIS</b></p>
        <p class="kkp-blank"></p>
        @foreach (\App\Models\WorkingPaper::ANALYSIS_SECTIONS as $field => $label)
            @if ($field === 'kondisi')
                <p class="kkp-blank"></p>
                <p class="kkp-blank"></p>
            @endif
            <p>{{ $label }}</p>
            <div class="kkp-text kkp-rich" {!! $anchor($sectionKey($section, $field)) !!}>{!! $paper->rich($section->{$field}) ?: '............................................................' !!}</div>
            @unless ($loop->last)
                <p class="kkp-blank"></p>
            @endunless
        @endforeach
        </td></tr></tbody></table>
    </div>
@endforeach
