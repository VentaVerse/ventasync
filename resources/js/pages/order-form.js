(function () {
    'use strict';

    const form = document.querySelector('form[data-of-root]');
    if (!form) return;

    const locked = form.hasAttribute('data-locked');
    const defaultCode = form.dataset.defaultCode || '';
    const defaultSymbol = form.dataset.defaultSymbol || '';
    const searchUrl = form.dataset.searchUrl || '';

    function el(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = String(text);
        return node;
    }

    function money(symbol, amount) {
        return symbol + Number(amount || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function roundCents(amount) {
        return Math.round((Number(amount) || 0) * 100) / 100;
    }

    function changed() {
        form.dispatchEvent(new Event('change', { bubbles: true }));
    }

    const currencySelect = document.getElementById('of-currency');
    const codeHidden = document.getElementById('of-currency-code');
    const idHidden = document.getElementById('of-currency-id');
    const rateInput = document.getElementById('of-rate');
    const rateHint = document.getElementById('of-rate-hint');

    function selected() {
        const opt = currencySelect.options[currencySelect.selectedIndex];
        return {
            id: opt.value,
            code: opt.dataset.code,
            symbol: opt.dataset.symbol,
            isDefault: opt.dataset.isDefault === '1',
            rate: parseFloat(rateInput.value) || parseFloat(opt.dataset.rate) || 1,
        };
    }

    function toOrder(base) {
        const cur = selected();
        if (!cur.rate) return base;
        return base / cur.rate;
    }

    function unitPrice(item) {
        return Math.round(toOrder(item.basePrice) * 100) / 100;
    }

    function syncRate(preserve) {
        const cur = selected();

        codeHidden.value = cur.code;
        idHidden.value = cur.id;

        if (cur.isDefault) {
            rateInput.value = 1;
        } else if (!preserve) {
            rateInput.value = parseFloat(currencySelect.options[currencySelect.selectedIndex].dataset.rate) || 1;
        }

        rateInput.readOnly = cur.isDefault;

        const effective = selected();

        rateHint.textContent = effective.isDefault
            ? 'The default currency. Its rate is always 1, and this order stores one figure per amount.'
            : '1 ' + effective.code + ' = ' + money(defaultSymbol, effective.rate) + '. Each amount is stored twice: '
              + 'as typed in ' + effective.code + ', and converted to ' + defaultCode + '.';
    }

    currencySelect.addEventListener('change', function () {
        syncRate(false);
        render();
    });
    rateInput.addEventListener('input', function () {
        syncRate(true);
        render();
    });

    syncRate(true);

    const sameBox = document.getElementById('of-same');
    const shipBlock = document.getElementById('of-shipping');

    function syncShipping() {
        shipBlock.hidden = sameBox.checked;
    }
    sameBox.addEventListener('change', syncShipping);
    form.addEventListener('reset', function () { window.setTimeout(syncShipping, 0); });
    syncShipping();

    form.addEventListener('submit', function () {
        if (!sameBox.checked) return;
        form.querySelectorAll('.of-pay').forEach(function (payInput) {
            const field = payInput.dataset.field;
            if (!field) return;
            const shipInput = form.querySelector('.of-ship[data-field="' + field + '"]');
            if (shipInput) shipInput.value = payInput.value;
        });
    });

    const body = form.querySelector('[data-lines-body]');
    const template = form.querySelector('template[data-line-template]');
    const emptyNote = document.getElementById('of-empty');
    const totalOut = document.getElementById('of-total');
    const totalBaseOut = document.getElementById('of-total-base');
    const subOut = document.getElementById('of-subtotal');
    const totalInput = document.getElementById('of-total-input');
    const countOut = document.getElementById('of-count');

    let lines = [];
    try {
        lines = JSON.parse(form.dataset.lines || '[]');
    } catch (e) {
        lines = [];
    }

    function recalc() {
        const cur = selected();
        let total = 0;
        lines.forEach(function (item) {
            total += unitPrice(item) * item.qty;
        });
        total = roundCents(total);

        totalOut.textContent = money(cur.symbol, total);
        if (subOut) subOut.textContent = money(cur.symbol, total);
        totalInput.value = total.toFixed(2);

        if (cur.isDefault) {
            totalBaseOut.hidden = true;
            totalBaseOut.textContent = '';
        } else {
            totalBaseOut.hidden = false;
            totalBaseOut.textContent = money(defaultSymbol, total * cur.rate);
        }

        const units = lines.reduce(function (n, item) { return n + item.qty; }, 0);
        countOut.textContent = lines.length === 0
            ? 'Nothing added yet'
            : lines.length + (lines.length === 1 ? ' line, ' : ' lines, ') + units + (units === 1 ? ' unit' : ' units');
        emptyNote.hidden = lines.length > 0;
    }

    function hidden(idx, name, value) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'products[' + idx + '][' + name + ']';
        input.value = value;
        return input;
    }

    function labelOf(item) {
        return item.variation_value ? item.name + ' - ' + item.variation_value : item.name;
    }

    function fillHidden(cell, item, idx) {
        const price = unitPrice(item);
        const cost = Math.round(toOrder(item.baseCost) * 100) / 100;
        cell.textContent = '';
        [
            ['product_id', item.product_id],
            ['name', labelOf(item)],
            ['sku', item.sku],
            ['cost', cost.toFixed(2)],
            ['price', price.toFixed(2)],
            ['quantity', item.qty],
        ].forEach(function (pair) {
            cell.appendChild(hidden(idx, pair[0], pair[1]));
        });
        if (item.variation_value_id) {
            cell.appendChild(hidden(idx, 'variation_value_id', item.variation_value_id));
            cell.appendChild(hidden(idx, 'variation_type_name', item.variation_type_name || ''));
            cell.appendChild(hidden(idx, 'variation_value', item.variation_value || ''));
        }
    }

    function lineTotals(row, item) {
        const cur = selected();
        const lineAmount = roundCents(unitPrice(item) * item.qty);
        row.querySelector('.oline__total').textContent = money(cur.symbol, lineAmount);
        const base = row.querySelector('.oline__base');
        base.hidden = cur.isDefault;
        base.textContent = cur.isDefault ? '' : money(defaultSymbol, lineAmount * cur.rate);
    }

    // A channel order's rows are drawn by the server and only their posted figures follow the currency.
    function renderLocked() {
        const cur = selected();
        body.querySelectorAll('tr[data-line]').forEach(function (row) {
            const idx = parseInt(row.dataset.line, 10);
            const item = lines[idx];
            if (!item) return;
            fillHidden(row.querySelector('[data-line-hidden]'), item, idx);
            const priceText = row.querySelector('[data-line-price-text]');
            if (priceText) priceText.textContent = money(cur.symbol, unitPrice(item));
            lineTotals(row, item);
        });
        recalc();
    }

    function render() {
        if (locked) {
            renderLocked();
            return;
        }
        const cur = selected();
        body.textContent = '';

        lines.forEach(function (item, idx) {
            const row = template.content.firstElementChild.cloneNode(true);
            const label = labelOf(item);
            const price = unitPrice(item);

            row.dataset.line = idx;
            fillHidden(row.querySelector('[data-line-hidden]'), item, idx);
            row.querySelector('[data-line-name]').textContent = label;
            const variation = row.querySelector('[data-line-variation]');
            variation.hidden = !item.variation_value;
            variation.textContent = item.variation_value ? item.variation_type_name + ': ' + item.variation_value : '';
            row.querySelector('[data-line-sku]').textContent = item.sku || 'No SKU';

            const qty = row.querySelector('.oline__qty');
            qty.value = item.qty;
            qty.dataset.idx = idx;
            qty.setAttribute('aria-label', 'Quantity of ' + label);

            row.querySelector('[data-line-symbol]').textContent = cur.symbol;
            const priceInput = row.querySelector('.oline__price');
            priceInput.value = price.toFixed(2);
            priceInput.dataset.idx = idx;
            priceInput.setAttribute('aria-label', 'Price of ' + label + ' in ' + cur.code);

            row.querySelector('[data-line-current]').textContent = item.currentBase !== undefined && item.currentBase !== null
                ? money(cur.symbol, roundCents(toOrder(item.currentBase)))
                : '-';

            const remove = row.querySelector('.oline__x');
            remove.dataset.idx = idx;
            remove.setAttribute('aria-label', 'Remove ' + label);

            lineTotals(row, item);
            body.appendChild(row);
        });

        recalc();
    }

    body.addEventListener('input', function (ev) {
        const target = ev.target;
        const cur = selected();
        const row = target.closest('tr');
        if (!row) return;

        if (target.classList.contains('oline__price')) {
            const idx = parseInt(target.dataset.idx, 10);
            const typed = parseFloat(target.value) || 0;
            lines[idx].basePrice = typed * cur.rate;
            const priceField = row.querySelector('input[name="products[' + idx + '][price]"]');
            if (priceField) priceField.value = typed.toFixed(2);
            lineTotals(row, lines[idx]);
            recalc();
        }

        if (target.classList.contains('oline__qty')) {
            const idx = parseInt(target.dataset.idx, 10);
            lines[idx].qty = parseInt(target.value, 10) || 1;
            const qtyField = row.querySelector('input[name="products[' + idx + '][quantity]"]');
            if (qtyField) qtyField.value = lines[idx].qty;
            lineTotals(row, lines[idx]);
            recalc();
        }
    });

    body.addEventListener('click', function (ev) {
        const remove = ev.target.closest('.oline__x');
        if (!remove) return;
        const idx = parseInt(remove.dataset.idx, 10);
        lines.splice(idx, 1);
        render();
        changed();
        const next = body.querySelectorAll('.oline__x')[Math.min(idx, lines.length - 1)];
        (next || searchInput || form).focus();
    });

    const searchInput = document.getElementById('of-search');
    const results = document.getElementById('of-results');
    const message = document.getElementById('of-pick-msg');

    render();

    if (locked || !searchInput) return;

    let timer = null;
    let found = [];

    function say(text) {
        message.textContent = text || '';
    }

    function variationPrice(product, variation) {
        const abs = parseFloat(variation.absolute_price) || 0;
        if (abs > 0) return abs;
        const base = parseFloat(product.price) || 0;
        const modifier = parseFloat(variation.variation_price) || 0;
        return variation.price_prefix === '-' ? base - modifier : base + modifier;
    }

    function variationCost(product, variation) {
        const abs = parseFloat(variation.absolute_cost) || 0;
        if (abs > 0) return abs;
        const base = parseFloat(product.cost) || 0;
        const modifier = parseFloat(variation.variation_cost) || 0;
        return variation.cost_prefix === '-' ? base - modifier : base + modifier;
    }

    function close() {
        results.hidden = true;
        results.textContent = '';
        searchInput.setAttribute('aria-expanded', 'false');
        found = [];
    }

    function itemFor(product, variation) {
        const item = {
            product_id: parseInt(product.product_id, 10),
            name: product.name || '',
            sku: product.sku || '',
            basePrice: parseFloat(product.price) || 0,
            baseCost: parseFloat(product.cost) || 0,
            currentBase: parseFloat(product.price) || 0,
            qty: 1,
            variation_value_id: null,
            variation_type_name: '',
            variation_value: '',
        };
        if (variation) {
            item.basePrice = variationPrice(product, variation);
            item.currentBase = item.basePrice;
            item.baseCost = variationCost(product, variation);
            item.sku = variation.variation_sku || item.sku;
            item.variation_value_id = variation.product_variation_value_id || variation.product_variation_id || null;
            item.variation_type_name = variation.variation_type_name;
            item.variation_value = variation.value_name;
        }
        return item;
    }

    function add(item) {
        const existing = lines.findIndex(function (line) {
            return line.product_id === item.product_id
                && line.sku === item.sku
                && line.variation_value === item.variation_value;
        });
        if (existing >= 0) {
            lines[existing].qty += 1;
        } else {
            lines.push(item);
        }
        render();
        changed();
        close();
        searchInput.value = '';
        say(labelOf(item) + (existing >= 0 ? ' is on the order once more.' : ' is added.'));
        searchInput.focus();
    }

    function option(item, stock) {
        const cur = selected();
        const li = el('li');
        li.setAttribute('role', 'presentation');
        const button = el('button', 'lookup__item');
        button.type = 'button';
        button.setAttribute('role', 'option');
        button.dataset.pick = String(found.length);
        button.appendChild(el('span', 'oname', item.name));
        const sub = el('span', 'osub');
        if (item.variation_value) sub.appendChild(el('span', 'note', item.variation_type_name + ': ' + item.variation_value));
        sub.appendChild(el('span', 'note mono', item.sku || 'No SKU'));
        sub.appendChild(el('span', 'note mono', money(cur.symbol, roundCents(toOrder(item.basePrice)))));
        sub.appendChild(el('span', 'note mono', stock + ' in stock'));
        button.appendChild(sub);
        li.appendChild(button);
        found.push(item);
        return li;
    }

    function runSearch() {
        const term = searchInput.value.trim();
        if (term.length < 2) {
            close();
            say('');
            return;
        }

        say('Searching');

        fetch(searchUrl + '?q=' + encodeURIComponent(term), {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (searchInput.value.trim() !== term) return;
                const items = data.items || [];
                results.textContent = '';
                found = [];
                say('');

                if (items.length === 0) {
                    const none = el('li', 'lookup__none', 'Nothing matches that.');
                    none.setAttribute('role', 'presentation');
                    results.appendChild(none);
                }

                items.forEach(function (product) {
                    if (product.variations && product.variations.length > 0) {
                        product.variations.forEach(function (variation) {
                            results.appendChild(option(itemFor(product, variation), variation.variation_qty));
                        });
                    } else {
                        results.appendChild(option(itemFor(product, null), product.quantity));
                    }
                });

                results.hidden = false;
                searchInput.setAttribute('aria-expanded', 'true');
            })
            .catch(function () {
                say('The product search did not answer. Try again.');
            });
    }

    results.addEventListener('click', function (ev) {
        const pick = ev.target.closest('[data-pick]');
        if (!pick) return;
        const item = found[parseInt(pick.dataset.pick, 10)];
        if (item) add(item);
    });

    results.addEventListener('keydown', function (ev) {
        const items = Array.prototype.slice.call(results.querySelectorAll('[data-pick]'));
        const at = items.indexOf(document.activeElement);
        if (ev.key === 'ArrowDown' && at >= 0) { ev.preventDefault(); (items[at + 1] || items[at]).focus(); }
        if (ev.key === 'ArrowUp' && at >= 0) { ev.preventDefault(); (at === 0 ? searchInput : items[at - 1]).focus(); }
        if (ev.key === 'Escape') { ev.preventDefault(); close(); searchInput.focus(); }
    });

    searchInput.addEventListener('input', function () {
        if (timer) window.clearTimeout(timer);
        timer = window.setTimeout(runSearch, 300);
    });
    searchInput.addEventListener('keydown', function (ev) {
        if (ev.key === 'ArrowDown') {
            const first = results.querySelector('[data-pick]');
            if (first && !results.hidden) { ev.preventDefault(); first.focus(); }
            return;
        }
        if (ev.key === 'Escape') { close(); return; }
        if (ev.key !== 'Enter') return;
        ev.preventDefault();
        if (timer) window.clearTimeout(timer);
        runSearch();
    });

    document.addEventListener('click', function (ev) {
        if (!results.hidden && !ev.target.closest('[data-line-lookup]')) close();
    });
})();


document.addEventListener('DOMContentLoaded', function () {
    const form = document.querySelector('form[data-of-root]');
    if (!form) return;
    const select = form.querySelector('[data-status-select]');
    const note = form.querySelector('[data-status-note]');
    if (!select || !note) return;
    const currentSubtract = select.getAttribute('data-current-subtract') === '1';

    function unitsOnPage() {
        let n = 0;
        form.querySelectorAll('input[name$="[quantity]"]').forEach(function (i) { n += parseInt(i.value, 10) || 0; });
        return n;
    }

    function describe() {
        const opt = select.options[select.selectedIndex];
        const willSubtract = opt && opt.getAttribute('data-subtract') === '1';
        if (!opt || willSubtract === currentSubtract) {
            note.hidden = true;
            note.textContent = '';
            return;
        }
        const units = unitsOnPage();
        if (units === 0) { note.hidden = true; note.textContent = ''; return; }
        note.hidden = false;
        note.textContent = 'Saving with ' + opt.textContent.trim() + (willSubtract ? ' deducts ' : ' restores ') + units + (units === 1 ? ' unit' : ' units') + ' of stock.';
    }

    select.addEventListener('change', describe);
    form.addEventListener('input', describe);
    form.addEventListener('change', describe);
    describe();
});
