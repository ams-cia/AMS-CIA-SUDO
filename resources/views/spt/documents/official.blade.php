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
    <style>
        .spt-paper { position: relative; width: 210mm; min-height: 297mm; box-sizing: border-box; padding: 37.5mm 20.1mm 17.8mm 21.1mm; background: #fff; color: #000; font-family: Arial, "Liberation Sans", Helvetica, sans-serif; font-size: 10pt; line-height: 1.15; text-align: left; }
        .spt-paper * { font-family: inherit; }
        .spt-paper p { margin: 0; }
        .spt-logo { position: absolute; top: 11.1mm; right: 20.1mm; width: 52.3mm; height: auto; }
        .spt-title { text-align: center; font-size: 12pt; font-weight: 700; text-decoration: underline; }
        .spt-nomor { text-align: center; font-weight: 700; }
        .spt-heading { text-align: center; font-size: 12pt; font-weight: 700; }
        .spt-gap { height: 11.5pt; }
        .spt-gap-12 { height: 13.8pt; }
        .spt-table { border-collapse: collapse; table-layout: fixed; }
        .spt-table td { padding: 0 1.9mm; vertical-align: top; text-align: justify; position: relative; }
        .spt-p { text-align: justify; }
        .spt-blank { height: 11.5pt; }
        .spt-alpha { display: flex; text-align: justify; }
        .spt-alpha-marker { flex: 0 0 5.6mm; }
        .spt-alpha-text { flex: 1 1 auto; min-width: 0; }
        .spt-list-wide .spt-alpha-marker { flex-basis: 6.35mm; } /* daftar Menimbang (indentasi 0,25 inci di template) */
        .spt-sign { margin-left: 76.2mm; }
        .spt-sign-row { display: flex; }
        .spt-sign-label { flex: 0 0 25.4mm; }
        .spt-underline { display: inline-flex; border-bottom: 0.75pt solid #000; line-height: 1.05; }
        .spt-edit-btn { position: absolute; right: calc(100% + 2mm); top: 0; white-space: nowrap; }
        @media print { .spt-paper { box-shadow: none !important; border: 0 !important; border-radius: 0 !important; } }
    </style>
@endonce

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
        {{-- Nama "Ditugaskan Oleh" dan jabatan penanda tangan dibuat sama lebar selama masih enak dibaca:
             nama pendek direnggangkan antarhurufnya (paling banyak 0,2 × ukuran huruf); untuk nama panjang, nama
             dirapatkan tipis dan jabatan direnggangkan (paling banyak 0,32 ×). Huruf tidak pernah dipersempit. SPT lama tanpa nama tetap titik-titik. --}}
        @if ($spt->ditugaskan_oleh)
            <p class="spt-signer-name" style="font-weight: 700"><span data-signer-name>{{ $spt->ditugaskan_oleh }}</span></p>
            <p style="font-weight: 700"><span data-signer-title style="display: inline-block; white-space: nowrap">{{ $layout['signer'] }}</span></p>
            <script>
                (function (script) {
                    const box = script.previousElementSibling.previousElementSibling; // <p class="spt-signer-name">
                    const name = box.querySelector('[data-signer-name]');
                    const title = script.previousElementSibling.querySelector('[data-signer-title]');
                    const MAX_SPREAD = 0.2;        // nama direnggangkan paling banyak (× ukuran huruf)
                    const MAX_TITLE_SPREAD = 0.32; // jabatan (huruf kapital) direnggangkan paling banyak
                    const MAX_TIGHTEN = 0.03;      // nama dirapatkan paling banyak

                    const fit = () => {
                        // Kembalikan ke ukuran asli, lalu ukur
                        [name, title].forEach(el => Object.assign(el.style, { display: 'inline-block', whiteSpace: 'nowrap', letterSpacing: '0', marginRight: '0', transform: '' }));
                        Object.assign(box.style, { width: 'auto', borderBottom: '0', overflow: 'visible' });

                        // Rasio zoom halaman (kertas diperkecil di layar sempit), diukur dengan batang 1000px
                        const probe = document.createElement('span');
                        probe.style.cssText = 'position:absolute;visibility:hidden;display:block;width:1000px;height:0';
                        box.appendChild(probe);
                        const zoom = probe.getBoundingClientRect().width / 1000 || 1;
                        probe.remove();

                        const fontSize = parseFloat(getComputedStyle(name).fontSize) || 16;
                        const width = el => el.getBoundingClientRect().width / zoom;
                        const gaps = el => Math.max(1, Array.from(el.textContent.trim()).length - 1);
                        const space = (el, value) => {
                            el.style.letterSpacing = value + 'px';
                            el.style.marginRight = -value + 'px'; // jarak setelah huruf terakhir tidak ikut dihitung
                            return value * gaps(el);
                        };
                        let nameWidth = width(name), titleWidth = width(title);
                        if (!nameWidth || !titleWidth) return;

                        if (nameWidth < titleWidth) {
                            // Nama pendek: direnggangkan menuju lebar jabatan
                            nameWidth += space(name, Math.min((titleWidth - nameWidth) / gaps(name), MAX_SPREAD * fontSize));
                        } else if (nameWidth > titleWidth) {
                            // Nama panjang: dirapatkan tipis, lalu jabatan direnggangkan menuju lebar nama
                            nameWidth += space(name, Math.max((titleWidth - nameWidth) / gaps(name), -MAX_TIGHTEN * fontSize));
                            if (nameWidth > titleWidth) {
                                titleWidth += space(title, Math.min((nameWidth - titleWidth) / gaps(title), MAX_TITLE_SPREAD * fontSize));
                            }
                        }

                        // Garis bawah selebar baris terpanjang
                        Object.assign(box.style, { width: Math.max(nameWidth, titleWidth) + 'px', borderBottom: '0.75pt solid #000', overflow: 'hidden', whiteSpace: 'nowrap', lineHeight: '1.05' });
                    };

                    fit();
                    if (document.fonts && document.fonts.ready) document.fonts.ready.then(fit);
                    window.addEventListener('load', fit);
                    window.addEventListener('beforeprint', fit);
                })(document.currentScript);
            </script>
        @else
            <p style="font-weight: 700; text-decoration: underline">{{ str_repeat('.', $layout['signature_dots']) }}</p>
            <p style="font-weight: 700">{{ $layout['signer'] }}</p>
        @endif
    </div>
</div>
