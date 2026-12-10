{{--
    Dokumen BATL format resmi (acuan: BATL 00007-2026):
    kop alamat + logo → judul bertumpuk (BERITA ACARA / TINDAK LANJUT / judul / ANTARA / auditee / DENGAN / Internal Audit / Nomor)
    → paragraf pembuka (rujukan LHP) → tabel Matriks Tindak Lanjut → paragraf penutup → tanda tangan.
    Parameter: $batl (spt, lhp, items dimuat).
--}}
@php
    $logo = asset('images/logo-citilink.png');
    $address = ['PT Citilink Indonesia', 'Management Office', 'Citilink Management Building', 'Jalan M2, Soekarno - Hatta International Airport Tangerang, 15000, Banten Indonesia',
        'Tromol Pos 123 TNG 15000', 'Phone   : +62 3950 9000', 'Website : www.citilink.co.id'];
    $upper = fn (?string $text) => mb_strtoupper(trim((string) $text));
    $items = $batl->items;
@endphp

@once
    <style>
        .batl-doc { color: #000; font-family: Calibri, Carlito, 'Segoe UI', Arial, sans-serif; font-size: 11pt; line-height: 1.4; }
        .batl-doc * { font-family: inherit; }
        .batl-sheet { width: 210mm; min-height: 297mm; margin: 0 auto 8mm; padding: 10mm 18mm 16mm 20mm; background: #fff; box-shadow: 0 1px 8px rgba(0, 0, 0, .18); box-sizing: border-box; }
        .batl-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 6mm; }
        .batl-address { font-family: Tahoma, Verdana, Arial, sans-serif; font-size: 7pt; line-height: 1.3; white-space: pre-line; }
        .batl-address * { font-family: inherit; }
        .batl-head img { width: 62mm; height: auto; margin-top: 2mm; }
        .batl-title { margin: 6mm auto 0; text-align: center; font-weight: 700; line-height: 1.75; color: #1f3b57; }
        .batl-title-rule { border: 0; border-top: 1.5px solid #000; margin: 2mm 0 5mm; }
        .batl-text { text-align: justify; margin: 0 0 3mm; }
        .batl-table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 10pt; margin: 1mm 0 5mm; }
        .batl-table th { background: #f2f2f2; font-weight: 700; text-align: center; vertical-align: middle; border: 1px solid #555; padding: 1.5mm; color: #1f3b57; }
        .batl-table td { border: 1px solid #555; padding: 1.2mm 1.8mm; vertical-align: top; text-align: justify; overflow-wrap: anywhere; }
        .batl-table td.c, .batl-table td.status { text-align: center; overflow-wrap: normal; word-break: normal; hyphens: none; }
        .batl-table td.status { text-align: center; font-weight: 700; font-style: italic; }
        .batl-table ol { margin: 0; padding-left: 4.5mm; list-style: decimal; }
        .batl-empty { color: #9ca3af; font-style: italic; }
        .batl-sign { text-align: center; break-inside: avoid; }
        .batl-sign-name { font-weight: 700; text-decoration: underline; text-transform: uppercase; }
        .batl-sign-space { height: 20mm; }
        .batl-sign-cols { display: flex; justify-content: space-between; gap: 10mm; margin-top: 6mm; }
        .batl-sign-cols > div { width: 48%; text-align: left; }
        .batl-sign-cols > div:last-child { text-align: left; padding-left: 8mm; }
        @media print {
            @page { size: A4; margin: 0; }
            .batl-sheet { box-shadow: none; margin: 0 auto; min-height: auto; }
        }
    </style>
@endonce

<div class="batl-doc" data-batl-document>
    <div class="batl-sheet">
        <div class="batl-head">
            <div class="batl-address">{{ implode("\n", $address) }}</div>
            <img src="{{ $logo }}" alt="Citilink">
        </div>

        <div class="batl-title" data-batl-title>
            <div>BERITA ACARA</div>
            <div>TINDAK LANJUT</div>
            <div>{{ $upper($batl->judul_batl) }}</div>
            <div>ANTARA</div>
            <div>{{ $upper($batl->pihak_auditee) ?: '-' }}</div>
            <div>DENGAN</div>
            <div>{{ $upper($batl->pihak_ia ?: \App\Models\Batl::DEFAULT_PIHAK_IA) }}</div>
            <div>Nomor: {{ $batl->nomor_batl }}</div>
        </div>
        <hr class="batl-title-rule">

        <p class="batl-text" data-batl-opening>{{ $batl->openingText() }}</p>

        <table class="batl-table" data-batl-table>
            <colgroup>
                <col style="width: 7%"><col style="width: 19%"><col style="width: 23%"><col style="width: 9%"><col style="width: 11%"><col style="width: 9%"><col style="width: 22%">
            </colgroup>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Temuan</th>
                    <th>Rekomendasi</th>
                    <th>UIC</th>
                    <th>Direktorat</th>
                    <th>Status Tindak Lanjut</th>
                    <th>Keterangan Tindak Lanjut</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($items as $item)
                    @php $recs = $item->rekomendasiList(); @endphp
                    <tr>
                        <td class="c">{{ $loop->iteration }}</td>
                        <td>{{ $item->temuan }}</td>
                        <td>
                            @if (count($recs) > 1)
                                <ol>@foreach ($recs as $rec)<li>{{ $rec }}</li>@endforeach</ol>
                            @else
                                {{ $recs[0] ?? '-' }}
                            @endif
                        </td>
                        <td class="c">{{ $item->uic ?: '-' }}</td>
                        <td class="c">{{ $item->direktorat ?: '-' }}</td>
                        <td class="status">{!! $item->status ? e($item->status) : '<span class="batl-empty">-</span>' !!}</td>
                        <td>{!! filled($item->keterangan) ? nl2br(e($item->keterangan)) : '<span class="batl-empty">-</span>' !!}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="c batl-empty">Belum ada temuan DTS yang disetujui Penyelia untuk SPT ini.</td></tr>
                @endforelse
            </tbody>
        </table>

        <p class="batl-text" data-batl-closing>{{ $batl->closingText() }}</p>

        <div class="batl-sign" data-batl-signatures style="margin-top: 6mm;">
            <div>Diajukan Oleh,</div>
            <div>{{ $batl->diajukan_jabatan ?: '-' }}</div>
            <div class="batl-sign-space"></div>
            <div class="batl-sign-name">{{ $batl->diajukan_nama ?: '-' }}</div>

            <div style="margin-top: 6mm;">Disetujui Oleh,</div>
            <div class="batl-sign-cols">
                <div>
                    <div>{{ $batl->ia_jabatan ?: \App\Models\Batl::DEFAULT_IA_JABATAN }}</div>
                    <div class="batl-sign-space"></div>
                    <div class="batl-sign-name">{{ $batl->ia_nama ?: '-' }}</div>
                </div>
                <div>
                    <div>{{ $batl->auditee_jabatan ?: '-' }}</div>
                    <div class="batl-sign-space"></div>
                    <div class="batl-sign-name">{{ $batl->auditee_nama ?: '-' }}</div>
                </div>
            </div>
        </div>
    </div>
</div>
