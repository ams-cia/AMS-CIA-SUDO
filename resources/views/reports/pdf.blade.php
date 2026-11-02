<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $report['title'] }} {{ $meta['year'] }}</title>
    <style>
        @page { margin: 14mm 12mm 16mm 12mm; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 8pt; color: #111; }
        .header { border-bottom: 2px solid #00594F; padding-bottom: 6px; margin-bottom: 10px; }
        .header table { width: 100%; border-collapse: collapse; }
        .logo { height: 30px; }
        .unit { font-size: 7pt; font-style: italic; font-weight: bold; }
        h1 { font-size: 14pt; color: #00594F; margin: 0 0 2px; }
        .muted { color: #555; }
        .summary { width: 100%; border-collapse: separate; border-spacing: 4px 0; margin: 0 -4px 10px; }
        .summary td { border: 1px solid #d1d5db; border-top: 3px solid #00594F; padding: 5px 7px; width: 16%; }
        .summary .value { font-size: 13pt; font-weight: bold; color: #00594F; }
        h2 { font-size: 9pt; color: #00594F; text-transform: uppercase; margin: 12px 0 4px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #00594F; color: #fff; font-size: 7pt; text-align: left; padding: 4px 5px; border: 1px solid #00594F; }
        table.data td { border: 1px solid #d1d5db; padding: 3px 5px; vertical-align: top; }
        table.data tr:nth-child(even) td { background: #f7f9f8; }
        .code { font-weight: bold; color: #00594F; white-space: nowrap; }
        .note { margin-top: 8px; padding: 5px 7px; background: #fffbeb; border: 1px solid #fde68a; }
        .footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7pt; color: #666; }
        .footer .page:after { content: counter(page); }
    </style>
</head>
<body>
    <div class="footer">
        <table style="width:100%"><tr>
            <td>PT. CITILINK — {{ $report['title'] }} {{ $meta['year'] }} · {{ $meta['department'] }}</td>
            <td style="text-align:right">Dibuat {{ $meta['generated_at'] }} oleh {{ $meta['generated_by'] }} · Halaman <span class="page"></span></td>
        </tr></table>
    </div>

    <div class="header">
        <table><tr>
            <td>
                <h1>{{ $report['title'] }}</h1>
                <div class="muted">{{ $report['description'] }}</div>
                <div style="margin-top:3px"><b>Tahun:</b> {{ $meta['year'] }} &nbsp;·&nbsp; <b>Group Divisi:</b> {{ $meta['department'] }} &nbsp;·&nbsp; <b>Sumber:</b> {{ $report['source'] }}</div>
            </td>
            <td style="text-align:right; width:60mm">
                @if (file_exists(public_path('images/logo-citilink.png')))
                    <img src="{{ public_path('images/logo-citilink.png') }}" class="logo" alt="Citilink"><br>
                @endif
                <span class="unit">Satuan Pengawasan Intern</span>
            </td>
        </tr></table>
    </div>

    <table class="summary"><tr>
        @foreach ($report['summary'] as [$label, $value])
            <td><div class="value">{{ $value }}</div><div class="muted">{{ $label }}</div></td>
        @endforeach
    </tr></table>

    @foreach ($report['sections'] as $section)
        <h2>{{ $section['title'] }}</h2>
        <table class="data">
            <thead>
                <tr>
                    <th style="width:18px">No</th>
                    @foreach ($section['columns'] as $column)
                        <th>{{ $column }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($section['rows'] as $row)
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        @foreach ($row as $index => $cell)
                            <td class="{{ $index === 0 ? 'code' : '' }}">{{ $cell }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($section['columns']) + 1 }}" style="text-align:center; color:#888; padding:10px">Tidak ada data untuk filter ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endforeach

    @if (! empty($report['note']))
        <div class="note">Catatan: {{ $report['note'] }}</div>
    @endif
</body>
</html>
