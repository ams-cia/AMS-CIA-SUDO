{{--
    Dokumen SPT resmi — meniru template DA-001SPT (PKPT), DA-002SPT (Desk Audit) & DA-003SPT (Special Audit):
    A4, margin 37,5 / 20,1 / 17,8 / 21,1 mm, Arial 10 pt, spasi tunggal.
    Perbedaan antar tipe diatur oleh Spt::OFFICIAL_LAYOUTS.
    $interactive = true  -> dipakai halaman review (data-section, tombol Edit Penyelia)
    $interactive = false -> dipakai halaman cetak
--}}
@php
    $interactive = $interactive ?? false;
    $layout = $spt->officialLayout() ?? \App\Models\Spt::OFFICIAL_LAYOUTS['DA-001SPT'];
    $canEdit = $interactive && ($review['canEdit'] ?? false);
    $members = $spt->anggotaTim ?? collect();
    $tanggalSurat = \Carbon\Carbon::parse($spt->tanggal_surat)->locale('id')->translatedFormat('d F Y');
    $person = fn ($user) => $user?->formatted_name ?? '-';
@endphp

@once
    @include('spt.documents.styles')
@endonce

@php
    // Format hasil menu Perubahan Format Surat (backend); null = format bawaan di bawah
    $formatKey = \App\Support\Formats\SptFormat::keyFor($spt);
    $formatted = $formatKey ? \App\Support\Formats\DocumentFormats::render(
        \App\Support\Formats\DocumentFormats::type($formatKey)->bind($spt, ['canEdit' => $canEdit, 'review' => $review ?? ['canEdit' => false]]), $paginate ?? false) : null;
@endphp
@if ($formatted !== null)
    <div @if ($interactive) x-ref="doc" @mouseup="captureSelection()" @keyup.shift="captureSelection()" @click="onDocClick($event)" @endif>{!! $formatted !!}</div>
@else
<div class="spt-paper" @if ($interactive) x-ref="doc" @mouseup="captureSelection()" @keyup.shift="captureSelection()" @click="onDocClick($event)" @endif>
    <img src="{{ asset('images/logo-citilink.png') }}" alt="Citilink" class="spt-logo">

    <p class="spt-title">SURAT PERINTAH TUGAS</p>
    <p class="spt-nomor" data-section="nomor">Nomor: {{ $spt->nomor_surat }}</p>

    <div class="spt-gap"></div>
    <div class="spt-gap"></div>
    <div class="spt-gap"></div>

    <table class="spt-table" style="width: 168.7mm">
        <colgroup><col style="width: 32.5mm"><col style="width: 5mm"><col style="width: 131.2mm"></colgroup>
        <tr>
            <td>
                Menimbang
                @include('spt.documents.edit-button', ['field' => 'menimbang'])
            </td>
            <td>:</td>
            <td>
                <div class="spt-list-wide" data-section="menimbang" data-raw="{{ $spt->menimbang }}" @if ($canEdit) x-show="editing !== 'menimbang'" @endif>@include('spt.documents.text', ['text' => $spt->menimbang, 'style' => 'letters'])</div>
                @if ($canEdit) @include('spt.partials.section-editor', ['field' => 'menimbang']) @endif
                <div class="spt-gap"></div>
            </td>
        </tr>
        <tr><td colspan="3" class="spt-gap"></td></tr>
        <tr>
            <td>
                Memperhatikan
                @include('spt.documents.edit-button', ['field' => 'mengingat'])
            </td>
            <td>:</td>
            <td>
                <div data-section="mengingat" data-raw="{{ $spt->mengingat }}" @if ($canEdit) x-show="editing !== 'mengingat'" @endif>@include('spt.documents.text', ['text' => $spt->mengingat, 'style' => 'letters'])</div>
                @if ($canEdit) @include('spt.partials.section-editor', ['field' => 'mengingat']) @endif
                @if ($layout['gap_after_mengingat'])
                    <div class="spt-gap"></div>
                @endif
            </td>
        </tr>
    </table>

    <div style="height: 12.5mm"></div>
    <p class="spt-heading">MENUGASKAN</p>
    <div class="spt-gap-12"></div>
    <div class="spt-gap-12"></div>

    <table class="spt-table" style="width: 167.6mm">
        <colgroup><col style="width: 33.1mm"><col style="width: 4.8mm"><col style="width: 42.1mm"><col style="width: 4.5mm"><col style="width: 83.1mm"></colgroup>
        <tr><td>Kepada</td><td>:</td><td></td><td></td><td></td></tr>
        <tbody data-section="kepada">
            <tr><td></td><td></td><td>Penanggungjawab</td><td>:</td><td>{{ $person($spt->penanggungjawab) }}</td></tr>
            <tr><td></td><td></td><td>Penyelia</td><td>:</td><td>{{ $person($spt->penyelia) }}</td></tr>
            <tr><td></td><td></td><td>Ketua Tim</td><td>:</td><td>{{ $person($spt->ketuaTim) }}</td></tr>
            <tr><td></td><td></td><td>Anggota Tim</td><td>:</td><td>{{ $members->isNotEmpty() ? $person($members->first()) : '-' }}</td></tr>
            @foreach ($members->slice(1) as $member)
                <tr><td></td><td></td><td></td><td></td><td>{{ $person($member) }}</td></tr>
            @endforeach
        </tbody>
        <tr><td colspan="5" class="spt-gap"></td></tr>
        <tr><td colspan="5" class="spt-gap"></td></tr>
        <tr><td colspan="5" class="spt-gap"></td></tr>
        <tr>
            <td>
                Untuk
                @include('spt.documents.edit-button', ['field' => 'memutuskan'])
            </td>
            <td>:</td>
            <td colspan="3">
                <div data-section="memutuskan" data-raw="{{ $spt->memutuskan }}" @if ($canEdit) x-show="editing !== 'memutuskan'" @endif>@include('spt.documents.text', ['text' => $spt->memutuskan, 'style' => 'paragraphs'])</div>
                @if ($canEdit) @include('spt.partials.section-editor', ['field' => 'memutuskan']) @endif
            </td>
        </tr>
    </table>

    <div style="height: 41.7mm"></div>

    <div class="spt-sign" data-section="penutup">
        <div class="spt-sign-row"><span class="spt-sign-label">Dikeluarkan di</span><span>: {{ $spt->lokasi ?: 'Tangerang' }}</span></div>
        <div><span class="spt-underline"><span class="spt-sign-label">Pada tanggal</span><span>: {{ $tanggalSurat }}</span></span></div>
        <div class="spt-gap"></div>
        <p style="font-weight: 700">PT CITILINK INDONESIA</p>
        <div class="spt-gap"></div>
        <div class="spt-gap"></div>
        <div class="spt-gap"></div>
        <div class="spt-gap"></div>
        @include('spt.documents.signature', ['name' => $spt->ditugaskan_oleh, 'title' => $layout['signer'], 'dots' => $layout['signature_dots']])
    </div>
</div>
@endif
