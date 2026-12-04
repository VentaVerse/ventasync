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
        el.setAttribute('stroke-width', '1.75');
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

    function iconButton(label, d, onClick) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn--ghost btn--row btn--icon';
        btn.setAttribute('aria-label', label);
        btn.appendChild(svg(d, 16));
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            onClick();
        });
        return btn;
    }

    function move(from, to) {
        if (to < 0 || to >= items.length) return;
        const [it] = items.splice(from, 1);
        items.splice(to, 0, it);
        render();
        const again = grid.children[to]?.querySelector('[data-photo-move="' + (to > from ? 1 : -1) + '"]');
        if (again) again.focus();
    }

    function render(quiet) {
        grid.textContent = '';
        empty.classList.toggle('pf-hide', items.length > 0);
        grid.classList.toggle('pf-hide', items.length === 0);

        items.forEach((it, idx) => {
            const tile = document.createElement('li');
            tile.className = 'photo';
            tile.dataset.path = it.path;

            const pic = document.createElement('span');
            pic.className = 'photo__pic';
            const img = document.createElement('img');
            img.className = 'fm-img__thumb';
            img.src = it.url;
            img.alt = '';
            img.loading = 'lazy';
            pic.appendChild(img);
            tile.appendChild(pic);

            if (idx === 0) {
                const main = document.createElement('span');
                main.className = 'photo__main badge badge--info';
                main.textContent = 'Main';
                tile.appendChild(main);
            }

            const name = document.createElement('span');
            name.className = 'photo__name mono';
            name.textContent = String(it.path).split('/').pop();
            name.title = it.path;
            tile.appendChild(name);

            const acts = document.createElement('span');
            acts.className = 'photo__acts';
            const earlier = iconButton('Move image ' + (idx + 1) + ' earlier', 'm15 18-6-6 6-6', () => move(idx, idx - 1));
            earlier.dataset.photoMove = '-1';
            const later = iconButton('Move image ' + (idx + 1) + ' later', 'm9 18 6-6-6-6', () => move(idx, idx + 1));
            later.dataset.photoMove = '1';
            const remove = iconButton('Remove image ' + (idx + 1), 'M18 6 6 18M6 6l12 12', () => {
                items = items.filter((x) => x.path !== it.path);
                render();
            });
            remove.classList.add('rm');
            acts.appendChild(earlier);
            acts.appendChild(later);
            acts.appendChild(remove);
            tile.appendChild(acts);

            grid.appendChild(tile);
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
            filter: 'button',
            preventOnFilter: false,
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
