(() => {
    function render(container) {
        const plot = container.querySelector('.module-chart-plot');
        const canvas = plot.querySelector('canvas');
        const details = container.querySelector('details');
        const rows = [...details.querySelectorAll('[data-value]')];
        const existing = window.Chart?.getChart(canvas);
        existing?.destroy();
        details.hidden = !rows.length;
        container.querySelector('.module-chart-empty').hidden = !!rows.length;
        plot.hidden = !rows.length || !window.Chart;
        if (plot.hidden) return;

        const line = container.dataset.type === 'line';
        const circle = container.dataset.type === 'doughnut' || container.dataset.type === 'pie';
        const navy = container.hasAttribute('data-chart-navy');
        const color = navy ? '#002366' : (line ? '#059669' : '#2563eb');
        new Chart(canvas, {
            type: container.dataset.type,
            data: {
                labels: rows.map(row => row.previousElementSibling.textContent),
                datasets: [{
                    label: container.dataset.unit,
                    data: rows.map(row => Number(row.dataset.value)),
                    backgroundColor: circle ? ['#002366', '#F5B800', '#7d8aa1'] : (line ? (navy ? '#dbeafe' : '#d1fae5') : color),
                    borderColor: circle ? '#ffffff' : color,
                    borderWidth: circle ? 2 : 1,
                    borderRadius: 4,
                    maxBarThickness: 8,
                    fill: line,
                    pointRadius: rows.length > 36 ? 0 : 3,
                    pointHitRadius: 8,
                    tension: 0.2,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                indexAxis: line ? 'x' : 'y',
                interaction: {mode: 'index', intersect: false},
                plugins: {legend: {display: circle, position: 'bottom'}},
                scales: circle ? {} : line ? {
                    x: {ticks: {maxTicksLimit: 12}, grid: {display: false}},
                    y: {beginAtZero: true, title: {display: true, text: container.dataset.unit}},
                } : {
                    x: {beginAtZero: true, title: {display: true, text: container.dataset.unit}},
                    y: {ticks: {maxTicksLimit: 8}, grid: {display: false}},
                },
                animation: !matchMedia('(prefers-reduced-motion: reduce)').matches,
            },
        });
    }

    document.querySelectorAll('[data-module-chart]').forEach(render);
    document.addEventListener('module-chart-update', event => {
        const container = event.target;
        if (!container.matches('[data-module-chart]')) return;
        const format = new Intl.NumberFormat(undefined, {maximumFractionDigits: 2});
        const rows = event.detail.points.map(([label, value]) => {
            const row = document.createElement('div');
            const term = document.createElement('dt');
            const amount = document.createElement('dd');
            term.textContent = label;
            amount.dataset.value = value;
            amount.textContent = format.format(value) + ' ' + container.dataset.unit;
            row.append(term, amount);
            return row;
        });
        container.querySelector('dl').replaceChildren(...rows);
        render(container);
    });
})();
