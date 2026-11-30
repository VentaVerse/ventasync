// The product form's pictures: the lineup in order (the first is Main), chosen from the shared
// media library. Uploads made from here land in the product's brand folder, which the server
// names (and makes when missing) for the brand the form holds at that moment.
// window.pimPickOne(done) stays for the Variation image cell and the description editor.

import { openMedia, mediaOnPage } from '../ui/media-fields.js';

function init() {
    const section = document.querySelector('[data-product-images]');
    if (!section) return;

    const grid = section.querySelector('[data-pim-grid]');
    const empty = section.querySelector('[data-pim-empty]');
    const hidden = section.querySelector('[data-pim-json]');
    const browse = section.querySelector('[data-pim-browse]');
    const folderUrl = section.getAttribute('data-folder-url') || '';
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    let folder = section.getAttribute('data-folder') || undefined;
    let folderBrand = section.getAttribute('data-folder-brand') || '';

    const urlOf = (path) => '/storage/' + String(path).split('/').map(encodeURIComponent).join('/');
    let items = JSON.parse(section.getAttribute('data-initial') || '[]').map((p) => ({ path: p, url: urlOf(p) }));

    function brandNow() {
        const el = document.getElementById('brand_id');
        const n = parseInt(el ? String(el.value || '').trim() : '', 10);
        return Number.isFinite(n) && n > 0 ? String(n) : '';
    }

    // Asked only when the brand differs from the one the folder was named for.
    async function brandFolder() {
        const brand = brandNow();
        if (!folderUrl || brand === folderBrand) return folder;
        try {
            const resp = await fetch(folderUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ brand_id: brand === '' ? null : Number(brand) }),
            });
            const data = await resp.json().catch(() => ({}));
            if (resp.ok && typeof data.folder === 'string') {
                folder = data.folder;
                folderBrand = brand;
            }
        } catch (e) {
            // The library still opens, where it last was.
        }
        return folder;
    }

    function svg(d, size) {
        const ns = 'http://www.w3.org/2000/svg';
        const el = document.createElementNS(ns, 'svg');
        el.setAttribute('width', size);
        el.setAttribute('height', size);
        el.setAttribute('viewBox', '0 0 24 24');
        el.setAttribute('fill', 'none');
        el.setAttribute('stroke', 'currentColor');
        el.setAttribute('stroke-width', '2.5');
        el.setAttribute('stroke-linecap', 'round');
        el.setAttribute('aria-hidden', 'true');
        const path = document.createElementNS(ns, 'path');
        path.setAttribute('d', d);
        el.appendChild(path);
        return el;
    }

    function changed() {
        hidden.value = JSON.stringify(items.map((x) => x.path));
        window.pimPrimaryImage = items.length ? items[0].url : '';
        document.dispatchEvent(new CustomEvent('pim:primary-changed'));
        hidden.form?.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function render(quiet) {
        grid.textContent = '';
        empty.classList.toggle('d-none', items.length > 0);

        items.forEach((it, idx) => {
            const div = document.createElement('div');
            div.className = 'fm-img__item';
            div.dataset.path = it.path;

            const wrap = document.createElement('div');
            wrap.className = 'fm-img__thumb-wrap';
            const img = document.createElement('img');
            img.className = 'fm-img__thumb';
            img.src = it.url;
            img.alt = '';
            img.loading = 'lazy';
            wrap.appendChild(img);
            div.appendChild(wrap);

            if (idx === 0) {
                const main = document.createElement('span');
                main.className = 'fm-img__main';
                main.textContent = 'Main';
                div.appendChild(main);
            }

            const bar = document.createElement('div');
            bar.className = 'fm-img__bar';
            const grip = document.createElement('span');
            grip.className = 'fm-img__grip';
            grip.appendChild(svg('M9 6h.01M15 6h.01M9 12h.01M15 12h.01M9 18h.01M15 18h.01', 12));
            bar.appendChild(grip);

            const pos = document.createElement('span');
            pos.className = 'fm-img__pos';
            pos.textContent = String(idx + 1);
            bar.appendChild(pos);

            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'fm-img__x';
            remove.setAttribute('aria-label', 'Remove image ' + (idx + 1));
            remove.appendChild(svg('M18 6 6 18M6 6l12 12', 13));
            remove.addEventListener('click', (e) => {
                e.preventDefault();
                items = items.filter((x) => x.path !== it.path);
                render();
            });
            bar.appendChild(remove);

            div.appendChild(bar);
            grid.appendChild(div);
        });

        if (quiet) {
            hidden.value = JSON.stringify(items.map((x) => x.path));
            window.pimPrimaryImage = items.length ? items[0].url : '';
            document.dispatchEvent(new CustomEvent('pim:primary-changed'));
        } else {
            changed();
        }
    }

    function addFiles(files) {
        (files || []).forEach((f) => {
            if (f && typeof f.path === 'string' && f.path !== '' && !items.some((x) => x.path === f.path)) {
                items.push({ path: f.path, url: f.url || urlOf(f.path) });
            }
        });
        render();
    }

    async function open(options) {
        const where = await brandFolder();
        openMedia(Object.assign({ kind: 'products', folder: where }, options));
    }

    if (browse) {
        if (!mediaOnPage()) {
            browse.hidden = true;
        }
        browse.addEventListener('click', () => {
            open({ mode: 'multi', inUse: items.map((x) => x.path), opener: browse, onChoose: addFiles });
        });
    }

    window.pimPickOne = function (onPicked) {
        if (!mediaOnPage() || typeof onPicked !== 'function') return;
        open({
            mode: 'single',
            opener: document.activeElement,
            onChoose: (files) => {
                const f = files && files[0];
                if (f) onPicked({ path: f.path, url: f.url || urlOf(f.path) });
            },
        });
    };

    if (window.Sortable) {
        window.Sortable.create(grid, {
            animation: 150,
            onEnd: () => {
                const order = Array.from(grid.children).map((el) => el.dataset.path);
                items = order.map((p) => items.find((x) => x.path === p)).filter(Boolean);
                render();
            },
        });
    }

    render(true);
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
else init();
