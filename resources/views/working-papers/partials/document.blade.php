{{--
    Kertas Kerja Pemeriksaan (KKP) — meniru template resmi DA-005KKP:
    A4, margin 25,4 mm (1 inci) semua sisi, header 12,5 mm.
    Header : logo Citilink rata kanan + "Satuan Pengawasan Intern" (Calibri 9 pt, tebal miring).
    Halaman 1 : judul, identitas pemeriksaan, rencana pengujian, tabel Nomor KKP | Tanggal,
                lalu tabel Judul KKP / Disiapkan oleh / Direview oleh dan HASIL ANALISIS bagian 1.
    Halaman 2 dst. : satu halaman per Judul KKP berikutnya (tabel Judul KKP + HASIL ANALISIS).
    Di layar & cetak, setiap kertas dibagi menjadi halaman A4 sungguhan oleh resources/js/doc-paginate.js.
    $inlineKeys (opsional): kunci "s{id}.{field}" HASIL ANALISIS yang boleh diedit langsung di review (Ketua Tim).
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
    // data-section = bagian yang dapat diblok & dikomentari saat tinjauan (WorkingPaper::commentableSections)
    $anchor = fn (?string $key) => $key ? 'data-section="'.e($key).'"' : '';
    $sectionKey = fn ($section, string $field) => $section instanceof \App\Models\WorkingPaperSection ? "s{$section->id}.{$field}" : null;
    $inlineKeys = $inlineKeys ?? [];
    $inline = fn (?string $key) => $key && in_array($key, $inlineKeys, true) ? 'data-inline-key="'.e($key).'"' : '';
@endphp

@once
    @include('working-papers.partials.document-styles')
@endonce

@php
    // Format hasil menu Perubahan Format Surat (backend); null = format bawaan di bawah
    $formatted = \App\Support\Formats\DocumentFormats::render(\App\Support\Formats\DocumentFormats::type('kkp')->bind($paper, ['inlineKeys' => $inlineKeys]));
@endphp
@if ($formatted !== null)
{!! $formatted !!}
@else
<div class="kkp-doc" data-kkp-document>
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
                        <div class="kkp-plan-block"><p>{{ $label }} :</p><div class="kkp-plan-value kkp-rich" {!! $anchor("paper.{$field}") !!}>{!! \App\Support\RichText::hanging(\App\Support\RichText::templateFont($paper->{$field}), fn (string $ref) => $paper->attachments->firstWhere('id', (int) $ref)?->viewerData()) ?: '...................' !!}</div></div>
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

        {{-- Judul KKP / Disiapkan oleh / Direview oleh, bernomor urut di luar tabel --}}
        <div class="kkp-numbered">
            <span class="kkp-number">{{ $loop->iteration }}.</span>
            <table class="kkp-table">
                <colgroup><col style="width: 42.4mm"><col style="width: 116.6mm"></colgroup>
                <tr><td><b>Judul KKP</b></td><td {!! $anchor($sectionKey($section, 'title')) !!}><b>{{ $section->title }}</b></td></tr>
                <tr><td>Disiapkan oleh</td><td>{{ $person($section->preparer) }}</td></tr>
                <tr><td>Direview oleh</td><td>{{ $person($reviewer) }}</td></tr>
            </table>
        </div>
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
            <p class="kkp-label">{{ $label }}</p>
            <div class="kkp-text kkp-rich" {!! $anchor($sectionKey($section, $field)) !!} {!! $inline($sectionKey($section, $field)) !!}>{!! $paper->rich($section->{$field}) ?: '<p class="kkp-empty">............................................................</p>' !!}</div>
            @unless ($loop->last)
                <p class="kkp-blank"></p>
            @endunless
        @endforeach
        </td></tr></tbody></table>
    </div>
@endforeach
</div>
@endif
