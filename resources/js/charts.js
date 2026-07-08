// GESBUDEP — Moteur de graphiques (Chart.js) exposé comme composant Alpine `chart`.
// Usage : voir resources/views/components/chart.blade.php (<x-chart>).
//
// La palette est lue depuis les tokens CSS (--color-chart-1..8) afin de rester
// synchronisée avec le design system. Respecte prefers-reduced-motion.

import {
    Chart,
    ArcElement,
    LineElement,
    BarElement,
    PointElement,
    BarController,
    DoughnutController,
    LineController,
    CategoryScale,
    LinearScale,
    Tooltip,
    Legend,
    Filler,
} from 'chart.js';

Chart.register(
    ArcElement,
    LineElement,
    BarElement,
    PointElement,
    BarController,
    DoughnutController,
    LineController,
    CategoryScale,
    LinearScale,
    Tooltip,
    Legend,
    Filler,
);

function cssVar(name, fallback) {
    const v = getComputedStyle(document.documentElement).getPropertyValue(name);
    return (v && v.trim()) || fallback;
}

export function chartPalette() {
    return [
        cssVar('--color-chart-1', '#1d4ed8'),
        cssVar('--color-chart-2', '#16a34a'),
        cssVar('--color-chart-3', '#f59e0b'),
        cssVar('--color-chart-4', '#7c3aed'),
        cssVar('--color-chart-5', '#0d9488'),
        cssVar('--color-chart-6', '#ec4899'),
        cssVar('--color-chart-7', '#06b6d4'),
        cssVar('--color-chart-8', '#facc15'),
    ];
}

const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// Applique la palette du DS aux jeux de données qui n'ont pas de couleur explicite.
function decorate(config) {
    const palette = chartPalette();
    const type = config.type;

    Chart.defaults.font.family = "'Inter', ui-sans-serif, system-ui, sans-serif";
    Chart.defaults.color = '#64748b';

    (config.data?.datasets || []).forEach((ds, i) => {
        if (type === 'doughnut' || type === 'pie') {
            if (!ds.backgroundColor) {
                ds.backgroundColor = (config.data.labels || []).map((_, j) => palette[j % palette.length]);
            }
            ds.borderWidth ??= 2;
            ds.borderColor ??= '#ffffff';
        } else if (type === 'line') {
            const c = ds.borderColor || palette[i % palette.length];
            ds.borderColor = c;
            ds.backgroundColor ??= ds.fill ? c + '22' : c;
            ds.tension ??= 0.35;
            ds.pointRadius ??= 2;
            ds.borderWidth ??= 2;
        } else {
            ds.backgroundColor ??= ds.__mono ? palette[0] : palette[i % palette.length];
            ds.borderRadius ??= 4;
            ds.maxBarThickness ??= 40;
        }
    });

    config.options = {
        responsive: true,
        maintainAspectRatio: false,
        animation: reduceMotion ? false : config.options?.animation,
        plugins: {
            legend: {
                display: type === 'doughnut' || type === 'pie' || (config.data?.datasets?.length || 0) > 1,
                position: type === 'doughnut' || type === 'pie' ? 'right' : 'bottom',
                labels: { usePointStyle: true, boxWidth: 8, padding: 16 },
            },
            tooltip: {
                backgroundColor: '#0f172a',
                padding: 10,
                cornerRadius: 8,
                titleFont: { weight: '600' },
            },
            ...(config.options?.plugins || {}),
        },
        scales:
            type === 'doughnut' || type === 'pie'
                ? {}
                : {
                      x: { grid: { display: false }, ticks: { font: { size: 11 } } },
                      y: {
                          grid: { color: '#e2e8f0' },
                          border: { display: false },
                          ticks: { font: { size: 11 } },
                      },
                      ...(config.options?.scales || {}),
                  },
        ...config.options,
    };

    return config;
}

export function registerCharts() {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('chart', (raw) => ({
            instance: null,
            init() {
                const config = decorate(JSON.parse(JSON.stringify(raw)));
                this.instance = new Chart(this.$refs.canvas, config);

                // Redessine après une mise à jour du DOM par Livewire.
                this.$el.addEventListener('chart:update', (e) => {
                    if (!this.instance) return;
                    this.instance.data = e.detail.data ?? this.instance.data;
                    this.instance.update();
                });
            },
            destroy() {
                this.instance?.destroy();
            },
        }));
    });
}
