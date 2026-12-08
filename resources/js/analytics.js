/**
 * Analytics charts. Loaded only on the admin analytics pages.
 *
 * Markup: <canvas data-chart='{"type":"line","labels":[...],"series":[{"name":"...","data":[...]}],"money":"$"}'>
 * Colours follow a validated categorical order (blue, orange); each chart has a data table next to it.
 */
import {
    Chart, LineController, BarController, LineElement, BarElement, PointElement,
    CategoryScale, LinearScale, Tooltip, Legend, Filler,
} from 'chart.js';

Chart.register(LineController, BarController, LineElement, BarElement, PointElement, CategoryScale, LinearScale, Tooltip, Legend, Filler);

const SERIES = ['#257de0', '#f47230'];
const TEXT = '#6b7280';
const GRID = '#eef0f3';

Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
Chart.defaults.font.size = 12;
Chart.defaults.color = TEXT;

function format(value, money) {
    const n = Number(value) || 0;
    if (money) {
        return money + n.toLocaleString(undefined, { minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 });
    }
    return n.toLocaleString();
}

function build(canvas) {
    let cfg;
    try {
        cfg = JSON.parse(canvas.dataset.chart);
    } catch (e) {
        return;
    }

    const isBar = cfg.type === 'bar';
    const multi = cfg.series.length > 1;

    const datasets = cfg.series.map((s, i) => {
        const color = SERIES[i % SERIES.length];
        return isBar
            ? {
                label: s.name, data: s.data, backgroundColor: color,
                borderRadius: { topLeft: 4, topRight: 4 }, borderSkipped: 'bottom',
                maxBarThickness: 36, categoryPercentage: 0.8, barPercentage: 0.9,
                borderColor: '#ffffff', borderWidth: { top: 0, left: 1, right: 1, bottom: 0 },
            }
            : {
                label: s.name, data: s.data, borderColor: color, backgroundColor: color,
                borderWidth: 2, cubicInterpolationMode: 'monotone', fill: false,
                pointRadius: s.data.length <= 14 ? 3 : 0, pointHoverRadius: 5,
                pointBorderColor: '#ffffff', pointBorderWidth: 2, pointHitRadius: 12,
            };
    });

    new Chart(canvas, {
        type: isBar ? 'bar' : 'line',
        data: { labels: cfg.labels, datasets },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: multi
                    ? { display: true, position: 'top', align: 'end', labels: { usePointStyle: true, pointStyle: 'circle', boxWidth: 8, boxHeight: 8, color: '#374151' } }
                    : { display: false },
                tooltip: {
                    backgroundColor: '#111827', padding: 10, cornerRadius: 6, boxPadding: 4,
                    callbacks: { label: (ctx) => ` ${ctx.dataset.label}: ${format(ctx.parsed.y, cfg.money)}` },
                },
            },
            scales: {
                x: {
                    grid: { display: false },
                    border: { color: '#d1d5db' },
                    ticks: { maxRotation: 0, autoSkip: true, autoSkipPadding: 16 },
                },
                y: {
                    beginAtZero: true,
                    grid: { color: GRID },
                    border: { display: false },
                    ticks: {
                        precision: cfg.money ? undefined : 0,
                        maxTicksLimit: 6,
                        callback: (v) => format(v, cfg.money),
                    },
                },
            },
        },
    });
}

document.querySelectorAll('canvas[data-chart]').forEach(build);
