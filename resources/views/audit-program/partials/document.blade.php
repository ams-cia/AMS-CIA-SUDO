{{--
    Dokumen Audit Program format DA-004AP (A4 lanskap):
    kop "Satuan Pengawasan Intern" → AUDIT PROGRAM, judul pemeriksaan, Ref. SPT → identitas →
    tabel NO / URAIAN / PELAKSANA / WAKTU / KETERANGAN (I–V) → Disiapkan / Diperiksa / Disetujui.
    Baris III–V dirinci per butir: tiap butir punya Pelaksana, Waktu, dan Keterangan sendiri.
    data-section = bagian yang dapat diblok & dikomentari saat tinjauan (AuditProcedure::commentableSections);
    isi elemen ber-data-section harus persis teksnya (tanpa spasi tambahan) agar posisi komentar cocok.
    Dokumen dibagi per halaman A4 oleh resources/js/doc-paginate.js (review = cetak).
    data-ap-row = bagian I–V (penunjuk letak pada ruang kerja review), data-ap-field = isian identitas.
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
    // Isian rich text (HTML bersih) atau teks polos lama; textContent = AuditProcedure::sectionText() (posisi komentar)
    $text = fn (string $key) => $procedure->sectionHtml($key);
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
    @include('audit-program.partials.document-styles')
@endonce

@php
    // Format hasil menu Perubahan Format Surat (backend); null = format bawaan di bawah
    $formatted = \App\Support\Formats\DocumentFormats::render(\App\Support\Formats\DocumentFormats::type('audit-program')->bind($procedure));
@endphp
@if ($formatted !== null)
{!! $formatted !!}
@else
<div class="ap-doc" data-ap-document>
<div class="ap-paper">
    <div class="ap-logo">
        <img src="{{ asset('images/logo-citilink.png') }}" alt="Citilink">
        <div>Satuan Pengawasan Intern</div>
    </div>

    <div class="ap-title">AUDIT PROGRAM</div>
    <div class="ap-sub">{{ mb_strtoupper((string) ($engagement?->title ?? '-')) }}</div>
    <div data-ap-field="ref"><strong>Ref. :</strong> <span class="ap-sub">{{ $spt?->nomor_surat ?? '-' }}</span></div>

    <table class="ap-info">
        <colgroup><col style="width: 17%"><col style="width: 2%"><col style="width: 29%"><col style="width: 19%"><col style="width: 2%"><col style="width: 31%"></colgroup>
        <tr><td>No. KKP</td><td>:</td><td class="v" colspan="4" data-ap-field="kkp">{{ $procedure->working_paper_code }}</td></tr>
        <tr>
            <td>Obyek Pemeriksaan</td><td>:</td><td class="v" data-ap-field="obyek">{{ $engagement?->department?->name ?? '-' }}</td>
            <td>Sasaran Pemeriksaan</td><td>:</td><td class="v" data-ap-field="sasaran">{{ $procedure->area }}</td>
        </tr>
        <tr>
            <td>Periode Pemeriksaan</td><td>:</td><td class="v" data-ap-field="periode">{{ $procedure->audit_period ?: '-' }}</td>
            <td>Tanggal Pelaksanaan</td><td>:</td><td class="v" data-ap-field="pelaksanaan">{{ $pelaksanaan }}</td>
        </tr>
    </table>

    <table class="ap-table">
        <colgroup><col style="width: 4.5%"><col style="width: 41.5%"><col style="width: 15%"><col style="width: 21%"><col style="width: 18%"></colgroup>
        <thead>
            <tr><th>NO</th><th>URAIAN</th><th>PELAKSANA</th><th>WAKTU</th><th>KETERANGAN</th></tr>
        </thead>
        <tbody>
            {{-- I & II --}}
            @foreach ($singles as [$no, $key, $title, $hint, $field])
                <tr class="ap-head" data-ap-row="{{ $key }}">
                    <td class="no">{{ $no }}</td>
                    <td>
                        <div class="ap-row-title">{{ $title }}</div>
                        @if (filled($procedure->{$field}))
                            <div class="{{ $procedure->sectionClass($field) }}" data-section="{{ $field }}">{!! $text($field) !!}</div>
                        @else
                            <div class="ap-hint">({{ $hint }})</div>
                        @endif
                    </td>
                    {{-- I & II tanpa Pelaksana & Waktu (AuditProcedure::ROWS_WITHOUT_EXECUTOR) --}}
                    <td class="c"></td>
                    <td class="c"></td>
                    <td class="ap-ket">{{ $procedure->row($key, 'keterangan') }}</td>
                </tr>
            @endforeach

            {{-- III & IV: tiap butir langkah kerja pada barisnya sendiri --}}
            @foreach ($stepRows as [$no, $key, $title, $hint, $intro])
                @php $items = $procedure->stepItems($key); @endphp
                {{-- ap-rowhead: judul bagian tanpa isi, tidak ditinggal sendirian di bawah halaman --}}
                <tr class="ap-head{{ $items !== [] && ! ($intro && filled($procedure->{$intro})) ? ' ap-rowhead' : '' }}" data-ap-row="{{ $key }}">
                    <td class="no">{{ $no }}</td>
                    <td>
                        <div class="ap-row-title">{{ $title }}</div>
                        @if ($intro && filled($procedure->{$intro}))
                            <div class="{{ $procedure->sectionClass($intro) }}" data-section="{{ $intro }}">{!! $text($intro) !!}</div>
                        @elseif ($items === [])
                            <div class="ap-hint">({{ $hint }})</div>
                        @endif
                    </td>
                    <td class="c">@if ($items === []){!! $executors([]) !!}@endif</td>
                    <td></td>
                    <td></td>
                </tr>
                @foreach ($items as $index => $item)
                    <tr data-ap-item="{{ $key }}.{{ $index }}" data-ap-row="{{ $key }}">
                        <td></td>
                        <td>
                            <div class="ap-item"><span>{{ $index + 1 }}.</span><div class="{{ $procedure->sectionClass("{$key}.{$index}") }}" data-section="{{ $key }}.{{ $index }}">{!! $text("{$key}.{$index}") !!}</div></div>
                        </td>
                        <td class="c">{!! $executors($item['pelaksana']) !!}</td>
                        <td class="c">{{ $item['waktu'] }}</td>
                        <td class="ap-ket">{{ $item['keterangan'] }}</td>
                    </tr>
                @endforeach
            @endforeach

            {{-- V: tujuh butir tetap --}}
            <tr class="ap-head ap-rowhead" data-ap-row="penyelesaian">
                <td class="no">V</td>
                <td><div class="ap-row-title">PENYELESAIAN PEMERIKSAAN</div></td>
                <td></td><td></td><td></td>
            </tr>
            @foreach ($procedure->completionItems() as $index => $item)
                <tr data-ap-item="penyelesaian.{{ $index }}" data-ap-row="penyelesaian">
                    <td></td>
                    <td><div class="ap-item"><span>{{ $index + 1 }}.</span><div>{{ $item['text'] }}</div></div></td>
                    <td class="c">{!! $executors($item['pelaksana']) !!}</td>
                    <td class="c">{{ $item['waktu'] }}</td>
                    <td class="ap-ket">{{ $item['keterangan'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="ap-sign">
        <tr>
            @foreach ($signers as [$label, $name, $role, $date])
                <td data-ap-sign="{{ $loop->iteration }}">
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
</div>
@endif
