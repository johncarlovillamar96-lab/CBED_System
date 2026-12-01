(() => {
    const root = document.querySelector('.livestock-dashboard');
    if (!root) return;

    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;
    const integer = new Intl.NumberFormat('en-US');
    const liters = new Intl.NumberFormat('en-US', { maximumFractionDigits: 2 });
    const navy = '#002366';
    const muted = '#58657a';
    const grid = '#e1e7f0';

    if (!reducedMotion) {
        for (const counter of root.querySelectorAll('[data-count]')) {
            const target = Number(counter.dataset.count);
            const digits = Number(counter.dataset.decimals);
            const format = new Intl.NumberFormat('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits });
            const started = performance.now();
            function update(now) {
                const elapsed = Math.min(1, (now - started) / 560);
                counter.textContent = format.format(target * (1 - (1 - elapsed) ** 3));
                if (elapsed < 1) requestAnimationFrame(update);
            }
            requestAnimationFrame(update);
        }
    }

    if (typeof Chart === 'undefined') {
        root.classList.add('dash-charts-unavailable');
        root.querySelectorAll('.dash-chart-data').forEach(details => { details.open = true; });
        return;
    }

    const data = JSON.parse(document.getElementById('dashboard-chart-data').textContent);
    const font = "'Inter', system-ui, sans-serif";
    const tooltip = unit => ({
        displayColors: false,
        backgroundColor: '#14233f',
        padding: 10,
        callbacks: {
            label: ({ parsed, chart }) => {
                const value = typeof parsed === 'number' ? parsed : parsed[chart.options.indexAxis === 'y' ? 'x' : 'y'];
                return unit ? liters.format(value) + ' ' + unit : integer.format(value);
            },
        },
    });
    const categoryScale = { grid: { display: false }, border: { display: false }, ticks: { color: muted } };
    const valueScale = { beginAtZero: true, grid: { color: grid, drawTicks: false }, border: { display: false }, ticks: { color: muted, padding: 8 } };
    const countScale = { ...valueScale, ticks: { ...valueScale.ticks, precision: 0 } };

    function chart(id, type, labels, dataset, options = {}, plugins = []) {
        const canvas = document.getElementById(id);
        if (!canvas) return;
        return new Chart(canvas, {
            type,
            data: { labels, datasets: [dataset] },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: reducedMotion ? false : { duration: 520 },
                color: muted,
                font: { family: font },
                ...options,
                plugins: { legend: { display: false }, tooltip: tooltip(''), ...options.plugins },
            },
            plugins,
        });
    }

    chart('dashboard-milk-chart', 'line', data.months, {
        data: data.milk,
        borderColor: navy,
        backgroundColor: 'rgba(0, 35, 102, .12)',
        borderWidth: 2.5,
        fill: 'origin',
        tension: .34,
        pointRadius: 3,
        pointHoverRadius: 5,
        pointHitRadius: 12,
        pointBackgroundColor: navy,
        spanGaps: false,
    }, {
        interaction: { intersect: false, mode: 'nearest', axis: 'x' },
        scales: { x: categoryScale, y: valueScale },
        plugins: { tooltip: tooltip('L') },
    });

    chart('dashboard-pregnancy-chart', 'doughnut', Object.keys(data.pregnancy), {
        data: Object.values(data.pregnancy),
        backgroundColor: data.pregnancyColors,
        borderWidth: 0,
        hoverOffset: 4,
        spacing: 2,
    }, {
        cutout: '74%',
        layout: { padding: 5 },
        plugins: { tooltip: { ...tooltip(''), callbacks: {
            label: ({ parsed, dataset }) => {
                const total = dataset.data.reduce((sum, count) => sum + count, 0);
                return integer.format(parsed) + ' animals (' + (parsed / total * 100).toFixed(1) + '%)';
            },
        } } },
    });

    chart('dashboard-parity-chart', 'bar', Object.keys(data.parity), {
        data: Object.values(data.parity),
        backgroundColor: navy,
        borderRadius: 5,
        maxBarThickness: 42,
    }, { scales: { x: categoryScale, y: countScale } });

    for (const [sex, records] of Object.entries(data.classifications)) {
        const labels = records.map(record => record.classification);
        chart('dashboard-classification-' + sex + '-chart', 'bar', labels, {
            data: records.map(record => record.total),
            backgroundColor: navy,
            borderRadius: 5,
            maxBarThickness: 16,
        }, {
            indexAxis: 'y',
            layout: { padding: { right: 42 } },
            scales: {
                x: { ...countScale, display: false, grace: '4%' },
                y: { ...categoryScale, ticks: { color: muted, autoSkip: false, callback: index => {
                    const label = labels[index] || '';
                    const split = label.lastIndexOf(' ', 20);
                    return label.length > 20 && split > 0 ? [label.slice(0, split), label.slice(split + 1)] : label;
                } } },
            },
        }, [{
            id: 'dashboard-count-labels',
            afterDatasetsDraw(instance) {
                const { ctx } = instance;
                ctx.save();
                ctx.font = '800 12px ' + font;
                ctx.fillStyle = navy;
                ctx.textBaseline = 'middle';
                ctx.textAlign = 'left';
                instance.getDatasetMeta(0).data.forEach((bar, index) => {
                    ctx.fillText(integer.format(records[index].total), bar.x + 6, bar.y);
                });
                ctx.restore();
            },
        }]);
    }
})();
