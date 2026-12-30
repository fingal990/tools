/* 仪表盘折线图（Chart.js，按需加载）。<canvas x-data="adminLineChart({ labels, values, label })"> */
export default function (Alpine) {
    Alpine.data('adminLineChart', ({ labels = [], values = [], label = '', prefix = '' }) => {
        let chart = null;

        return {
            async init() {
                const { Chart, LineController, LineElement, PointElement, LinearScale, CategoryScale, Filler, Tooltip } = await import('chart.js');
                Chart.register(LineController, LineElement, PointElement, LinearScale, CategoryScale, Filler, Tooltip);

                const ctx = this.$el.getContext('2d');
                const gradient = ctx.createLinearGradient(0, 0, 0, this.$el.clientHeight || 240);
                gradient.addColorStop(0, 'rgba(14, 165, 233, 0.28)');
                gradient.addColorStop(1, 'rgba(14, 165, 233, 0)');

                chart = new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels,
                        datasets: [{
                            label,
                            data: values,
                            borderColor: '#0284c7',
                            backgroundColor: gradient,
                            fill: true,
                            tension: 0.35,
                            borderWidth: 2,
                            pointRadius: 0,
                            pointHoverRadius: 4,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { intersect: false, mode: 'index' },
                        plugins: {
                            tooltip: { callbacks: { label: (item) => ` ${prefix}${Number(item.raw).toFixed(2)}` } },
                        },
                        scales: {
                            x: { grid: { display: false }, ticks: { maxTicksLimit: 8, color: '#94a3b8', font: { size: 11 } } },
                            y: { beginAtZero: true, suggestedMax: 100, grid: { color: '#f1f5f9' }, ticks: { color: '#94a3b8', font: { size: 11 }, callback: (v) => `${prefix}${v}` } },
                        },
                    },
                });
            },

            destroy() {
                chart && chart.destroy();
            },
        };
    });

    /*
     * 访问统计的图表：多条折线、柱状或环形，数值是整数（次数、人数）。
     * <canvas x-data="adminChart({ type: 'line', labels, datasets: [{ label, data, color, fill, hidden }] })">
     */
    Alpine.data('adminChart', ({ type = 'line', labels = [], datasets = [] }) => {
        let chart = null;
        const palette = ['#0ea5e9', '#6366f1', '#10b981', '#f59e0b', '#f43f5e', '#8b5cf6', '#14b8a6', '#94a3b8'];
        const integer = (value) => Number(value).toLocaleString('zh-CN', { maximumFractionDigits: 0 });

        return {
            async init() {
                const {
                    Chart, LineController, BarController, DoughnutController, LineElement, BarElement, ArcElement, PointElement,
                    LinearScale, CategoryScale, Filler, Tooltip, Legend,
                } = await import('chart.js');
                Chart.register(LineController, BarController, DoughnutController, LineElement, BarElement, ArcElement, PointElement, LinearScale, CategoryScale, Filler, Tooltip, Legend);

                const round = type === 'doughnut';
                const ctx = this.$el.getContext('2d');
                const fade = (hex) => {
                    const gradient = ctx.createLinearGradient(0, 0, 0, this.$el.clientHeight || 260);
                    gradient.addColorStop(0, `${hex}40`);
                    gradient.addColorStop(1, `${hex}00`);
                    return gradient;
                };

                chart = new Chart(ctx, {
                    type,
                    data: {
                        labels,
                        datasets: datasets.map((set, i) => {
                            const color = set.color || palette[i % palette.length];
                            if (round) {
                                return { label: set.label, data: set.data, backgroundColor: set.data.map((_, j) => palette[j % palette.length]), borderWidth: 2, borderColor: '#fff' };
                            }
                            return {
                                label: set.label,
                                data: set.data,
                                hidden: !!set.hidden,
                                borderColor: color,
                                backgroundColor: type === 'bar' ? color : (set.fill ? fade(color) : color),
                                fill: type === 'line' && !!set.fill,
                                tension: 0.3,
                                // 曲线不越过数据点（计数不会出现负值或假的低谷）
                                cubicInterpolationMode: 'monotone',
                                borderWidth: 2,
                                borderRadius: type === 'bar' ? 4 : 0,
                                maxBarThickness: 28,
                                pointRadius: labels.length > 45 ? 0 : 2.5,
                                pointHoverRadius: 4,
                            };
                        }),
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: round ? '62%' : undefined,
                        interaction: round ? undefined : { intersect: false, mode: 'index' },
                        plugins: {
                            legend: {
                                display: round || datasets.length > 1,
                                position: round ? 'right' : 'top',
                                align: round ? 'center' : 'end',
                                labels: { boxWidth: 10, boxHeight: 10, usePointStyle: true, color: '#475569', font: { size: 11, weight: 600 } },
                            },
                            tooltip: { callbacks: { label: (item) => ` ${item.dataset.label && !round ? `${item.dataset.label}：` : `${item.label}：`}${integer(item.raw)}` } },
                        },
                        scales: round ? {} : {
                            x: { grid: { display: false }, ticks: { maxTicksLimit: 12, color: '#94a3b8', font: { size: 11 } } },
                            y: { beginAtZero: true, suggestedMax: 5, grid: { color: '#f1f5f9' }, ticks: { precision: 0, color: '#94a3b8', font: { size: 11 }, callback: (v) => integer(v) } },
                        },
                    },
                });
            },
            destroy() {
                chart && chart.destroy();
            },
        };
    });
}
