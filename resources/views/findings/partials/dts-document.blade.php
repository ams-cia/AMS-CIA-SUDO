{{--
    Daftar Temuan Sementara (DTS) — template revisi (DTS_Template_Revisi), A4 landscape:
    kop (judul DTS, judul pemeriksaan, Ref. surat tugas, logo), I. Informasi Penugasan, II. Daftar Temuan
    (satu blok per temuan: TEMUAN NO. n + Kode Temuan, Judul, Klasifikasi | Risk Rating, Potensi Exposure | Unit/PIC,
    Kondisi, Kriteria, Sebab, Akibat, Rekomendasi, Tanggapan Auditee, Rencana Tindak Lanjut),
    lalu tanda tangan Ketua Tim, Penyelia, dan Perwakilan Auditee.
    Di layar & cetak dibagi menjadi halaman A4 lanskap oleh resources/js/doc-paginate.js; footer tiap halaman
    "PT. CITILINK INDONESIA — Satuan Pengawasan Intern | Halaman x dari y" (data-footer) ikut dibuat di sana.

    $documentFindings : temuan dalam satu DTS (urut nomor temuan)
    $engagement       : engagement (judul pemeriksaan, surat tugas, tim)
    $actions          : (opsional) true = tampilkan tombol Penyelia di bar tiap temuan (halaman DTS, tidak ikut tercetak)
    Temuan yang KKP-nya belum disetujui Ketua Tim disorot kuning di layar (tidak ikut tercetak).
--}}
@use('App\Models\Finding')
@php
    $actions = $actions ?? false;
    $findingNumbers = $findingNumbers ?? [];
    $viewer = auth()->user();
    $spt = $engagement?->spt;
    $dots = '…………………………………………';
    $date = fn ($value) => $value?->locale('id')->translatedFormat('d F Y');
    $start = $spt?->tanggal_mulai ?? $engagement?->start_date;
    $end = $spt?->tanggal_selesai ?? $engagement?->end_date;
    $period = $start ? $date($start).' s.d. '.($date($end) ?? '-') : null;
    $ketuaTim = $spt?->ketuaTim ?? $engagement?->lead;
    $penyelia = $spt?->penyelia;
    $members = $spt?->anggotaTim->pluck('name')->implode(', ');
    $auditee = $engagement?->department?->name ?? $documentFindings->first()?->department?->name;
    // Tanggal tanda tangan: terisi bila seluruh temuan sudah divalidasi Ketua Tim / disetujui Penyelia
    $signedAt = fn (string $column) => $documentFindings->isNotEmpty() && $documentFindings->every(fn ($f) => $f->{$column})
        ? $date($documentFindings->max($column)) : null;
    $sections = [
        'kondisi' => 'Kondisi',
        'kriteria' => 'Kriteria (sebutkan referensi SOP / Kebijakan / Peraturan)',
        'sebab' => 'Sebab',
        'akibat' => 'Akibat',
        'rekomendasi' => 'Rekomendasi',
        'tanggapan_auditee' => 'Tanggapan Auditee (Substantif) saat Exit Meeting',
    ];
@endphp

@once
    @include('findings.partials.dts-document-styles')
@endonce

@php
    // Format hasil menu Perubahan Format Surat (backend); null = format bawaan di bawah
    $formatted = \App\Support\Formats\DocumentFormats::render(\App\Support\Formats\DocumentFormats::type('dts')->bind($documentFindings->values(), array_filter([
        'engagement' => $engagement, 'findingNumbers' => $findingNumbers, 'actions' => $actions, 'emptyMessage' => $emptyMessage ?? null,
    ], fn ($value) => $value !== null)));
@endphp
@if ($formatted !== null)
{!! $formatted !!}
@else
<div class="dtsr-doc" data-dts-document data-footer="PT. CITILINK INDONESIA — Satuan Pengawasan Intern">
<div class="dtsr">
    <div class="dtsr-kop">
        <div>
            <p class="dtsr-title">DAFTAR TEMUAN SEMENTARA (DTS)</p>
            <p class="dtsr-sub">{{ $engagement?->title ?? '(Judul Pemeriksaan)' }}</p>
            <p><b>Ref.:</b> <i>{{ $spt?->nomor_surat ?? '(Nomor Surat Tugas)' }}</i></p>
        </div>
        {{-- Logo seperti kertas KKP: logo Citilink + "Satuan Pengawasan Intern" di bawahnya --}}
        <div class="dtsr-brand">
            <img src="{{ asset('images/logo-citilink.png') }}" alt="Citilink" class="dtsr-logo">
            <p class="dtsr-unit">Satuan Pengawasan Intern</p>
        </div>
    </div>

    <p class="dtsr-h">I. INFORMASI PENUGASAN</p>
    <table class="dtsr-info">
        <tr>
            <td class="l">No. Dokumen DTS</td><td class="v">{{ Finding::documentNumber($engagement) }}</td>
            <td class="l">Unit / Divisi Auditee</td><td class="v">{{ $auditee ?: $dots }}</td>
        </tr>
        <tr>
            <td class="l">No. Surat Tugas</td><td class="v">{{ $spt?->nomor_surat ?? $dots }}</td>
            <td class="l">Periode Audit</td><td class="v">{{ $period ?? $dots }}</td>
        </tr>
        <tr>
            <td class="l">Ketua Tim Audit</td><td class="v">{{ $ketuaTim?->name ?? $dots }}</td>
            <td class="l">Anggota Tim Audit</td><td class="v">{{ $members ?: $dots }}</td>
        </tr>
    </table>

    <p class="dtsr-h">II. DAFTAR TEMUAN</p>
    <p class="dtsr-note">Keterangan Risk Rating: High = berdampak signifikan &amp; perlu tindakan segera · Medium = berdampak sedang · Low = berdampak minor. Sesuaikan dengan tabel risiko yang berlaku di Perusahaan.</p>

    @forelse ($documentFindings->values() as $loopIndex => $item)
        {{-- Nomor temuan mengikuti urutan dalam DTS (cetak sebagian tetap memakai nomor aslinya) --}}
        @php $index = ($findingNumbers[$item->id] ?? $loopIndex + 1) - 1; @endphp
        {{-- Disorot kuning di layar (tidak ikut tercetak): KKP atas temuan ini belum disetujui Ketua Tim --}}
        @php $hl = ! $item->isKkpApproved(); @endphp
        {{-- Temuan berikutnya selalu mulai di halaman baru (review & cetak) --}}
        <table class="dtsr-finding{{ $loopIndex > 0 ? ' doc-break' : '' }}{{ $hl ? ' dtsr-hl' : '' }}" data-dts-finding="{{ $index + 1 }}" data-kkp-approved="{{ $hl ? '0' : '1' }}">
            <thead><tr class="dtsr-bar">
                <td colspan="4">TEMUAN NO. {{ $index + 1 }} <span class="code">Kode Temuan: {{ $item->nomor_dts ?: $dots }}</span>
                    @include('findings.partials.dts-status')
                </td>
            </tr></thead>
            <tbody>
            <tr>
                <td class="l">Judul Temuan</td>
                <td colspan="3" data-dts-field="title"><b>{{ $item->title ?: $dots }}</b></td>
            </tr>
            <tr>
                <td class="l">Klasifikasi Temuan</td><td class="v" data-dts-field="classification">{{ $item->classification ?: $dots }}</td>
                <td class="l">Risk Rating</td><td class="v" data-dts-field="risk">{{ $item->risk_level }}</td>
            </tr>
            <tr>
                <td class="l">Potensi Exposure (Rp)</td><td class="v" data-dts-field="exposure">{{ $item->exposure_label ?? $dots }}</td>
                <td class="l">Unit / PIC Penanggung Jawab (Auditi)</td><td class="v" data-dts-field="pic">{{ $item->pic ?: $dots }}</td>
            </tr>
            @foreach ($sections as $field => $label)
                <tr>
                    <td class="l">{{ $label }}</td>
                    <td colspan="3" class="text" data-dts-field="{{ $field }}">@if (filled($item->{$field})){{ $item->documentHtml($field) }}@else<span class="dtsr-muted">{{ $dots }}</span>@endif</td>
                </tr>
            @endforeach
            <tr>
                <td class="l">Rencana Tindak Lanjut (Kesepakatan Exit Meeting)</td>
                <td colspan="3" class="text" data-dts-field="rencana_tindak_lanjut">@if (filled($item->rencana_tindak_lanjut)){{ $item->documentHtml('rencana_tindak_lanjut') }}@else<span class="dtsr-muted">{{ $dots }}</span>@endif</td>
            </tr>
            {{-- Kesimpulan (teks bebas): sumber Temuan & Rekomendasi pada Matriks Tindak Lanjut Laporan Audit --}}
            <tr class="dtsr-kes"><td colspan="4">Kesimpulan</td></tr>
            @foreach (['kesimpulan_temuan' => 'Temuan', 'kesimpulan_rekomendasi' => 'Rekomendasi'] as $field => $label)
                <tr data-dts-kesimpulan="{{ $field }}">
                    <td class="l">{{ $label }}</td>
                    <td colspan="3" class="text" data-dts-field="{{ $field }}">@if (filled($item->{$field})){{ $item->{$field} }}@else<span class="dtsr-muted">{{ $dots }}</span>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @empty
        <p class="dtsr-empty">{{ $emptyMessage ?? 'Belum ada temuan pada DTS ini.' }}</p>
    @endforelse

    <p class="dtsr-footnote">* Setiap temuan hasil pemeriksaan pada engagement ini tercantum sebagai blok Temuan tersendiri.</p>

    <div class="dtsr-sign">
        <p class="role">Ketua Tim,</p>
        <p>Tanggal: {{ $signedAt('ketua_validated_at') ?? $dots }}</p>
        <div class="space"></div>
        <p class="name">( {{ $ketuaTim ? $ketuaTim->name.' — Ketua Tim' : 'Nama & Jabatan' }} )</p>
    </div>
    <div class="dtsr-sign">
        <p class="role">Penyelia,</p>
        <p>Tanggal: {{ $signedAt('penyelia_approved_at') ?? $dots }}</p>
        <div class="space"></div>
        <p class="name">( {{ $penyelia ? $penyelia->name.' — Penyelia' : 'Nama & Jabatan' }} )</p>
    </div>
    <div class="dtsr-sign">
        <p class="role">Mengetahui &amp; Menyetujui,<br>Perwakilan Auditee,</p>
        <p>Tanggal: {{ $dots }}</p>
        <div class="space"></div>
        <p class="name">( Nama &amp; Jabatan )</p>
    </div>
</div>
</div>
@endif
