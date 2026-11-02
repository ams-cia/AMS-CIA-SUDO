{{--
    Daftar Temuan Sementara (DTS) — meniru template resmi DA-006DTS:
    A4 landscape (297 × 210 mm), margin kiri-kanan 10 mm (simetris), header 5,1 mm, footer 7,6 mm.
    Header (berulang tiap halaman): logo kanan + "Satuan Pengawasan Intern", judul DAFTAR TEMUAN SEMENTARA,
    (JUDUL PEMERIKSAAN), Ref. : (SURAT TUGAS), lalu kepala tabel NO | T E M U A N | KOMENTAR PEJABAT | TARGET WAKTU
    (Tahoma 9 pt, garis 1,5 pt) + baris penomoran 1–4 (Tahoma 6 pt).
    Isi tabel (garis 0,5 pt) kolom proporsional 12,7 / 162,1 / 87,0 / 25,5; footer "PT. CITILINK - Page x of y" (Comic Sans MS 8 pt).

    $documentFindings : temuan dalam satu DTS (urut kolom NO)
    $engagement       : engagement (judul pemeriksaan & ref. surat tugas)
    $highlightId      : (opsional) temuan yang disorot pada tampilan layar
--}}
@php
    $highlightId = $highlightId ?? null;
    $spt = $engagement?->spt;
    $dots = '............................................................';
    $sections = ['kondisi' => 'Uraian KONDISI', 'kriteria' => 'Uraian KRITERIA', 'sebab' => 'Uraian SEBAB', 'akibat' => 'Uraian AKIBAT', 'rekomendasi' => 'REKOMENDASI'];

    // Pembagian halaman: perkiraan jumlah baris (± 30 baris per halaman, seperti template: 2 temuan / halaman)
    $lines = fn (?string $text, int $perLine) => max(1, collect(preg_split('/\R/', (string) $text))->sum(fn ($l) => max(1, (int) ceil(mb_strlen($l) / $perLine))));
    $cost = function ($f) use ($lines, $sections) {
        $temuan = $lines($f->title, 85) + 1 + collect($sections)->keys()->sum(fn ($k) => 1 + $lines($f->{$k}, 95)) + 3;
        $komentar = 3 + $lines($f->tanggapan_auditee, 50) + 3;

        return max($temuan, $komentar);
    };
    $pages = [];
    $used = 0;
    foreach ($documentFindings->values() as $index => $f) {
        $c = $cost($f);
        // ± 29 baris isi per halaman; 3 baris kosong penutup temuan terakhir boleh terpotong
        if ($pages === [] || ($used + $c - 3 > 29 && $used > 0)) {
            $pages[] = [];
            $used = 0;
        }
        $pages[array_key_last($pages)][] = [$index + 1, $f];
        $used += $c;
    }
    $pages = $pages ?: [[]];
@endphp

@once
    <style>
        .dts-page { position: relative; width: 297mm; min-height: 210mm; box-sizing: border-box; padding: 38mm 10mm 12.7mm; background: #fff; color: #000; display: flex; flex-direction: column; font-family: "News Gothic MT", Calibri, Carlito, "Segoe UI", Arial, sans-serif; font-size: 12pt; line-height: 1.17; text-align: left; }
        .dts-page p { margin: 0; }
        .dts-page + .dts-page { margin-top: 8mm; }
        .dts-logo { position: absolute; top: 5.3mm; right: 10mm; width: 52.3mm; height: auto; }
        .dts-unit { position: absolute; top: 17mm; right: 16.2mm; font-family: Calibri, Carlito, sans-serif; font-size: 9pt; font-weight: 700; font-style: italic; }
        .dts-heading { position: absolute; top: 21.2mm; left: 10mm; right: 10mm; text-align: center; font-family: Calibri, Carlito, sans-serif; font-size: 11pt; line-height: 1.2; }
        .dts-heading .dts-title { font-weight: 700; text-decoration: underline; }
        /* Lebar kolom proporsional 12,7 : 162,1 : 87,0 : 25,5 agar tabel selalu pas di dalam margin kiri-kanan */
        .dts-grid { display: grid; grid-template-columns: minmax(0, 12.7fr) minmax(0, 162.1fr) minmax(0, 87fr) minmax(0, 25.5fr); width: 100%; box-sizing: border-box; }
        .dts-head { border: 1.5pt solid #000; font-family: Tahoma, Verdana, sans-serif; }
        .dts-head > div { border-right: 1.5pt solid #000; box-sizing: border-box; text-align: center; }
        .dts-head > div:nth-child(4n) { border-right: 0; }
        .dts-head .dts-h1 { height: 7.1mm; display: flex; align-items: center; justify-content: center; font-size: 9pt; font-weight: 700; line-height: 1; border-bottom: 1.5pt solid #000; padding: 0 0.5mm; }
        .dts-head .dts-h2 { font-size: 6pt; line-height: 1.1; }
        .dts-body { flex: 1 1 auto; margin-top: 1.7mm; border: 0.5pt solid #000; grid-auto-rows: auto; }
        .dts-body > div { border-right: 0.5pt solid #000; box-sizing: border-box; padding: 0 1.9mm; min-width: 0; overflow-wrap: anywhere; }
        .dts-body > div:nth-child(4n) { border-right: 0; }
        .dts-no { text-align: center; font-family: Calibri, Carlito, sans-serif; font-weight: 700; line-height: 1.5; }
        .dts-temuan .dts-text, .dts-komentar .dts-text { text-align: justify; }
        .dts-text { white-space: pre-line; }
        .dts-target { font-family: Calibri, Carlito, sans-serif; font-size: 11pt; line-height: 1.5; text-align: left; }
        .dts-blank { height: 1.17em; }
        .dts-hl { background: #fef9c3; }
        .dts-footer { position: absolute; right: 10mm; bottom: 4.6mm; font-family: "Comic Sans MS", "Comic Neue", cursive; font-size: 8pt; white-space: pre; }
        @media print {
            .dts-page { box-shadow: none !important; margin: 0 !important; break-after: page; }
            .dts-page:last-child { break-after: auto; }
            .dts-hl { background: transparent; }
        }
    </style>
@endonce

@foreach ($pages as $pageIndex => $pageFindings)
    <div class="dts-page">
        <img src="{{ asset('images/logo-citilink.png') }}" alt="Citilink" class="dts-logo">
        <p class="dts-unit">Satuan Pengawasan Intern</p>
        <div class="dts-heading">
            <p class="dts-title">DAFTAR TEMUAN SEMENTARA</p>
            <p><i>{{ $engagement?->title ?? '(JUDUL PEMERIKSAAN)' }}</i></p>
            <p><b>Ref. : </b><i>{{ $spt?->nomor_surat ?? '(SURAT TUGAS)' }}</i></p>
        </div>

        {{-- Kepala tabel (berulang di setiap halaman) --}}
        <div class="dts-grid dts-head">
            <div class="dts-h1">NO</div>
            <div class="dts-h1">T E M U A N</div>
            <div class="dts-h1">KOMENTAR PEJABAT</div>
            <div class="dts-h1">TARGET WAKTU</div>
            <div class="dts-h2">1</div>
            <div class="dts-h2">2</div>
            <div class="dts-h2">3</div>
            <div class="dts-h2">4</div>
        </div>

        {{-- Isi tabel --}}
        <div class="dts-grid dts-body" style="grid-template-rows: repeat({{ count($pageFindings) }}, auto) 1fr">
            @foreach ($pageFindings as [$number, $item])
                @php $hl = $highlightId && (int) $highlightId === (int) $item->id ? ' dts-hl' : ''; @endphp
                <div class="dts-no{{ $hl }}">{{ $number }}</div>
                <div class="dts-temuan{{ $hl }}">
                    <p><b><i>{{ $item->title ?: '(Judul Temuan)' }}</i></b></p>
                    <p class="dts-blank"></p>
                    @foreach ($sections as $field => $label)
                        <p>{{ $label }}</p>
                        <p class="dts-text">{{ $item->{$field} ?: $dots }}</p>
                    @endforeach
                    <p class="dts-blank"></p>
                    <p class="dts-blank"></p>
                    <p class="dts-blank"></p>
                </div>
                <div class="dts-komentar{{ $hl }}">
                    <p class="dts-blank"></p>
                    <p class="dts-blank"></p>
                    <p>Uraian TANGGAPAN AUDITEE saat EXIT MEETING</p>
                    <p class="dts-text">{{ $item->tanggapan_auditee ?: '....................................................' }}</p>
                </div>
                <div class="dts-target{{ $hl }}">
                    <p class="dts-blank"></p>
                    <p>{{ $item->target_selesai ? $item->target_selesai->locale('id')->translatedFormat('d F Y') : '(Kesepakatan Target Waktu Penyelesaian Rekomendasi saat Exit Meeting)' }}</p>
                </div>
            @endforeach
            <div></div><div></div><div></div><div></div>
        </div>

        <p class="dts-footer">PT. CITILINK  - Page {{ $pageIndex + 1 }} of {{ count($pages) }}</p>
    </div>
@endforeach
