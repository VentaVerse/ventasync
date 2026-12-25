/*
 * Charts: each figure[data-chart] holds its numbers as JSON in script[data-chart-data]:
 * { labels: [...], series: [{ label, values }], prefix, suffix, decimals }. Every chart is a bar
 * chart; two or three series stand side by side in each label's group. A horizontal chart
 * (chart--horizontal) is one series drawn as a row per label without uPlot.
 * uPlot arrives as its own chunk, only on a page that has a chart. Colors and type are read
 * from the kit tokens, so a chart follows the theme and the app's accent. The table in the
 * figure carries the same numbers for screen readers and for a browser without this script.
 */

function readData(figure) {
    var node = figure.querySelector('script[data-chart-data]');
    if (!node) return null;
    try {
        var data = JSON.parse(node.textContent || 'null');
        if (!data || !Array.isArray(data.labels) || !Array.isArray(data.series) || !data.labels.length) return null;
        return data;
    } catch (e) {
        return null;
    }
}

function token(el, name, fallback) {
    var value = getComputedStyle(el).getPropertyValue(name).trim();
    return value || fallback;
}

function formatter(data) {
    var decimals = Number.isInteger(data.decimals) ? data.decimals : 0;
    var number = new Intl.NumberFormat(undefined, { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
    var prefix = typeof data.prefix === 'string' ? data.prefix : '';
    var suffix = typeof data.suffix === 'string' ? data.suffix : '';
    return function (value) {
        if (value === null || value === undefined || !isFinite(value)) return '';
        return prefix + number.format(value) + suffix;
    };
}

function compact(value) {
    var abs = Math.abs(value);
    if (abs >= 1e9) return (value / 1e9).toFixed(abs >= 1e10 ? 0 : 1).replace(/\.0$/, '') + 'B';
    if (abs >= 1e6) return (value / 1e6).toFixed(abs >= 1e7 ? 0 : 1).replace(/\.0$/, '') + 'M';
    if (abs >= 1e3) return (value / 1e3).toFixed(abs >= 1e4 ? 0 : 1).replace(/\.0$/, '') + 'k';
    return String(Math.round(value * 100) / 100);
}

/**
 * Where each series' bar sits in a label's group, in x units (one label is one unit): the bar's
 * width and each series' left edge from the label's center. A bar is at most maxPx wide.
 */
export function barSlots(count, unitPx, maxPx) {
    var n = Math.max(1, count | 0);
    var group = n === 1 ? 0.6 : Math.min(0.84, 0.36 * n);
    var slot = group / n;
    if (unitPx > 0 && maxPx > 0) slot = Math.min(slot, maxPx / unitPx);
    var size = n === 1 ? slot : slot * 0.88;
    var starts = [];
    for (var i = 0; i < n; i++) starts.push(-(n * slot) / 2 + i * slot + (slot - size) / 2);
    return { size: size, starts: starts };
}

function draw(uPlot, figure, data) {
    var host = figure.querySelector('[data-chart-plot]');
    var readout = figure.querySelector('[data-chart-readout]');
    if (!host) return null;

    var format = formatter(data);
    var ink3 = token(figure, '--ink-3', '#5A6781');
    var line = token(figure, '--line', '#E4E9F1');
    var surface = token(figure, '--surface', '#FFFFFF');
    var mono = token(figure, '--font-mono', 'monospace');
    var size = token(figure, '--text-caption', '12px');
    var colors = [token(figure, '--chart-1', ink3), token(figure, '--chart-2', ink3), token(figure, '--chart-3', ink3)];
    var height = parseInt(host.getAttribute('data-height'), 10) || 240;
    var xs = data.labels.map(function (_, i) { return i; });
    var count = data.series.length;

    function slots(u) { return barSlots(count, u.valToPos(1, 'x') - u.valToPos(0, 'x'), 48); }

    var series = [{}];
    data.series.forEach(function (one, i) {
        var color = colors[i % colors.length];
        series.push({
            label: String(one.label || ''), stroke: color, fill: color, width: 0, points: { show: false },
            paths: uPlot.paths.bars({ disp: {
                x0: { unit: 1, values: function (u) { var at = slots(u).starts[i]; return xs.map(function (x) { return x + at; }); } },
                size: { unit: 1, values: function (u) { return [slots(u).size]; } },
            } }),
        });
    });

    var axisFont = '400 ' + size + ' ' + mono;
    var options = {
        width: Math.max(host.clientWidth, 120),
        height: height,
        legend: { show: false },
        padding: [8, 24, 0, 0],
        cursor: {
            y: false,
            points: { size: 8, width: 2, fill: surface },
            drag: { x: false, y: false },
        },
        scales: {
            x: { time: false, range: function (u, min, max) { return [min - 0.5, max + 0.5]; } },
            y: { range: function (u, min, max) { return [Math.min(0, min), max > 0 ? max * 1.08 : 1]; } },
        },
        axes: [
            {
                stroke: ink3, font: axisFont, size: 32, gap: 6,
                grid: { show: false }, ticks: { show: false },
                splits: function (u) {
                    var step = Math.max(1, Math.ceil(xs.length / Math.max(2, Math.floor(u.width / 72))));
                    return xs.filter(function (x) { return x % step === 0; });
                },
                values: function (u, splits) { return splits.map(function (x) { return data.labels[x] === undefined ? '' : String(data.labels[x]); }); },
            },
            {
                stroke: ink3, font: axisFont, size: 52, gap: 8,
                grid: { stroke: line, width: 1 }, ticks: { show: false },
                values: function (u, splits) { return splits.map(compact); },
            },
        ],
        series: series,
        hooks: {
            setCursor: [function (u) {
                if (!readout) return;
                var i = u.cursor.idx;
                if (i === null || i === undefined) { readout.hidden = true; return; }
                var parts = [String(data.labels[i])];
                data.series.forEach(function (one) { parts.push(String(one.label || '') + ' ' + format(one.values[i])); });
                readout.textContent = parts.join('  ·  ');
                readout.hidden = false;
            }],
        },
    };

    var values = [xs].concat(data.series.map(function (one) {
        return data.labels.map(function (_, i) { var v = one.values[i]; return typeof v === 'number' && isFinite(v) ? v : null; });
    }));

    host.textContent = '';
    return new uPlot(options, values, host);
}

function drawRows(figure, data) {
    var host = figure.querySelector('[data-chart-plot]');
    if (!host) return false;
    var format = formatter(data);
    var values = data.labels.map(function (_, i) {
        var v = (data.series[0] || { values: [] }).values[i];
        return typeof v === 'number' && isFinite(v) ? v : null;
    });
    var top = Math.max.apply(null, [0].concat(values.map(function (v) { return v || 0; })));
    var fills = [];

    host.textContent = '';
    data.labels.forEach(function (label, i) {
        var row = document.createElement('div');
        row.className = 'chart__row';
        var name = document.createElement('span');
        name.className = 'chart__name';
        name.textContent = String(label);
        var track = document.createElement('span');
        track.className = 'chart__track';
        var fill = document.createElement('span');
        fill.className = 'chart__fill';
        track.appendChild(fill);
        var num = document.createElement('span');
        num.className = 'chart__num mono';
        num.textContent = format(values[i]);
        row.append(name, track, num);
        host.appendChild(row);
        fills.push([fill, top > 0 && values[i] > 0 ? (values[i] / top) * 100 : 0]);
    });

    requestAnimationFrame(function () {
        fills.forEach(function (one) { one[0].style.width = one[1].toFixed(2) + '%'; });
    });
    return true;
}

export function mountCharts(scope) {
    var figures = Array.prototype.slice.call((scope || document).querySelectorAll('figure[data-chart]'))
        .filter(function (figure) { return readData(figure) !== null; });

    figures = figures.filter(function (figure) {
        if (!figure.classList.contains('chart--horizontal')) return true;
        if (drawRows(figure, readData(figure))) figure.classList.add('is-drawn');
        return false;
    });
    if (!figures.length) return;

    import('uplot').then(function (module) {
        var uPlot = module.default;
        figures.forEach(function (figure) {
            var data = readData(figure);
            var plot = draw(uPlot, figure, data);
            if (!plot) return;
            figure.classList.add('is-drawn');
            var host = figure.querySelector('[data-chart-plot]');

            if (window.ResizeObserver) {
                new ResizeObserver(function () {
                    if (plot && host.clientWidth > 0) plot.setSize({ width: host.clientWidth, height: plot.height });
                }).observe(host);
            }
            document.addEventListener('ui:theme', function () {
                if (plot) plot.destroy();
                plot = draw(uPlot, figure, data);
            });
            figure.addEventListener('mouseleave', function () {
                var readout = figure.querySelector('[data-chart-readout]');
                if (readout) readout.hidden = true;
            });
        });
    }).catch(function () { /* the table in the figure still carries the numbers */ });
}
