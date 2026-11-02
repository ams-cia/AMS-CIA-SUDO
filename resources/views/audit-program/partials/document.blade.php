{{--
    Dokumen Audit Program format DA-004AP (A4 lanskap):
    kop "Satuan Pengawasan Intern" → AUDIT PROGRAM, judul pemeriksaan, Ref. SPT → identitas →
    tabel NO / URAIAN / PELAKSANA / WAKTU / KETERANGAN (I–V) → Disiapkan / Diperiksa / Disetujui.
    Baris III–V dirinci per butir: tiap butir punya Pelaksana, Waktu, dan Keterangan sendiri.
    data-section = bagian yang dapat diblok & dikomentari saat reviu (AuditProcedure::commentableSections);
    isi elemen ber-data-section harus persis teksnya (tanpa spasi tambahan) agar posisi komentar cocok.
    Parameter: $procedure (engagement.spt + relasinya dimuat).
--}}
@php
    use App\Models\AuditProcedure;

    $engagement = $procedure->engagement;
    $spt = $engagement?->spt;
    $day = fn ($date) => $date ? \Carbon\Carbon::parse($date)->locale('id')->translatedFormat('d F Y') : null;
    // Tanggal Pelaksanaan Audit Program sendiri; data lama tanpa tanggal memakai periode SPT / engagement
    $pelaksanaan = match (true) {
        (bool) $procedure->execution_start => $day($procedure->execution_start).' s.d. '.($day($procedure->execution_end) ?? '-'),
        (bool) $spt?->tanggal_mulai => $day($spt->tanggal_mulai).' s.d. '.($day($spt->tanggal_selesai) ?? '-'),
        (bool) $engagement?->start_date => $day($engagement->start_date).' s.d. '.($day($engagement->end_date) ?? '-'),
        default => '-',
    };
    $text = fn (string $key) => e((string) $procedure->sectionText($key));
    // Pelaksana: peran yang dicentang (bawaan Penyelia, Ketua Tim, Anggota Tim), satu peran satu baris
    $executors = function (array $list) {
        $list = $list ?: AuditProcedure::DEFAULT_EXECUTORS;

        return collect($list)->values()->map(fn ($name, $i) => '<div class="ap-name">'.e($name).($i < count($list) - 1 ? ',' : '').'</div>')->implode('');
    };
    // Baris I & II: satu isian per bagian — [nomor, kunci baris, judul, petunjuk template, field isi]
    $singles = [
        ['I', 'tujuan', 'TUJUAN PEMERIKSAAN', 'Kecukupan efektivitas pengendalian internal', 'objective'],
        ['II', 'ruang_lingkup', 'RUANG LINGKUP PEMERIKSAAN', '5 perangkat pengendalian internal', 'scope'],
    ];
    // Baris III & IV: butir langkah kerja — [nomor, kunci baris, judul, petunjuk template, field pengantar]
    $stepRows = [
        ['III', 'pendahuluan', 'LANGKAH KERJA PENDAHULUAN', 'Tujuan Divisi Auditee serta bisnis prosesnya', null],
        ['IV', 'lanjutan', 'LANGKAH KERJA LANJUTAN', 'Risiko signifikan yang dikelola hingga berada di level yang dapat diterima', 'risk_identification'],
    ];
    $signers = [
        ['Disiapkan Oleh:', $spt?->ketuaTim?->name ?? $procedure->creator?->name, 'Ketua Tim', $procedure->completed_at ?? $procedure->created_at],
        ['Diperiksa Oleh:', $spt?->penyelia?->name, 'Penyelia', $procedure->penyelia_reviewed_at],
        ['Disetujui Oleh:', $spt?->penanggungjawab?->name, 'Penanggung Jawab', $procedure->reviewed_at],
    ];
@endphp

@once
    <style>
        .ap-paper { width: 297mm; min-height: 210mm; box-sizing: border-box; padding: 12mm 22mm 14mm 24mm; background: #fff; color: #000; font-family: Aptos, Calibri, Carlito, 'Segoe UI', Arial, sans-serif; font-size: 11pt; line-height: 1.3; }
        .ap-paper * { font-family: inherit; }
        .ap-logo { text-align: right; height: 22mm; }
        .ap-logo img { width: 52mm; height: auto; display: inline-block; }
        .ap-logo div { margin-top: -1.5mm; font-size: 8pt; font-weight: 700; font-style: italic; }
        .ap-title { font-size: 20pt; font-weight: 700; color: #375623; text-decoration: underline; line-height: 1.1; }
        .ap-sub { font-style: italic; }
        .ap-info { margin: 6mm 0 6mm; border-collapse: collapse; width: 100%; font-weight: 700; }
        .ap-info td { padding: .3mm 0; vertical-align: top; }
        .ap-info td.v { font-weight: 400; }
        .ap-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        /* Garis penutup tabel: <tfoot> berulang di dasar tiap halaman cetak sehingga tabel tidak terbuka saat terpotong halaman */
        .ap-table tfoot td { border: 0; border-top: 1px solid #000; padding: 0; height: 0; }
        .ap-table th { background: #92d050; border: 1px solid #000; padding: .6mm 1.5mm; font-weight: 700; text-align: center; }
        /* Garis mendatar hanya di awal tiap bagian (I–V); butir di dalamnya tanpa garis pemisah */
        .ap-table td { border-left: 1px solid #000; border-right: 1px solid #000; padding: .8mm 2mm; vertical-align: top; overflow-wrap: anywhere; }
        .ap-table tr.ap-head td { border-top: 1px solid #000; }
        .ap-table td.no { text-align: center; font-weight: 700; }
        .ap-table td.c { text-align: center; }
        .ap-row-title { font-weight: 700; }
        .ap-name { white-space: nowrap; }
        .ap-hint { font-style: italic; color: #6b7280; }
        .ap-text { white-space: pre-line; }
        .ap-item { display: flex; gap: 2mm; }
        .ap-item > span { flex: 0 0 5mm; }
        .ap-item > div { flex: 1 1 auto; min-width: 0; }
        .ap-sign { margin: 14mm auto 0; width: 78%; border-collapse: collapse; table-layout: fixed; font-weight: 700; text-align: center; break-inside: avoid; }
        .ap-sign td { border: 1px solid #000; padding: 1mm 2mm 1.5mm; vertical-align: top; }
        .ap-sign .space { height: 26mm; }
        @media print {
            .ap-paper { box-shadow: none !important; padding-top: 8mm; padding-bottom: 0; min-height: 0; }
            .ap-table tr { break-inside: avoid; }
        }
    </style>
@endonce

<div class="ap-paper" data-ap-document>
    <div class="ap-logo">
        <img src="{{ asset('images/logo-citilink.png') }}" alt="Citilink">
        <div>Satuan Pengawasan Intern</div>
    </div>

    <div class="ap-title">AUDIT PROGRAM</div>
    <div class="ap-sub">{{ mb_strtoupper((string) ($engagement?->title ?? '-')) }}</div>
    <div><strong>Ref. :</strong> <span class="ap-sub">{{ $spt?->nomor_surat ?? '-' }}</span></div>

    <table class="ap-info">
        <colgroup><col style="width: 17%"><col style="width: 2%"><col style="width: 29%"><col style="width: 19%"><col style="width: 2%"><col style="width: 31%"></colgroup>
        <tr><td>No. KKP</td><td>:</td><td class="v" colspan="4">{{ $procedure->working_paper_code }}</td></tr>
        <tr>
            <td>Obyek Pemeriksaan</td><td>:</td><td class="v">{{ $engagement?->department?->name ?? '-' }}</td>
            <td>Sasaran Pemeriksaan</td><td>:</td><td class="v">{{ $procedure->area }}</td>
        </tr>
        <tr>
            <td>Periode Pemeriksaan</td><td>:</td><td class="v">{{ $procedure->audit_period ?: '-' }}</td>
            <td>Tanggal Pelaksanaan</td><td>:</td><td class="v">{{ $pelaksanaan }}</td>
        </tr>
    </table>

    <table class="ap-table">
        <colgroup><col style="width: 4.5%"><col style="width: 41.5%"><col style="width: 17%"><col style="width: 16%"><col style="width: 21%"></colgroup>
        <thead>
            <tr><th>NO</th><th>URAIAN</th><th>PELAKSANA</th><th>WAKTU</th><th>KETERANGAN</th></tr>
        </thead>
        <tfoot><tr><td colspan="5"></td></tr></tfoot>
        <tbody>
            {{-- I & II --}}
            @foreach ($singles as [$no, $key, $title, $hint, $field])
                <tr class="ap-head">
                    <td class="no">{{ $no }}</td>
                    <td>
                        <div class="ap-row-title">{{ $title }}</div>
                        @if (filled($procedure->{$field}))
                            <div class="ap-text" data-section="{{ $field }}">{!! $text($field) !!}</div>
                        @else
                            <div class="ap-hint">({{ $hint }})</div>
                        @endif
                    </td>
                    <td class="c">{!! $executors($procedure->rowExecutors($key)) !!}</td>
                    <td class="c">{{ $procedure->row($key, 'waktu') }}</td>
                    <td>{{ $procedure->row($key, 'keterangan') }}</td>
                </tr>
            @endforeach

            {{-- III & IV: tiap butir langkah kerja pada barisnya sendiri --}}
            @foreach ($stepRows as [$no, $key, $title, $hint, $intro])
                @php $items = $procedure->stepItems($key); @endphp
                <tr class="ap-head">
                    <td class="no">{{ $no }}</td>
                    <td>
                        <div class="ap-row-title">{{ $title }}</div>
                        @if ($intro && filled($procedure->{$intro}))
                            <div class="ap-text" data-section="{{ $intro }}">{!! $text($intro) !!}</div>
                        @elseif ($items === [])
                            <div class="ap-hint">({{ $hint }})</div>
                        @endif
                    </td>
                    <td class="c">@if ($items === []){!! $executors([]) !!}@endif</td>
                    <td></td>
                    <td></td>
                </tr>
                @foreach ($items as $index => $item)
                    <tr data-ap-item="{{ $key }}.{{ $index }}">
                        <td></td>
                        <td>
                            <div class="ap-item"><span>{{ $index + 1 }}.</span><div class="ap-text" data-section="{{ $key }}.{{ $index }}">{!! $text("{$key}.{$index}") !!}</div></div>
                        </td>
                        <td class="c">{!! $executors($item['pelaksana']) !!}</td>
                        <td class="c">{{ $item['waktu'] }}</td>
                        <td>{{ $item['keterangan'] }}</td>
                    </tr>
                @endforeach
            @endforeach

            {{-- V: tujuh butir tetap --}}
            <tr class="ap-head">
                <td class="no">V</td>
                <td><div class="ap-row-title">PENYELESAIAN PEMERIKSAAN</div></td>
                <td></td><td></td><td></td>
            </tr>
            @foreach ($procedure->completionItems() as $index => $item)
                <tr data-ap-item="penyelesaian.{{ $index }}">
                    <td></td>
                    <td><div class="ap-item"><span>{{ $index + 1 }}.</span><div>{{ $item['text'] }}</div></div></td>
                    <td class="c">{!! $executors($item['pelaksana']) !!}</td>
                    <td class="c">{{ $item['waktu'] }}</td>
                    <td>{{ $item['keterangan'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="ap-sign">
        <tr>
            @foreach ($signers as [$label, $name, $role, $date])
                <td>
                    <div>{{ $label }}</div>
                    <div class="space"></div>
                    <div>({{ $name ?: '..............................' }})</div>
                    <div>{{ $role }}</div>
                    <div>Tanggal: {{ $date ? $day($date) : '____________' }}</div>
                </td>
            @endforeach
        </tr>
    </table>
</div>
