{{--
    Satu panel grafik Reports (data dari App\Support\AuditReportVisuals). Parameter: $chart.
    bar / hbar digambar Chart.js (resources/js/report-charts.js); segment, meter, heatmap berupa HTML.
    Setiap panel punya "Lihat tabel data" agar angka tetap terbaca tanpa bergantung pada warna.
--}}
@php
    $series = $chart['series'] ?? [];
    $total = collect($series)->sum(fn ($s) => array_sum($s['data']));
    $unit = $chart['unit'] ?? '';
    $kind = $chart['kind'];
    $isEmpty = $kind === 'heatmap' ? collect($chart['cells'])->sum('count') === 0 : $total === 0;
    $colorVar = fn (?string $key) => $key === null ? 'var(--c-slot1)' : (str_starts_with($key, '#') ? $key : 'var(--c-'.$key.')');
    $height = match ($kind) {
        'hbar' => max(190, count($chart['labels']) * 36 + (count($series) > 1 ? 46 : 12)),
        'bar' => ! empty($chart['wide']) ? 300 : 270,
        default => null,
    };
    $parts = in_array($kind, ['segment', 'meter'], true)
        ? collect($chart['labels'])->map(fn ($label, $i) => ['label' => $label, 'count' => $series[0]['data'][$i] ?? 0, 'color' => $chart['colors'][$i] ?? null])
        : collect();
    $partTotal = max(1, $parts->sum('count'));
    // Teks di atas sel peta risiko: putih pada warna gelap, hitam pada warna terang
    $ink = function (string $hex) {
        $hex = ltrim($hex, '#');
        if (strlen($hex) !== 6) return '#fff';
        [$r, $g, $b] = array_map(fn ($c) => hexdec($c) / 255, str_split($hex, 2));
        return (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) > 0.6 ? '#0b0b0b' : '#ffffff';
    };
@endphp

<section class="rc-panel {{ ! empty($chart['wide']) ? 'xl:col-span-2' : '' }}" data-chart-panel="{{ $chart['id'] }}">
    <header class="rc-panel-head">
        <div class="min-w-0">
            <h3 class="rc-panel-title">{{ $chart['title'] }}</h3>
            <p class="rc-panel-sub">{{ $chart['subtitle'] }}</p>
        </div>
        @if (! $isEmpty && $kind !== 'heatmap' && $unit === '')
            <span class="rc-panel-total">Total {{ number_format($total, 0, ',', '.') }}</span>
        @endif
    </header>

    @if ($isEmpty)
        <div class="rc-empty"><i class="fa-regular fa-chart-bar"></i> Belum ada data untuk tahun / Group Divisi ini.</div>
    @elseif (in_array($kind, ['bar', 'hbar'], true))
        <div class="rc-canvas" style="height: {{ $height }}px" data-report-chart>
            <canvas role="img" aria-label="{{ $chart['title'] }}"></canvas>
            <script type="application/json">@json($chart)</script>
        </div>
        @if (! empty($chart['note']))<p class="rc-panel-note" data-chart-note><i class="fa-solid fa-circle-info"></i> {{ $chart['note'] }}</p>@endif
    @elseif ($kind === 'meter')
        <div class="rc-meter"><span class="rc-meter-value">{{ $chart['value'] }}</span><span class="rc-meter-unit">{{ $unit }}</span></div>
        <p class="rc-meter-note">{{ $chart['note'] }}</p>
        <div class="rc-meter-track" title="{{ $chart['value'] }}{{ $unit }}"><div class="rc-meter-fill" style="width: {{ min(100, $chart['value']) }}%"></div></div>
    @endif

    @if (! $isEmpty && in_array($kind, ['segment', 'meter'], true))
        <div class="rc-seg" role="img" aria-label="{{ $chart['title'] }}">
            @foreach ($parts->where('count', '>', 0) as $part)
                @php $pct = round($part['count'] / $partTotal * 100); @endphp
                <div class="rc-seg-part" style="flex: {{ $part['count'] }} 1 0; background: {{ $colorVar($part['color']) }}" title="{{ $part['label'] }}: {{ $part['count'] }} ({{ $pct }}%)">
                    @if ($pct >= 9)<span>{{ $part['count'] }}</span>@endif
                </div>
            @endforeach
        </div>
        <div class="rc-legend">
            @foreach ($parts as $part)
                <span class="rc-legend-item"><span class="rc-dot" style="background: {{ $colorVar($part['color']) }}"></span>{{ $part['label'] }} <b>{{ $part['count'] }}</b> ({{ round($part['count'] / $partTotal * 100) }}%)</span>
            @endforeach
        </div>
    @endif

    @if (! $isEmpty && $kind === 'heatmap')
        <div class="flex items-stretch gap-2">
            <div class="rc-heat-axis flex items-center" style="writing-mode: vertical-rl; transform: rotate(180deg);">Likelihood</div>
            <div class="flex-1 min-w-0">
                <div class="rc-heat">
                    @foreach (collect($chart['cells'])->chunk(5) as $row)
                        <div class="rc-heat-y">{{ $row->first()['likelihood'] }} · {{ $chart['likelihood'][$row->first()['likelihood']] }}</div>
                        @foreach ($row as $cell)
                            <div class="rc-heat-cell {{ $cell['count'] ? '' : 'is-empty' }}" style="background: {{ $cell['color'] }}; color: {{ $ink($cell['color']) }}"
                                title="Likelihood {{ $cell['likelihood'] }} × Impact {{ $cell['impact'] }} = skor {{ $cell['score'] }} ({{ $cell['level'] }}) · {{ $cell['count'] }} risiko">
                                {{ $cell['count'] ?: $cell['score'] }}
                                @if ($cell['count'])<small>skor {{ $cell['score'] }}</small>@endif
                            </div>
                        @endforeach
                    @endforeach
                    <div></div>
                    @foreach ($chart['impact'] as $level => $label)
                        <div class="rc-heat-x">{{ $level }} · {{ $label }}</div>
                    @endforeach
                </div>
                <p class="rc-heat-axis text-center mt-1">Impact</p>
            </div>
        </div>
        <div class="rc-legend">
            @foreach ($chart['levels'] as $level => $meta)
                <span class="rc-legend-item"><span class="rc-dot" style="background: {{ $meta['color'] }}"></span>{{ $level }} ({{ $meta['min'] }}–{{ $meta['max'] }})</span>
            @endforeach
            <span class="rc-legend-item">Sel pudar = belum ada risiko (angka = skor)</span>
        </div>
    @endif

    @if (! $isEmpty && $kind !== 'heatmap')
        <details class="rc-data">
            <summary><i class="fa-solid fa-chevron-right"></i> Lihat tabel data</summary>
            <table class="rc-table">
                <thead><tr><th>{{ $kind === 'hbar' ? 'Kategori' : 'Label' }}</th>@foreach ($series as $s)<th class="n">{{ $s['name'] }}</th>@endforeach @if (count($series) > 1)<th class="n">Total</th>@endif</tr></thead>
                <tbody>
                    @foreach ($chart['labels'] as $i => $label)
                        <tr>
                            <td>{{ $label }}</td>
                            @foreach ($series as $s)<td class="n">{{ $s['data'][$i] ?? 0 }}{{ $unit }}</td>@endforeach
                            @if (count($series) > 1)<td class="n">{{ collect($series)->sum(fn ($s) => $s['data'][$i] ?? 0) }}</td>@endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </details>
    @endif
</section>
