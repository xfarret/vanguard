import { Controller } from '@hotwired/stimulus';
import Chart from 'chart.js/auto';

/*
 * Graphiques du tableau de bord (script de dashboard.blade.php), redessinés quand le thème change.
 */
export default class extends Controller {
    static targets = ['successRate', 'monthly', 'types', 'sizes'];
    static values = { successRate: Object, monthly: Object, types: Object, sizes: Object, labels: Object };

    connect() {
        this.charts = [];
        this.redraw = () => this.draw();
        window.addEventListener('themeChanged', this.redraw);
        this.draw();
    }

    disconnect() {
        window.removeEventListener('themeChanged', this.redraw);
        this.destroy();
    }

    destroy() {
        this.charts.forEach((chart) => chart.destroy());
        this.charts = [];
    }

    draw() {
        this.destroy();
        const isDarkMode = document.documentElement.classList.contains('dark');
        const textColor = isDarkMode ? 'rgb(229, 231, 235)' : 'rgb(17, 24, 39)';
        const backgroundColor = isDarkMode ? 'rgba(229, 231, 235, 0.24)' : 'rgba(17, 24, 39, 0.24)';
        const integerAxis = { ticks: { color: textColor, stepSize: 1, precision: 0 }, beginAtZero: true };
        const labels = this.labelsValue;

        if (this.hasSuccessRateTarget) {
            this.charts.push(new Chart(this.successRateTarget, {
                type: 'line',
                data: {
                    labels: this.successRateValue.labels,
                    datasets: [{
                        label: labels.successRate,
                        data: this.successRateValue.data,
                        borderColor: '#10b981',
                        backgroundColor: 'rgba(16, 185, 129, 0.2)',
                        borderWidth: 2,
                        tension: 0.2,
                        fill: true,
                        pointBackgroundColor: '#10b981',
                        pointRadius: 4,
                        pointHoverRadius: 6,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        tooltip: { callbacks: { label: (context) => `${context.dataset.label}: ${context.raw}%` } },
                        legend: { display: false },
                    },
                    scales: {
                        x: { ticks: { color: textColor } },
                        y: { min: 0, max: 100, ticks: { color: textColor, callback: (value) => value + '%' } },
                    },
                },
            }));
        }

        if (this.hasMonthlyTarget) {
            this.charts.push(new Chart(this.monthlyTarget, {
                type: 'line',
                data: {
                    labels: Object.keys(this.monthlyValue),
                    datasets: [{ label: labels.backupTasks, data: Object.values(this.monthlyValue), borderColor: textColor, backgroundColor, tension: 0.2 }],
                },
                options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { ticks: { color: textColor } }, y: integerAxis } },
            }));
        }

        if (this.hasTypesTarget) {
            this.charts.push(new Chart(this.typesTarget, {
                type: 'bar',
                data: {
                    labels: Object.keys(this.typesValue).map((label) => label.charAt(0).toUpperCase() + label.slice(1)),
                    datasets: [{
                        label: labels.type,
                        data: Object.values(this.typesValue),
                        backgroundColor: isDarkMode ? ['rgba(147, 197, 253, 0.7)', 'rgba(167, 139, 250, 0.7)'] : ['rgb(237,254,255)', 'rgb(250,245,255)'],
                        borderColor: isDarkMode ? ['rgb(147, 197, 253)', 'rgb(167, 139, 250)'] : ['rgb(189,220,223)', 'rgb(192,180,204)'],
                        borderWidth: 0.8,
                    }],
                },
                options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { ticks: { color: textColor } }, y: integerAxis } },
            }));
        }

        if (this.hasSizesTarget) {
            const sizes = this.sizesValue;
            this.charts.push(new Chart(this.sizesTarget, {
                type: 'radar',
                data: {
                    labels: sizes.labels,
                    datasets: sizes.datasets.map((dataset) => ({ ...dataset, borderColor: textColor, pointBackgroundColor: textColor })),
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        r: {
                            angleLines: { color: backgroundColor },
                            grid: { color: backgroundColor },
                            pointLabels: { color: textColor, font: { size: 10 } },
                            ticks: { color: textColor, backdropColor: isDarkMode ? 'rgb(17, 24, 39)' : 'rgb(255, 255, 255)', showLabelBackdrop: false, display: false },
                        },
                    },
                    plugins: {
                        tooltip: { callbacks: { label: (context) => `${context.dataset.label}: ${sizes.formatted[context.dataIndex]}` } },
                        legend: { display: false },
                    },
                },
            }));
        }
    }
}
