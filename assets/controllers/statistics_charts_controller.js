import { Controller } from '@hotwired/stimulus';
import Chart from 'chart.js/auto';

/*
 * Graphiques de la page Statistiques (scripts de statistics-page.blade.php), redessinés quand le thème change.
 */
export default class extends Controller {
    static targets = ['backups', 'successRate', 'sizes', 'completion', 'api', 'apiMethod'];
    static values = { backups: Object, successRate: Object, sizes: Object, completion: Object, api: Object, labels: Object };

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
        const labels = this.labelsValue;
        const teal = { borderColor: 'rgb(75, 192, 192)', backgroundColor: 'rgba(75, 192, 192, 0.5)' };
        const axisTitle = (text) => ({ display: true, text, color: textColor });
        const options = (title, scales) => ({
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'top', labels: { color: textColor } },
                title: { display: true, text: title, color: textColor },
            },
            scales,
        });
        const add = (target, config) => this.charts.push(new Chart(target, config));

        add(this.backupsTarget, {
            type: 'bar',
            data: {
                labels: this.backupsValue.labels,
                datasets: [
                    {
                        label: labels.files,
                        data: this.backupsValue.files,
                        backgroundColor: isDarkMode ? 'rgba(75, 85, 99, 0.8)' : 'rgba(250, 245, 255, 0.8)',
                        borderColor: isDarkMode ? 'rgb(156, 163, 175)' : 'rgb(192, 180, 204)',
                        borderWidth: 1,
                    },
                    {
                        label: labels.database,
                        data: this.backupsValue.database,
                        backgroundColor: isDarkMode ? 'rgba(55, 65, 81, 0.8)' : 'rgba(237, 254, 255, 0.8)',
                        borderColor: isDarkMode ? 'rgb(107, 114, 128)' : 'rgb(189, 220, 223)',
                        borderWidth: 1,
                    },
                ],
            },
            options: options(labels.backupsTitle, {
                x: { stacked: true, ticks: { color: textColor } },
                y: { stacked: true, ticks: { color: textColor, stepSize: 1, precision: 0 }, beginAtZero: true },
            }),
        });

        add(this.successRateTarget, {
            type: 'line',
            data: {
                labels: this.successRateValue.labels,
                datasets: [{ label: labels.successRate, data: this.successRateValue.data, ...teal, tension: 0.1 }],
            },
            options: options(labels.successRateTitle, {
                x: { ticks: { color: textColor } },
                y: { ticks: { color: textColor }, beginAtZero: true, max: 100 },
            }),
        });

        add(this.sizesTarget, {
            type: 'bar',
            data: {
                labels: this.sizesValue.labels,
                datasets: [{
                    label: labels.averageSize,
                    data: this.sizesValue.data,
                    backgroundColor: ['rgba(255, 99, 132, 0.8)', 'rgba(54, 162, 235, 0.8)', 'rgba(255, 206, 86, 0.8)', 'rgba(75, 192, 192, 0.8)', 'rgba(153, 102, 255, 0.8)'],
                    borderColor: ['rgb(255, 99, 132)', 'rgb(54, 162, 235)', 'rgb(255, 206, 86)', 'rgb(75, 192, 192)', 'rgb(153, 102, 255)'],
                    borderWidth: 1,
                }],
            },
            options: options(labels.averageSizeTitle, {
                x: { ticks: { color: textColor } },
                y: { ticks: { color: textColor }, beginAtZero: true, title: axisTitle('Size (MB)') },
            }),
        });

        add(this.completionTarget, {
            type: 'line',
            data: {
                labels: this.completionValue.labels,
                datasets: [{ label: labels.completion, data: this.completionValue.data, ...teal, tension: 0.1 }],
            },
            options: options(labels.completionTitle, {
                x: { ticks: { color: textColor }, title: axisTitle('Date') },
                y: { ticks: { color: textColor }, beginAtZero: true, title: axisTitle('Time (minutes)') },
            }),
        });

        add(this.apiTarget, {
            type: 'bar',
            data: {
                labels: this.apiValue.labels,
                datasets: [{ label: labels.apiCalls, data: this.apiValue.total, backgroundColor: teal.backgroundColor, borderColor: teal.borderColor, borderWidth: 1 }],
            },
            options: options(labels.apiTitle, {
                x: { ticks: { color: textColor }, title: axisTitle('Date') },
                y: { ticks: { color: textColor }, beginAtZero: true, title: axisTitle('Number of API Calls') },
            }),
        });

        add(this.apiMethodTarget, {
            type: 'bar',
            data: { labels: this.apiValue.labels, datasets: this.apiValue.methods },
            options: options(labels.apiMethodTitle, {
                x: { stacked: true, ticks: { color: textColor }, title: axisTitle('Date') },
                y: { stacked: true, ticks: { color: textColor }, beginAtZero: true, title: axisTitle('Number of API Calls') },
            }),
        });
    }
}
