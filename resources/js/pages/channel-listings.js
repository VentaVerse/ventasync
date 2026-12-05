function makeProgress(overlaySelector) {
    return function showProgress(title) {
        const overlay = document.querySelector(overlaySelector);
        if (!overlay) return;
        const titleEl = overlay.querySelector('[data-progress-title]');
        if (titleEl && title) titleEl.textContent = title;
        overlay.hidden = false;
        overlay.classList.add('active');
    };
}

function tickedIds(attr) {
    return Array.from(document.querySelectorAll('[data-row-check]'))
        .filter((box) => box.checked)
        .map((box) => (attr ? (box.getAttribute(attr) || '') : box.value))
        .filter((id) => String(id) !== '');
}

function tickedNames() {
    return Array.from(document.querySelectorAll('[data-row-check]'))
        .filter((box) => box.checked)
        .map((box) => {
            const row = box.closest('tr');
            const name = row && row.querySelector('.pname__name, .co-item__name, .x-row-link');
            return name ? name.textContent.trim() : '';
        })
        .filter((name) => name !== '');
}

const CONFIRM_NAME_LIMIT = 6;

function buildBulkConfirm(message, ids) {
    const names = tickedNames();
    const noun = ids.length === 1 ? 'product' : 'products';
    let out = message + '\n\n' + ids.length + ' ' + noun;

    if (names.length === ids.length) {
        out += ':\n' + names.slice(0, CONFIRM_NAME_LIMIT).join('\n');
        if (names.length > CONFIRM_NAME_LIMIT) {
            out += '\nand ' + (names.length - CONFIRM_NAME_LIMIT) + ' more';
        }
    }

    return out;
}

function injectIds(form, ids, fieldName) {
    form.querySelectorAll('input[name="' + fieldName + '"]').forEach((n) => n.remove());
    ids.forEach((id) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = fieldName;
        input.value = id;
        form.appendChild(input);
    });
}

function initBulkForms(config, showProgress) {
    document.querySelectorAll('form[data-bulk-form]').forEach((form) => {
        form.addEventListener('submit', function (e) {
            if (e.defaultPrevented) return;
            if (form.dataset.bulkSubmitting === '1') {
                form.dataset.bulkSubmitting = '';
                return;
            }

            e.preventDefault();

            const field = form.getAttribute('data-bulk-field') || config.bulkField;
            const attr = form.getAttribute('data-bulk-attr') || '';

            let ids = tickedIds(attr);
            const verbCodes = form.getAttribute('data-verb-codes');
            if (verbCodes) {
                const codes = verbCodes.split(',');
                const allowed = Array.from(document.querySelectorAll('[data-row-check]'))
                    .filter((box) => box.checked && codes.includes(box.getAttribute('data-live') || ''))
                    .map((box) => (attr ? (box.getAttribute(attr) || '') : box.value));
                ids = ids.filter((id) => allowed.includes(id));
            }
            if (!ids.length) {
                const message = form.getAttribute('data-bulk-empty') || config.emptyMessage;
                document.dispatchEvent(new CustomEvent('ui:toast', { detail: { state: 'bad', text: message } }));
                return;
            }

            const submit = function () {
                injectIds(form, ids, field);
                if (!form.hasAttribute('data-bulk-plain')) showProgress(config.bulkTitle(ids.length));
                const button = form.querySelector('button[type="submit"]');
                if (button) button.disabled = true;
                // Native submit(), not requestSubmit(): a re-entrant requestSubmit during a submit is silently dropped.
                form.submit();
            };

            const message = form.getAttribute('data-bulk-confirm');
            if (message && typeof window.confirmModal === 'function') {
                window.confirmModal(buildBulkConfirm(message, ids), document.activeElement).then(function (ok) {
                    if (ok) submit();
                });
                return;
            }

            submit();
        });
    });
}

function initSlowActions(config, showProgress) {
    document.querySelectorAll('form[data-slow-action]').forEach((form) => {
        const only = form.getAttribute('data-slow-action');
        form.addEventListener('submit', function (e) {
            if (e.defaultPrevented) return;
            if (only && e.submitter && e.submitter.name !== only) return;
            showProgress(config.slowTitle);
        });
    });
}

function buildResultButton(item, onPick) {
    const button = document.createElement('button');
    button.type = 'button';
    button.setAttribute('role', 'option');

    const row = document.createElement('span');
    row.className = 'cc-ta__row';

    if (item.image) {
        const thumb = document.createElement('span');
        thumb.className = 'cc-thumb cc-thumb--sm';
        const img = document.createElement('img');
        img.src = item.image;
        img.alt = '';
        img.loading = 'lazy';
        thumb.appendChild(img);
        row.appendChild(thumb);
    }

    const body = document.createElement('span');
    body.className = 'cc-ta__body';

    const name = document.createElement('span');
    name.className = 'cc-ta__name';
    name.textContent = item.name || 'Unnamed product';
    body.appendChild(name);

    const meta = document.createElement('span');
    meta.className = 'cc-ta__meta';
    const identifiers = [];
    if (item.sku) identifiers.push(String(item.sku));
    identifiers.push('ID ' + item.product_id);
    meta.textContent = identifiers.join(' / ');
    body.appendChild(meta);

    if (item.linked) {
        const held = document.createElement('span');
        held.className = 'cc-ta__held';
        held.textContent = 'Already linked to ' + item.linked;
        body.appendChild(held);
        button.disabled = true;
        button.classList.add('is-held');
    }

    if (item.variations && item.variations.length) {
        item.variations.forEach((variation) => {
            const line = document.createElement('span');
            line.className = 'cc-ta__var';
            const label = variation.name ? variation.name + ' / ' : '';
            line.textContent = label + variation.sku + ' / ' + variation.qty + ' in stock';
            body.appendChild(line);
        });
    }

    row.appendChild(body);
    button.appendChild(row);

    button.addEventListener('click', function () {
        if (item.linked) return;
        onPick(item);
    });

    return button;
}

function looksAlike(itemName, itemSkus, picked) {
    const norm = (v) => String(v || '').trim().toLowerCase();
    const mine = new Set((picked.skus || [picked.sku]).map(norm).filter(Boolean));
    if (itemSkus.map(norm).some((sku) => sku && mine.has(sku))) return true;
    const words = (name) => new Set(norm(name).replace(/[^a-z0-9]+/g, ' ').split(' ').filter((w) => w.length >= 4));
    const theirs = words(itemName);
    for (const w of words(picked.name)) {
        if (theirs.has(w)) return true;
    }
    return false;
}

export function initCatalogPicker(form) {
    if (form.dataset.pickerBound) return;
    form.dataset.pickerBound = '1';

    const searchUrl = form.getAttribute('data-search-url');
    const input = form.querySelector('[data-unmatched-search]');
    const list = form.querySelector('[data-unmatched-results]');
    const hidden = form.querySelector('[data-unmatched-id]');
    const submit = form.querySelector('[data-unmatched-submit]');
    if (!searchUrl || !input || !list || !hidden) return;

    let timer = null;

    function hide() {
        list.style.display = 'none';
    }

    function clear() {
        list.textContent = '';
        hide();
    }

    function show() {
        list.style.display = 'block';
    }

    function message(text) {
        list.textContent = '';
        const empty = document.createElement('div');
        empty.className = 'fm-ta__empty';
        empty.textContent = text;
        list.appendChild(empty);
        show();
    }

    function pick(item) {
        hidden.value = String(item.product_id);
        input.value = (item.name || 'Unnamed product') + ' (ID ' + item.product_id + ')';
        clear();
        if (submit) submit.disabled = false;
        if (submit && form.dataset.itemName !== undefined) {
            const itemSkus = (form.dataset.itemSkus || '').split('|').filter(Boolean);
            if (!looksAlike(form.dataset.itemName, itemSkus, item)) {
                submit.setAttribute('data-confirm', 'These do not look like the same product: \u201c' + form.dataset.itemName
                    + '\u201d on the store and \u201c' + (item.name || 'Unnamed product') + '\u201d in your catalog. Link them anyway?');
                submit.setAttribute('data-confirm-tone', 'primary');
                submit.setAttribute('data-confirm-verb', 'Link anyway');
            } else {
                submit.removeAttribute('data-confirm');
                submit.removeAttribute('data-confirm-tone');
                submit.removeAttribute('data-confirm-verb');
            }
        }
        hidden.dispatchEvent(new Event('change', { bubbles: true }));
    }

    input.addEventListener('input', function () {
        hidden.value = '';
        if (submit) submit.disabled = true;
        hidden.dispatchEvent(new Event('change', { bubbles: true }));

        const query = input.value.trim();
        if (query.length < 2) {
            clear();
            return;
        }

        window.clearTimeout(timer);
        timer = window.setTimeout(function () {
            fetch(searchUrl + '?q=' + encodeURIComponent(query), {
                headers: { Accept: 'application/json' },
            })
                .then((response) => response.json())
                .then((items) => {
                    if (!Array.isArray(items) || !items.length) {
                        message('No Master Catalog product matches that.');
                        return;
                    }
                    list.textContent = '';
                    items.forEach((item) => list.appendChild(buildResultButton(item, pick)));
                    show();
                })
                .catch(() => {
                    message('Could not reach the catalog. Try again.');
                });
        }, 300);
    });

    document.addEventListener('click', function (e) {
        if (!form.contains(e.target)) hide();
    });

    input.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') clear();
    });
}

function updateBulkConfirms() {
    const ids = tickedIds('');
    if (!ids.length) return;
    document.querySelectorAll('form[data-bulk-form] [data-confirm-base]').forEach((button) => {
        const names = tickedNames();
        let tail = ids.length + ' ' + (ids.length === 1 ? 'product' : 'products');
        if (names.length === ids.length) {
            tail += ': ' + names.slice(0, CONFIRM_NAME_LIMIT).join(', ');
            if (names.length > CONFIRM_NAME_LIMIT) tail += ' and ' + (names.length - CONFIRM_NAME_LIMIT) + ' more';
        }
        const base = button.getAttribute('data-confirm-base') || '';
        button.setAttribute('data-confirm-text', (base !== '' ? base + ' ' : '') + tail + '.');
    });
}

function initAllMatching() {
    const bar = document.querySelector('[data-bulkbar][data-bulk-matching]');
    if (!bar) return;
    const matching = parseInt(bar.getAttribute('data-bulk-matching'), 10) || 0;
    const scope = bar.closest('[data-bulk-scope]') || document;
    const boxes = Array.from(scope.querySelectorAll('[data-row-check]'));
    const offer = bar.querySelector('[data-bulk-all-offer]');
    const on = bar.querySelector('[data-bulk-all-on]');
    const count = bar.querySelector('.bulk__count');
    const everyForm = bar.querySelector('[data-bulk-edit-all]');
    let all = false;

    function sync() {
        const n = boxes.filter((b) => b.checked).length;
        if (n < boxes.length) all = false;
        if (offer) offer.hidden = all || n === 0 || n !== boxes.length || matching <= boxes.length;
        if (on) on.hidden = !all;
        if (count) count.hidden = all;
        bar.querySelectorAll('[data-bulk-per-id]').forEach((el) => { el.hidden = all; });
        if (everyForm) everyForm.hidden = !all;
    }

    scope.addEventListener('change', () => window.setTimeout(sync, 0));
    bar.addEventListener('click', (e) => {
        if (e.target.closest('[data-select-matching]')) { all = true; sync(); }
        if (e.target.closest('[data-bulk-clear]')) { all = false; window.setTimeout(sync, 0); }
    });
    sync();
}

function updateBulkVerbs() {
    const forms = Array.from(document.querySelectorAll('form[data-bulk-verb]'));
    if (!forms.length) return;
    const picked = Array.from(document.querySelectorAll('[data-row-check]')).filter((b) => b.checked);
    forms.forEach((form) => {
        const codes = (form.getAttribute('data-verb-codes') || '').split(',');
        const n = picked.filter((b) => codes.includes(b.getAttribute('data-live') || '')).length;
        const button = form.querySelector('button[type="submit"]');
        if (button) button.textContent = (form.getAttribute('data-verb-label') || ':n').replace(':n', n);
        form.hidden = n === 0;
    });
}

function initBulkVerbs() {
    if (!document.querySelector('form[data-bulk-verb]')) return;
    document.addEventListener('change', function (e) {
        if (e.target && e.target.matches && e.target.matches('input[type="checkbox"]')) {
            setTimeout(updateBulkVerbs, 0);
        }
    });
    updateBulkVerbs();
}

function initBulkConfirms() {
    if (!document.querySelector('form[data-bulk-form] [data-confirm-base]')) return;
    document.addEventListener('change', function (e) {
        if (e.target && e.target.matches && e.target.matches('input[type="checkbox"]')) {
            setTimeout(updateBulkConfirms, 0);
        }
    });
}

export function initChannelListings(config) {
    if (!document.querySelector(config.overlaySelector)) return;

    const showProgress = makeProgress(config.overlaySelector);

    document.addEventListener('busy:show', function (e) {
        showProgress((e.detail && e.detail.title) || '');
    });

    initBulkForms(config, showProgress);
    initSlowActions(config, showProgress);
    document.querySelectorAll('form[data-unmatched-link]').forEach(initCatalogPicker);
    initBulkVerbs();
    initBulkConfirms();
    initAllMatching();
}
