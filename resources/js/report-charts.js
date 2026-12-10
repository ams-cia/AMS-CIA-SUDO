// Reports → Grafik: menggambar panel [data-report-chart] dengan Chart.js (dimuat global di layouts/partials/head).
// Warna dibaca dari variabel CSS .rc-root (resources/css/report-charts.css) sehingga mode terang/gelap ikut berganti.
// Gaya mengikuti panduan visualisasi: batang tipis berujung bulat 4px, celah 2px antar-segmen tumpukan,
// grid tipis, legenda hanya untuk ≥ 2 seri, label total selektif di ujung batang, tooltip saat hover.

const charts = new Map();

function palette(root) {
    const style = getComputedStyle(root);
    return (key) => {
        if (!key) return style.getPropertyValue('--c-slot1').trim();
        if (key.startsWith('#') || key.startsWith('rgb')) return key;
        return style.getPropertyValue('--c-' + key).trim() || key;
    };
}

// Total di ujung tiap batang (jumlah tumpukan) — satu angka per batang, tidak di tiap segmen
const endLabels = {
    id: 'rcEndLabels',
    afterDatasetsDraw(chart, _args, options) {
        if (!options || !options.show) return;
        const { ctx, data } = chart;
        const horizontal = chart.options.indexAxis === 'y';
        const visible = data.datasets.map((_, i) => chart.isDatasetVisible(i));
        ctx.save();
        ctx.font = '700 11px system-ui, -apple-system, "Segoe UI", sans-serif';
        ctx.fillStyle = options.color;
        data.labels.forEach((_, index) => {
            const total = data.datasets.reduce((sum, ds, i) => sum + (visible[i] ? Number(ds.data[index]) || 0 : 0), 0);
            if (!total) return;
            // Batang paling ujung yang tampil untuk posisi label
            let element = null;
            for (let i = data.datasets.length - 1; i >= 0; i--) {
                if (!visible[i]) continue;
                const meta = chart.getDatasetMeta(i);
                if (meta.data[index] && Number(data.datasets[i].data[index])) { element = meta.data[index]; break; }
            }
            if (!element) return;
            const text = total + (options.unit || '');
            if (horizontal) {
                ctx.textAlign = 'left'; ctx.textBaseline = 'middle';
                ctx.fillText(text, element.x + 6, element.y);
            } else {
                ctx.textAlign = 'center'; ctx.textBaseline = 'bottom';
                ctx.fillText(text, element.x, element.y - 4);
            }
        });
        ctx.restore();
    },
};

function build(el) {
    const spec = JSON.parse(el.querySelector('script[type="application/json"]').textContent);
    const canvas = el.querySelector('canvas');
    if (!canvas || !window.Chart) return;
    const color = palette(el.closest('.rc-root') || document.documentElement);
    const surface = color('surface');
    const horizontal = spec.kind === 'hbar';
    const stacked = Boolean(spec.stacked);
    const multi = spec.series.length > 1;
    const unit = spec.unit || '';

    const datasets = spec.series.map((series, i) => {
        const last = i === spec.series.length - 1;
        const fill = !multi && spec.colors ? spec.colors.map((c) => color(c)) : color(series.color);
        return {
            label: series.name,
            data: series.data,
            backgroundColor: fill,
            hoverBackgroundColor: fill,
            // Celah 2px warna permukaan antar-segmen tumpukan; ujung data membulat 4px
            borderColor: surface,
            borderWidth: stacked ? (horizontal ? { right: last ? 0 : 2 } : { top: last ? 0 : 2 }) : 0,
            borderRadius: stacked ? (last ? 4 : 0) : 4,
            borderSkipped: 'start',
            maxBarThickness: horizontal ? 20 : 34,
            categoryPercentage: multi && !stacked ? 0.7 : 0.78,
            barPercentage: multi && !stacked ? 0.92 : 0.9,
        };
    });

    const grid = { color: color('grid'), drawTicks: false };
    const ticks = { color: color('ink-2'), font: { size: 11 }, padding: 6 };
    const valueAxis = {
        beginAtZero: true, stacked, grid, border: { display: false },
        ticks: { ...ticks, precision: 0, callback: (v) => v + unit },
        ...(spec.max ? { max: spec.max } : {}),
        // Ruang untuk label total di ujung batang
        grace: spec.max ? 0 : '12%',
    };
    const categoryAxis = {
        stacked, grid: { display: false }, border: { color: color('axis') },
        ticks: { ...ticks, autoSkip: false, callback(value) {
            const label = this.getLabelForValue(value);
            return horizontal && label.length > 26 ? label.slice(0, 25) + '…' : label;
        } },
    };

    const chart = new window.Chart(canvas, {
        type: 'bar',
        data: { labels: spec.labels, datasets },
        plugins: [endLabels],
        options: {
            indexAxis: horizontal ? 'y' : 'x',
            responsive: true,
            maintainAspectRatio: false,
            animation: { duration: 450 },
            layout: { padding: { right: horizontal ? (unit ? 42 : 28) : 4, top: horizontal ? 0 : 6 } },
            interaction: { mode: stacked || multi ? 'index' : 'nearest', axis: horizontal ? 'y' : 'x', intersect: false },
            scales: horizontal ? { x: valueAxis, y: categoryAxis } : { x: categoryAxis, y: valueAxis },
            plugins: {
                legend: {
                    display: multi, position: 'top', align: 'start',
                    labels: { color: color('ink-2'), usePointStyle: true, pointStyle: 'circle', boxWidth: 7, boxHeight: 7, padding: 14, font: { size: 11, weight: '600' } },
                },
                tooltip: {
                    backgroundColor: 'rgba(15, 23, 42, .94)', padding: 10, cornerRadius: 8, boxPadding: 4, usePointStyle: true,
                    titleFont: { size: 12, weight: '700' }, bodyFont: { size: 12 },
                    filter: (item) => Number(item.raw) !== 0 || !multi,
                    callbacks: {
                        label: (item) => ` ${multi ? item.dataset.label + ': ' : ''}${item.formattedValue}${unit}`,
                        footer: (items) => (stacked && items.length > 1 ? 'Total: ' + items.reduce((s, i) => s + Number(i.raw || 0), 0) + unit : ''),
                    },
                },
                rcEndLabels: { show: stacked || spec.labels.length <= 12, color: color('ink-2'), unit },
            },
        },
    });
    charts.set(el, chart);
}

function renderAll() {
    document.querySelectorAll('[data-report-chart]').forEach((el) => {
        charts.get(el)?.destroy();
        build(el);
    });
}

document.addEventListener('DOMContentLoaded', () => {
    if (!document.querySelector('[data-report-chart]')) return;
    const start = () => (window.Chart ? renderAll() : setTimeout(start, 120));
    start();
    // Ganti tema terang/gelap: warna dibaca ulang dari variabel CSS (perubahan kelas lain diabaikan)
    let dark = document.documentElement.classList.contains('dark');
    new MutationObserver(() => {
        const now = document.documentElement.classList.contains('dark');
        if (now !== dark) { dark = now; renderAll(); }
    }).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
});
