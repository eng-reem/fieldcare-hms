// Waits for the page font, so labels are measured correctly.
// Single-series bars: one colour, value at the end of each bar, mirrored for Arabic.
document.fonts.load('12px Kufi', 'Aب').finally(() => {
    const rtl = document.documentElement.dir === 'rtl';
    const css = getComputedStyle(document.documentElement);
    const ink = css.getPropertyValue('--ink').trim(), muted = css.getPropertyValue('--muted').trim();
    const bar = css.getPropertyValue('--chart').trim(), line = css.getPropertyValue('--line').trim();
    const number = new Intl.NumberFormat('en');
    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    Chart.defaults.font.size = 12;
    Chart.defaults.color = muted;
    Chart.defaults.animation = matchMedia('(prefers-reduced-motion: reduce)').matches ? false : { duration: 350 };

    const values = {
        id: 'values',
        afterDatasetsDraw(chart) {
            const { ctx, data } = chart;
            if (chart.options.indexAxis !== 'y') return;
            ctx.save();
            ctx.fillStyle = ink;
            ctx.textBaseline = 'middle';
            ctx.textAlign = rtl ? 'right' : 'left';
            ctx.font = `600 12px ${Chart.defaults.font.family}`;
            chart.getDatasetMeta(0).data.forEach((el, i) => ctx.fillText(number.format(data.datasets[0].data[i]), el.x + (rtl ? -6 : 6), el.y));
            ctx.restore();
        },
    };

    const wrap = (text) => {
        if (text.length <= 28) return text;
        const cut = text.lastIndexOf(' ', 28);
        const rest = text.slice(cut + 1);
        return [text.slice(0, cut), rest.length > 30 ? rest.slice(0, 29) + '…' : rest];
    };

    document.querySelectorAll('canvas[data-chart]').forEach((canvas) => {
        const rows = JSON.parse(canvas.dataset.rows);
        const horizontal = canvas.dataset.chart === 'bars';
        const max = Math.max(...rows.map((r) => r[1]));
        const category = { grid: { display: false }, border: { color: line }, ticks: { color: ink, autoSkip: !horizontal, maxRotation: 0 } };
        if (horizontal) category.ticks.callback = function (v) { return wrap(this.getLabelForValue(v)); };
        const amount = { beginAtZero: true, display: !horizontal, suggestedMax: horizontal ? max * 1.15 : undefined, grid: { color: line }, border: { display: false }, ticks: { precision: 0, maxTicksLimit: 5 } };
        new Chart(canvas, {
            type: 'bar',
            data: { labels: rows.map((r) => r[0]), datasets: [{ label: canvas.dataset.label, data: rows.map((r) => r[1]), backgroundColor: bar, borderRadius: 4, maxBarThickness: horizontal ? 16 : 28 }] },
            options: {
                indexAxis: horizontal ? 'y' : 'x',
                maintainAspectRatio: false,
                interaction: { mode: 'index', axis: horizontal ? 'y' : 'x', intersect: false },
                scales: horizontal
                    ? { x: { ...amount, reverse: rtl }, y: { ...category, position: rtl ? 'right' : 'left' } }
                    : { x: { ...category, reverse: rtl }, y: { ...amount, position: rtl ? 'right' : 'left' } },
                plugins: { legend: { display: false }, tooltip: { rtl, textDirection: rtl ? 'rtl' : 'ltr', displayColors: false } },
            },
            plugins: [values],
        });
    });
});
