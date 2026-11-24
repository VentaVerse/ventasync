const SVG_NS = 'http://www.w3.org/2000/svg';

function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
}

function checkIcon() {
    const svg = document.createElementNS(SVG_NS, 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('width', '14');
    svg.setAttribute('height', '14');
    svg.setAttribute('aria-hidden', 'true');
    const path = document.createElementNS(SVG_NS, 'path');
    path.setAttribute('d', 'M20 6 9 17l-5-5');
    path.setAttribute('fill', 'none');
    path.setAttribute('stroke', 'currentColor');
    path.setAttribute('stroke-width', '2.5');
    path.setAttribute('stroke-linecap', 'round');
    path.setAttribute('stroke-linejoin', 'round');
    svg.appendChild(path);
    return svg;
}

function onBadge() {
    const span = el('span', 'cc-addpanel__on');
    span.appendChild(checkIcon());
    span.appendChild(document.createTextNode(' On this store'));
    return span;
}

export function initAddPanel() {
    const panel = document.querySelector('[data-add-panel]');
    if (!panel) return;

    const searchUrl = panel.dataset.searchUrl;
    const max = parseInt(panel.dataset.max || '5000', 10);
    const input = panel.querySelector('[data-add-panel-search]');
    const showAll = panel.querySelector('[data-add-panel-show-all]');
    const list = panel.querySelector('[data-add-panel-list]');
    const meta = panel.querySelector('[data-add-panel-meta]');
    const allWrap = panel.querySelector('[data-add-panel-all-wrap]');
    const allBox = panel.querySelector('[data-add-panel-all]');
    const pickedEl = panel.querySelector('[data-add-panel-picked]');
    const form = panel.querySelector('[data-add-panel-form]');
    const idsInput = panel.querySelector('[data-add-panel-ids]');
    const submit = panel.querySelector('[data-add-panel-submit]');

    const picked = new Set();
    let timer = null;
    let requestSeq = 0;
    let lastTrigger = null;
    let sending = false;

    function setMeta(text) { meta.textContent = text; }

    function syncPicked() {
        const n = picked.size;
        pickedEl.textContent = n === 0 ? 'None picked' : (n === 1 ? '1 picked' : n.toLocaleString() + ' picked');
        submit.disabled = sending || n === 0 || n > max;
        submit.textContent = n > 0 ? 'Add ' + n.toLocaleString() + ' to store' : 'Add to store';
        idsInput.value = Array.from(picked).join(',');
    }

    function pickableBoxes() {
        return Array.from(list.querySelectorAll('input.cc-check'));
    }

    function syncAll() {
        const boxes = pickableBoxes();
        allWrap.hidden = boxes.length === 0;
        const ticked = boxes.filter(function (b) { return b.checked; }).length;
        allBox.checked = ticked > 0 && ticked === boxes.length;
        allBox.indeterminate = ticked > 0 && ticked < boxes.length;
    }

    function open(trigger) {
        lastTrigger = trigger || document.activeElement;
        picked.clear();
        sending = false;
        syncPicked();
        input.value = '';
        if (showAll) showAll.checked = false;
        panel.classList.add('active');
        document.body.classList.add('cc-addpanel-open');
        search();
        window.setTimeout(function () { input.focus(); }, 60);
    }

    function close() {
        if (sending) return;
        panel.classList.remove('active');
        document.body.classList.remove('cc-addpanel-open');
        if (lastTrigger && typeof lastTrigger.focus === 'function') lastTrigger.focus();
    }

    function row(item) {
        const id = String(item.id);
        const li = el('li', 'cc-addpanel__row' + (item.on_store ? ' is-on' : ''));
        const holder = el(item.on_store ? 'div' : 'label', 'cc-addpanel__pick');

        if (!item.on_store) {
            const box = document.createElement('input');
            box.type = 'checkbox';
            box.className = 'cc-check';
            box.value = id;
            box.checked = picked.has(id);
            box.setAttribute('aria-label', 'Pick ' + item.name);
            box.addEventListener('change', function () {
                if (box.checked) picked.add(id); else picked.delete(id);
                li.classList.toggle('is-picked', box.checked);
                syncPicked();
                syncAll();
            });
            li.classList.toggle('is-picked', box.checked);
            holder.appendChild(box);
        }

        const thumb = el('span', 'cc-addpanel__thumb');
        if (item.thumb) {
            const img = document.createElement('img');
            img.src = item.thumb;
            img.alt = '';
            img.loading = 'lazy';
            img.decoding = 'async';
            thumb.appendChild(img);
        }
        holder.appendChild(thumb);

        const body = el('span', 'cc-addpanel__body');
        body.appendChild(el('span', 'cc-addpanel__name', item.name));
        const bits = [];
        if (item.sku) bits.push(item.sku);
        bits.push(item.quantity + ' in stock');
        if (item.price) bits.push(item.price);
        body.appendChild(el('span', 'cc-addpanel__meta2', bits.join(' · ')));
        holder.appendChild(body);

        li.appendChild(holder);
        if (item.on_store) li.appendChild(onBadge());
        return li;
    }

    function render(data) {
        list.replaceChildren();
        if (!data.items || data.items.length === 0) {
            const q = input.value.trim();
            list.appendChild(el('li', 'cc-addpanel__empty',
                q !== ''
                    ? 'Nothing matches. Try another name or SKU.'
                    : (showAll && showAll.checked ? 'Your Master Catalog has no enabled products.' : 'Every enabled product is already on this store.')));
            setMeta('');
            syncAll();
            return;
        }
        data.items.forEach(function (item) { list.appendChild(row(item)); });
        syncAll();
        if (data.total > data.shown) {
            setMeta('Showing ' + data.shown + ' of ' + data.total + '. Search to narrow.');
        } else {
            setMeta(data.total + (data.total === 1 ? ' product' : ' products'));
        }
    }

    async function search() {
        const seq = ++requestSeq;
        const url = new URL(searchUrl, window.location.origin);
        const q = input.value.trim();
        if (q !== '') url.searchParams.set('q', q);
        if (showAll && showAll.checked) url.searchParams.set('all', '1');
        setMeta('Searching…');
        try {
            const res = await fetch(url.toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!res.ok) throw new Error(String(res.status));
            const data = await res.json();
            if (seq !== requestSeq) return;
            render(data);
        } catch (err) {
            if (seq !== requestSeq) return;
            setMeta('Could not load the products. Try again.');
        }
    }

    allBox.addEventListener('change', function () {
        const on = allBox.checked;
        pickableBoxes().forEach(function (b) {
            b.checked = on;
            if (on) picked.add(b.value); else picked.delete(b.value);
            const li = b.closest('li');
            if (li) li.classList.toggle('is-picked', on);
        });
        syncPicked();
        syncAll();
    });

    form.addEventListener('submit', function (e) {
        if (sending || picked.size === 0) {
            e.preventDefault();
            return;
        }
        sending = true;
        submit.disabled = true;
        submit.textContent = 'Adding…';
    });

    input.addEventListener('input', function () {
        window.clearTimeout(timer);
        timer = window.setTimeout(search, 250);
    });
    if (showAll) showAll.addEventListener('change', search);

    document.querySelectorAll('[data-add-panel-open]').forEach(function (btn) {
        btn.addEventListener('click', function () { open(btn); });
    });
    panel.querySelectorAll('[data-add-panel-close]').forEach(function (btn) {
        btn.addEventListener('click', close);
    });
    panel.addEventListener('click', function (e) { if (e.target === panel) close(); });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && panel.classList.contains('active')) close();
    });

    const params = new URLSearchParams(window.location.search);
    if (params.get('add') === '1') {
        params.delete('add');
        const rest = params.toString();
        window.history.replaceState(null, '', window.location.pathname + (rest ? '?' + rest : '') + window.location.hash);
        open(document.querySelector('[data-add-panel-open]'));
    }
}

document.addEventListener('DOMContentLoaded', initAddPanel);
