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
    $uraianFindings = $lhp->uraianFindings();
    $uraianTexts = $lhp->narrativeTexts();
    $logo = asset('images/logo-citilink.png');
    $address = ['PT Citilink Indonesia', 'Management Office', 'Citilink Management Building', 'Jalan M2, Soekarno - Hatta International Airport',
        'Tangerang, 15000, Banten Indonesia', 'Tromol Pos 123 TNG 15000', 'Phone   : +62 3950 9000', 'Website : www.citilink.co.id'];
@endphp

@once
    @include('lhp.document-styles')
@endonce

@php
    // Format hasil menu Perubahan Format Surat (backend); null = format bawaan di bawah
    $formatted = \App\Support\Formats\DocumentFormats::render(\App\Support\Formats\DocumentFormats::type('laporan')->bind($lhp, ['mtlRows' => $mtlRows, 'inlineEdit' => $inlineEdit ?? false]));
@endphp
@if ($formatted !== null)
{!! $formatted !!}
@else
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

            <div class="lhp-rich lhp-in1" data-lhp-field="pembuka">{!! $lhp->rich('pembuka') !!}</div>

            <div class="lhp-h1 lhp-in1"><span>I.</span><span>KESIMPULAN DAN REKOMENDASI</span></div>
            <div class="lhp-rich lhp-in2" data-lhp-field="kesimpulan">{!! $lhp->rich('kesimpulan') ?: '<p class="lhp-empty">Kesimpulan belum diisi.</p>' !!}</div>
            <div class="lhp-rich lhp-in2" data-lhp-field="rekomendasi">{!! $lhp->rich('rekomendasi') !!}</div>

            @if ($lhp->penutup || ($inlineEdit ?? false))
                <div class="lhp-rich lhp-in1" style="margin-top: 6mm;" data-lhp-field="penutup" data-lhp-plain>{!! $lhp->penutup ? '<p>'.nl2br(e($lhp->penutup), false).'</p>' : '<p class="lhp-empty">Penutup belum diisi.</p>' !!}</div>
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
                <div class="lhp-rich lhp-in2" data-lhp-field="{{ $field }}">{!! $lhp->rich($field) ?: '<p class="lhp-empty">Belum diisi.</p>' !!}</div>
            @endforeach

            <div class="lhp-h2 lhp-break">B. URAIAN HASIL PEMERIKSAAN</div>
            {{-- Pengantar (opsional), lalu uraian setiap temuan yang disetujui Penyelia; judul temuan bernomor otomatis --}}
            <div data-lhp-uraian>
                @if (($uraianIntro = $lhp->rich('uraian_hasil')) || ($inlineEdit ?? false))
                    <div class="lhp-rich lhp-in-b" data-lhp-field="uraian_hasil">{!! $uraianIntro ?: '<p class="lhp-empty">Pengantar uraian (opsional).</p>' !!}</div>
                @endif
                @forelse ($uraianFindings as $finding)
                    <div class="lhp-h3" data-lhp-uraian-finding="{{ $finding->id }}">{{ $loop->iteration }}. {{ $finding->title }}</div>
                    <div class="lhp-rich lhp-in2" data-lhp-narrative="{{ $finding->id }}">{!! Lhp::renderNarrative($uraianTexts[$finding->id] ?? null) ?: '<p class="lhp-empty">Uraian temuan ini belum diisi.</p>' !!}</div>
                @empty
                    @unless ($uraianIntro)
                        <p class="lhp-empty lhp-in-b">Uraian hasil pemeriksaan belum diisi.</p>
                    @endunless
                @endforelse
            </div>

            <div class="lhp-h2 lhp-break">C. LAMPIRAN</div>
            <div class="lhp-h3" style="margin-top: 0;">1. Surat Tugas</div>
            {{-- SPT yang dilampirkan: berkas SPT bertanda tangan basah (diunggah Penyelia). Bila belum diunggah, versi sistem + peringatan --}}
            <div class="lhp-frame lhp-in-b" data-lhp-spt>
                @include('lhp.partials.lampiran-spt')
            </div>

            @if ($lhp->surat_kuasa_path)
                <div class="lhp-h3 lhp-break">2. Surat Kuasa</div>
                <div class="lhp-frame lhp-in-b" data-lhp-surat-kuasa>
                    @include('lhp.partials.lampiran-surat-kuasa')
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
            {{-- Satu blok per temuan (disetujui Penyelia): No | Temuan | Rekomendasi, lalu UIC | Direktorat | Status | Keterangan | Target --}}
            @forelse ($mtlRows as $row)
                <div class="lhp-mtl-block" data-lhp-mtl-row="{{ $loop->iteration }}">
                    <table class="lhp-mtl-table">
                        <colgroup><col style="width: 7%"><col style="width: 53%"><col style="width: 40%"></colgroup>
                        <thead><tr><th>No</th><th>Temuan</th><th>Rekomendasi</th></tr></thead>
                        <tbody>
                            <tr>
                                <td class="c">{{ $loop->iteration }}</td>
                                <td>
                                    <div class="lhp-mtl-judul">{{ $row['judul'] }}</div>
                                    @if (filled($row['temuan']) && trim($row['temuan']) !== trim($row['judul']))
                                        <div>{!! nl2br(e($row['temuan']), false) !!}</div>
                                    @endif
                                </td>
                                <td>
                                    @if (count($row['rekomendasi']) > 1)
                                        <ol>@foreach ($row['rekomendasi'] as $text)<li>{!! nl2br(e($text), false) !!}</li>@endforeach</ol>
                                    @else
                                        <div>{!! nl2br(e($row['rekomendasi'][0] ?? ''), false) !!}</div>
                                    @endif
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="lhp-mtl-gap"></div>
                    <table class="lhp-mtl-table">
                        <colgroup><col style="width: 15%"><col style="width: 19%"><col style="width: 26%"><col style="width: 20%"><col style="width: 20%"></colgroup>
                        <thead><tr><th>UIC</th><th>Direktorat</th><th>Status Tindak Lanjut</th><th>Keterangan</th><th>Target Waktu</th></tr></thead>
                        <tbody>
                            <tr>
                                <td class="c">{{ $row['uic'] }}</td>
                                <td class="c">{{ $row['direktorat'] }}</td>
                                <td class="c">{{ $row['status'] }}</td>
                                <td class="c">{!! filled($row['keterangan']) ? nl2br(e($row['keterangan']), false) : '-' !!}</td>
                                <td class="c">{{ $row['target'] ?: '-' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            @empty
                <p class="lhp-empty" style="text-align: center;">Belum ada temuan DTS yang disetujui Penyelia pada SPT ini.</p>
            @endforelse
        </td></tr></tbody>
    </table>
</div>
@endif
