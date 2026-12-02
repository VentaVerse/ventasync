// The dashboard's sales period picker, over the kit's charts. The picker is real links carrying
// ?range=; with script a click fetches that period from the same address as JSON and redraws the
// sales charts and the orders by store sheet in place. Money arrives formatted by the server.
import { mountCharts } from '../ui/chart.js';

function el(tag, text, className) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
}

function rebuild(figure, labels, series, caption) {
    if (!figure || !figure.hasAttribute('data-chart') || !labels.length) return null;

    const data = JSON.parse(figure.querySelector('script[data-chart-data]').textContent);
    const fresh = figure.cloneNode(true);
    const decimals = Number.isInteger(data.decimals) ? data.decimals : 0;
    const number = new Intl.NumberFormat(undefined, { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
    const show = (v) => (v === null || v === undefined ? '' : (data.prefix || '') + number.format(v) + (data.suffix || ''));

    fresh.classList.remove('is-drawn');
    fresh.querySelector('[data-chart-plot]').textContent = '';
    const readout = fresh.querySelector('[data-chart-readout]');
    if (readout) readout.hidden = true;

    data.labels = labels;
    data.series = series;
    fresh.querySelector('script[data-chart-data]').textContent = JSON.stringify(data);

    const table = fresh.querySelector('.chart__table table');
    if (table) {
        table.querySelector('caption').textContent = caption;
        const body = table.querySelector('tbody');
        body.replaceChildren();
        labels.forEach((label, i) => {
            const tr = document.createElement('tr');
            const th = el('th', label);
            th.scope = 'row';
            tr.appendChild(th);
            series.forEach((one) => tr.appendChild(el('td', show(one.values[i]), 'num mono')));
            body.appendChild(tr);
        });
    }

    return fresh;
}

function sliceRow(slice) {
    const tr = document.createElement('tr');
    const name = document.createElement('td');
    if (slice.href) {
        const a = el('a', slice.name, 'link');
        a.href = slice.href;
        name.appendChild(a);
    } else {
        name.textContent = slice.name;
    }
    tr.appendChild(name);
    [slice.ordersText, slice.revenueText, slice.shareText].forEach((text) => {
        const td = el('td', undefined, 'num');
        td.appendChild(el('span', text, 'mono'));
        tr.appendChild(td);
    });
    return tr;
}

function mount(nav) {
    const links = Array.from(nav.querySelectorAll('[data-range]'));
    const title = document.querySelector('[data-sales-title]');
    const holder = document.querySelector('[data-sales-charts]');
    const cache = new Map();
    if (!holder || !links.length) return;

    let applied = links.find((link) => link.getAttribute('aria-current') === 'page')?.dataset.range ?? null;
    let want = applied;

    const linkFor = (range) => links.find((link) => link.dataset.range === range);

    function activate(range) {
        links.forEach((link) => {
            if (link.dataset.range === range) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
    }

    function apply(range, p) {
        const revenue = holder.querySelector('[data-sales-chart="revenue"]');
        const orders = holder.querySelector('[data-sales-chart="orders"]');
        const slices = document.querySelector('[data-slices]');
        const hasPlot = p.labels.length > 1 && Math.max(0, ...p.revenue, ...p.orders) > 0;
        const freshRevenue = hasPlot ? rebuild(revenue, p.labels, [{ label: 'Revenue', values: p.revenue }], 'Revenue, ' + p.heading) : null;
        const freshOrders = hasPlot ? rebuild(orders, p.labels, [{ label: 'Orders', values: p.orders }], 'Orders, ' + p.heading) : null;
        const sliceChart = slices ? slices.querySelector('[data-slices-chart]') : null;
        const freshSlices = p.slices.length && sliceChart
            ? rebuild(sliceChart, p.slices.map((s) => s.name), [{ label: 'Orders', values: p.slices.map((s) => s.orders) }], 'Orders by store, ' + p.heading)
            : null;

        if (!freshRevenue || !freshOrders || (p.slices.length > 0) !== Boolean(freshSlices)) {
            window.location.href = linkFor(range)?.href ?? window.location.href;
            return;
        }

        applied = range;
        revenue.replaceWith(freshRevenue);
        orders.replaceWith(freshOrders);
        mountCharts(holder);
        if (title) title.textContent = p.title;
        if (freshSlices) {
            sliceChart.replaceWith(freshSlices);
            mountCharts(slices);
            slices.querySelector('[data-slices-rows]').replaceChildren(...p.slices.map(sliceRow));
            const heading = slices.querySelector('[data-slices-heading]');
            if (heading) heading.textContent = p.heading.charAt(0).toUpperCase() + p.heading.slice(1);
        }
    }

    function show(range) {
        const link = linkFor(range);
        if (!link) return;
        want = range;
        activate(range);
        try { window.history.replaceState(null, '', link.href); } catch (e) { /* keep the address */ }

        if (cache.has(range)) {
            apply(range, cache.get(range));
            return;
        }

        fetch(link.href, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then((response) => (response.ok ? response.json() : Promise.reject(new Error(String(response.status)))))
            .then((p) => {
                cache.set(range, p);
                if (want === range) apply(range, p);
            })
            .catch(() => {
                if (want === range) {
                    want = applied;
                    activate(applied);
                    const back = linkFor(applied);
                    if (back) try { window.history.replaceState(null, '', back.href); } catch (e) { /* keep the address */ }
                }
            });
    }

    links.forEach((link) => {
        link.addEventListener('click', (event) => {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) return;
            event.preventDefault();
            if (link.dataset.range !== applied || want !== applied) show(link.dataset.range);
        });
    });
}

function init() {
    document.querySelectorAll('[data-range-picker]').forEach(mount);
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
else init();
