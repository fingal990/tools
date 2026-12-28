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
}
