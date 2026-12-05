<div id="variations-error" class="fm-vars__errors pf-hide" role="alert"></div>

<div class="fm-vars" id="variations-root">
    <input type="hidden" name="_variations_format" value="absolute">

    <div class="vtypes">
        <div id="type1-group" class="pf-hide vtype">
            <div class="field vtype__name">
                <span class="label"><label for="opt1-name-input">Variation 1</label><span class="req" aria-hidden="true">*</span><span class="sr-only">(required)</span></span>
                <input class="input" id="opt1-name-input" placeholder="Color, cable length" autocomplete="off" maxlength="128">
            </div>
            <div class="field vtype__body pf-hide" id="opt1-values-section">
                <span class="label">Values</span>
                <div class="vtype__vals">
                    <span class="vtype__chips" id="opt1-value-list"></span>
                    <span class="vchip vchip--new"><input class="input vchip__in" id="opt1-new-value" placeholder="Value name"
                        aria-label="Add a value to Variation 1" autocomplete="off"></span>
                    <x-ui.button variant="ghost" size="row" icon="plus" id="opt1-add-value-btn">Add value</x-ui.button>
                </div>
            </div>
            <div class="vtype__menu">
                <x-ui.button variant="ghost" size="row" icon="trash" class="rm" id="remove-opt1-btn" label="Remove Variation 1" />
            </div>
        </div>

        <div id="type2-group" class="pf-hide vtype">
            <div class="field vtype__name">
                <span class="label"><label for="opt2-name-input">Variation 2</label><span class="req" aria-hidden="true">*</span><span class="sr-only">(required)</span></span>
                <input class="input" id="opt2-name-input" placeholder="Size, plug type" autocomplete="off" maxlength="128">
            </div>
            <div class="field vtype__body">
                <span class="label">Values</span>
                <div class="vtype__vals">
                    <span class="vtype__chips" id="opt2-value-list"></span>
                    <span class="vchip vchip--new"><input class="input vchip__in" id="opt2-new-value" placeholder="Value name"
                        aria-label="Add a value to Variation 2" autocomplete="off"></span>
                    <x-ui.button variant="ghost" size="row" icon="plus" id="opt2-add-value-btn">Add value</x-ui.button>
                </div>
            </div>
            <div class="vtype__menu">
                <x-ui.button variant="ghost" size="row" icon="trash" class="rm" id="remove-opt2-btn" label="Remove Variation 2" />
            </div>
        </div>
    </div>

    <div class="vtypes__acts">
        <div id="add-type-wrapper">
            <x-ui.button size="row" icon="plus" id="add-type-btn">Add a Variation</x-ui.button>
        </div>
        <div id="add-opt2-wrapper" class="pf-hide">
            <x-ui.button size="row" icon="plus" id="add-opt2-btn">Second Variation</x-ui.button>
        </div>
    </div>

    <div id="data-table-wrap" class="pf-hide fm-vars__grid">
        @if(isset($product))
            <div class="fm-vars__lock">
                <p class="note" id="vars-cost-lock-note">Cost and Additional are set when a purchase order is received.</p>
                <x-ui.button size="row" id="vars-cost-override-btn">Edit by hand</x-ui.button>
            </div>
        @endif
        <p id="vars-cost-note" class="note fm-vars__note pf-hide"></p>
        <div class="tscroll tscroll--edge" tabindex="0" role="region" aria-label="Variations">
            <table class="table table--edit fm-vars__table" id="data-table">
                <caption class="sr-only">Variations</caption>
                <thead id="data-thead"></thead>
                <tbody id="data-tbody"></tbody>
            </table>
        </div>
        <div class="fm-vars__add">
            <x-ui.button variant="ghost" size="row" icon="plus" id="add-row-btn">Add value</x-ui.button>
        </div>
    </div>
</div>

@push('scripts')
<script>
'use strict';

@php
    $typedBack = ($errors ?? null)?->any() && (old('variation_type_name') !== null || old('type1_name') !== null);
    if ($typedBack && old('type1_name') !== null) {
        $seedVariationType = (object) ['variation_type_name' => old('type1_name')];
        $seedVariationType2 = (object) ['variation_type_name' => old('type2_name')];
        $seedValues = collect((array) old('type1_values', []))->map(fn ($n) => (object) ['name' => (string) $n])->values();
        $seedValues2 = collect((array) old('type2_values', []))->map(fn ($n) => (object) ['name' => (string) $n])->values();
        $seedCombos = collect((array) old('combinations', []))->map(fn ($c) => (object) [
            'id' => (int) ($c['id'] ?? 0) ?: null,
            'opt1_name' => (string) ($c['opt1'] ?? ''),
            'opt2_name' => (string) ($c['opt2'] ?? ''),
            'sku' => (string) ($c['sku'] ?? ''),
            'image' => (string) ($c['image'] ?? ''),
            'status' => (int) ($c['status'] ?? 1),
            'quantity' => $c['quantity'] ?? 0,
            'absolute_price' => $c['absolute_price'] ?? 0,
            'cost_amount' => $c['cost_amount'] ?? 0,
            'cost_additional' => $c['cost_additional'] ?? 0,
        ])->values();
    } elseif ($typedBack) {
        $seedVariationType = (object) ['variation_type_name' => old('variation_type_name')];
        $seedVariationType2 = null;
        $seedValues = collect((array) old('values', []))->map(fn ($v) => (object) [
            'id' => (int) ($v['id'] ?? 0) ?: null,
            'name' => (string) ($v['name'] ?? ''),
            'variation_value_id' => $v['variation_value_id'] ?? null,
            'sku' => (string) ($v['sku'] ?? ''),
            'image' => (string) ($v['image'] ?? ''),
            'status' => (int) ($v['status'] ?? 1),
            'quantity' => $v['quantity'] ?? 0,
            'absolute_price' => $v['absolute_price'] ?? 0,
            'cost_amount' => $v['cost_amount'] ?? 0,
            'cost_additional' => $v['cost_additional'] ?? 0,
        ])->values();
        $seedValues2 = collect();
        $seedCombos = collect();
    } else {
        $seedVariationType = $existingVariationTypes->first() ?? null;
        $seedVariationType2 = $existingVariationTypes->count() > 1 ? $existingVariationTypes->get(1) : null;
        $seedValues = $seedVariationType ? ($seedVariationType->values ?? []) : [];
        $seedValues2 = $seedVariationType2 ? ($seedVariationType2->values ?? []) : [];
        $seedCombos = $existingCombinations ?? [];
    }
@endphp
const EXISTING_TYPE  = @json($seedVariationType);
const EXISTING_TYPE2 = @json($seedVariationType2);
const EXISTING_VALUES  = @json($seedValues);
const EXISTING_VALUES2 = @json($seedValues2);
const EXISTING_COMBOS  = @json($seedCombos);
let variationCostLocked = @json(isset($product));

let opt1Values = [];
let opt2Values = [];
let comboData  = {};
let mode       = 'none';

let renderedMode = 'none';

const $opt1Group      = document.getElementById('type1-group');
const $opt2Group      = document.getElementById('type2-group');
const $opt2Wrapper    = document.getElementById('add-opt2-wrapper');
const $addTypeWrapper  = document.getElementById('add-type-wrapper');
const $tableWrap      = document.getElementById('data-table-wrap');
const $addRowBtn      = document.getElementById('add-row-btn');
const $thead          = document.getElementById('data-thead');
const $tbody          = document.getElementById('data-tbody');
const $opt1Name       = document.getElementById('opt1-name-input');
const $opt2Name       = document.getElementById('opt2-name-input');
const $opt1ValList    = document.getElementById('opt1-value-list');
const $opt1ValSection = document.getElementById('opt1-values-section');
const $opt2ValList    = document.getElementById('opt2-value-list');
const $variationsRoot    = document.getElementById('variations-root');

$tbody.addEventListener('input', function(e) {
    if (e.target.classList.contains('js-price') || e.target.classList.contains('js-cost') || e.target.classList.contains('js-addl')) {
        calcRowMetrics(e.target.closest('tr'));
    }
    if (e.target.classList.contains('js-qty')) {
        recalcProductQty();
    }
});

function createEl(tag, attrs, textContent) {
    const el = document.createElement(tag);
    if (attrs) {
        Object.keys(attrs).forEach(key => {
            if (key === 'className') {
                el.className = attrs[key];
            } else if (key.startsWith('data-')) {
                el.dataset[key.slice(5)] = attrs[key];
            } else {
                el.setAttribute(key, attrs[key]);
            }
        });
    }
    if (textContent !== undefined) el.textContent = textContent;
    return el;
}

const ICONS = {
    x: '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
    image: '<rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.09-3.09a2 2 0 0 0-2.82 0L6 21"/>',
};

function iconEl(name) {
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('class', 'icon');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '1.75');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    const shape = new DOMParser().parseFromString('<svg xmlns="' + ns + '">' + ICONS[name] + '</svg>', 'image/svg+xml').documentElement;
    while (shape.firstChild) svg.appendChild(shape.firstChild);
    return svg;
}

function removeButton(label) {
    const btn = createEl('button', { className: 'btn btn--ghost btn--row btn--icon rm', type: 'button', 'aria-label': label });
    btn.appendChild(iconEl('x'));
    return btn;
}

function createInput(className, type, value, attrs) {
    const figure = /\bjs-(qty|price|cost|addl)\b/.test(className) ? ' mono num' : (/\bjs-sku\b/.test(className) ? ' mono' : '');
    const el = createEl('input', Object.assign({ className: 'input input--row' + figure + ' ' + className, type: type || 'text' }, attrs || {}));
    el.value = value !== undefined && value !== null ? value : '';
    return el;
}

function clearChildren(el) {
    while (el.firstChild) el.removeChild(el.firstChild);
}

function comboKey(v1, v2) {
    return v1 + '|' + (v2 || '');
}

function setMode(newMode) {
    mode = newMode;
    $opt1Group.classList.toggle('pf-hide', mode === 'none');
    $opt2Group.classList.toggle('pf-hide', mode !== 'two');
    $opt2Wrapper.classList.toggle('pf-hide', mode !== 'one');
    $addTypeWrapper.classList.toggle('pf-hide', mode !== 'none');
    $tableWrap.classList.toggle('pf-hide', mode === 'none');
    $addRowBtn.classList.toggle('pf-hide', mode !== 'one');
    $opt1ValSection.classList.toggle('pf-hide', mode !== 'two');
    if (mode === 'two') renderOpt1List();
    renderTable();
    recalcProductQty();
}

function renderValueList(container, values, onRemove, onRename) {
    clearChildren(container);
    values.forEach((v, i) => {
        const row = createEl('span', { className: 'vchip' });
        const input = createInput('vchip__in js-opt-val-name', 'text', v.name, { placeholder: 'Value name', 'aria-label': (v.name || 'Value') + ' value' });
        input.addEventListener('change', () => {
            const newName = input.value.trim();
            if (newName && newName !== v.name) {
                onRename(i, v.name, newName);
            }
        });
        row.appendChild(input);
        const removeBtn = createEl('button', { className: 'vchip__x', type: 'button', 'aria-label': 'Remove ' + (v.name || 'this value') });
        removeBtn.appendChild(iconEl('x'));
        removeBtn.addEventListener('click', () => onRemove(i));
        row.appendChild(removeBtn);
        container.appendChild(row);
    });
}

function shiftComboIndices(optNum, removedIdx) {
    const updated = {};
    Object.keys(comboData).forEach(key => {
        const [i1, i2] = key.split('|').map(Number);
        if (optNum === 1 && i1 === removedIdx) return;
        if (optNum === 2 && i2 === removedIdx) return;
        const newI1 = (optNum === 1 && i1 > removedIdx) ? i1 - 1 : i1;
        const newI2 = (optNum === 2 && i2 > removedIdx) ? i2 - 1 : i2;
        updated[comboKey(newI1, newI2)] = comboData[key];
    });
    comboData = updated;
}

function renderOpt1List() {
    renderValueList($opt1ValList, opt1Values,
        (i) => {
            saveTableToState();
            opt1Values.splice(i, 1);
            shiftComboIndices(1, i);
            renderOpt1List();
            renderTable();
            recalcProductQty();
        },
        (i, oldName, newName) => {
            saveTableToState();
            opt1Values[i].name = newName;
            renderTable();
        }
    );
}

function renderOpt2List() {
    renderValueList($opt2ValList, opt2Values,
        (i) => {
            saveTableToState();
            opt2Values.splice(i, 1);
            shiftComboIndices(2, i);
            renderOpt2List();
            renderTable();
            recalcProductQty();
        },
        (i, oldName, newName) => {
            saveTableToState();
            opt2Values[i].name = newName;
            renderTable();
        }
    );
}

function addOpt1Value(name) {
    name = (name || '').trim();
    opt1Values.push({ name, sku: '', image: '', status: 1, quantity: 0, absolute_price: 0, cost_amount: 0, cost_additional: parentCostFormula().add });
    renderOpt1List();
    renderTable();
    recalcProductQty();
    const inputs = $opt1ValList.querySelectorAll('.js-opt-val-name');
    const last = inputs[inputs.length - 1];
    if (last && !name) last.focus();
}

function seedFirstColumnFromOneAxis() {
    if (Object.keys(comboData).length > 0) return;

    opt1Values.forEach((v1, i1) => {
        comboData[comboKey(i1, 0)] = {
            id: v1.id || null,
            sku: v1.sku || '',
            image: v1.image || '',
            status: v1.status === undefined ? 1 : v1.status,
            quantity: v1.quantity || 0,
            absolute_price: v1.absolute_price || 0,
            cost_amount: v1.cost_amount || 0,
            cost_additional: rowAdditional(v1),
        };
    });
}

function addOpt2Value(name) {
    name = (name || '').trim();

    if (opt2Values.length === 0) {
        saveTableToState();
        seedFirstColumnFromOneAxis();
    }

    opt2Values.push({ name });
    renderOpt2List();
    renderTable();
    recalcProductQty();
    const inputs = $opt2ValList.querySelectorAll('.js-opt-val-name');
    const last = inputs[inputs.length - 1];
    if (last && !name) last.focus();
}

function saveTableToState() {
    if (renderedMode === 'one') {
        $tbody.querySelectorAll('tr').forEach((row, i) => {
            if (i >= opt1Values.length) return;
            const nameInput = row.querySelector('.js-value-name');
            if (nameInput) opt1Values[i].name = nameInput.value.trim();
            const skuInput = row.querySelector('.js-sku');
            if (skuInput) opt1Values[i].sku = skuInput.value;
            const imgInput = row.querySelector('.js-image');
            if (imgInput) opt1Values[i].image = imgInput.value;
            const onInput = row.querySelector('.js-enabled');
            if (onInput) opt1Values[i].status = onInput.checked ? 1 : 0;
            opt1Values[i].legacyBlankSku = !!(skuInput && skuInput.dataset.legacyBlank)
                && !(skuInput.value || '').trim();
            const qtyInput = row.querySelector('.js-qty');
            if (qtyInput) opt1Values[i].quantity = parseInt(qtyInput.value || '0', 10);
            const priceInput = row.querySelector('.js-price');
            if (priceInput) opt1Values[i].absolute_price = parseFloat(priceInput.value || '0');
            const costInput = row.querySelector('.js-cost');
            if (costInput) opt1Values[i].cost_amount = parseFloat(costInput.value || '0');
            const addlInput = row.querySelector('.js-addl');
            if (addlInput) opt1Values[i].cost_additional = parseFloat(addlInput.value || '0');
        });
    } else if (renderedMode === 'two') {
        $tbody.querySelectorAll('tr').forEach(row => {
            const key = row.dataset.comboKey;
            if (!key) return;
            const comboSku = row.querySelector('.js-sku');
            comboData[key] = {
                id: (comboData[key] || {}).id || null,
                sku: comboSku.value || '',
                legacyBlankSku: !!comboSku.dataset.legacyBlank && !(comboSku.value || '').trim(),
                image: (row.querySelector('.js-image') || {}).value || '',
                status: (row.querySelector('.js-enabled') || {}).checked ? 1 : 0,
                quantity: parseInt(row.querySelector('.js-qty').value || '0', 10),
                absolute_price: parseFloat(row.querySelector('.js-price').value || '0'),
                cost_amount: parseFloat(row.querySelector('.js-cost').value || '0'),
                cost_additional: parseFloat((row.querySelector('.js-addl') || {}).value || '0'),
            };
        });
    }
}

function parentCostFormula() {
    const num = (id) => {
        const el = document.getElementById(id);
        return el ? (parseFloat(el.value) || 0) : 0;
    };
    return { pct: num('cost_percentage'), add: num('cost_additional') };
}

function costFormulaApplies() {
    const f = parentCostFormula();
    return f.pct !== 0 || f.add !== 0;
}

function rowAdditional(v) {
    const raw = v ? v.cost_additional : undefined;
    return (raw === undefined || raw === null || raw === '') ? parentCostFormula().add : (parseFloat(raw) || 0);
}

function variationUnitCost(amount, price, add) {
    const f = parentCostFormula();
    return amount + (f.pct / 100 * price) + (add || 0);
}

function parentUnitCost() {
    const num = (id) => {
        const el = document.getElementById(id);
        return el ? (parseFloat(el.value) || 0) : 0;
    };
    const f = parentCostFormula();
    return num('cost_amount') + (f.pct / 100 * num('price')) + f.add;
}

function calcRowMetrics(row) {
    const priceInput = row.querySelector('.js-price');
    const costInput  = row.querySelector('.js-cost');
    const addlInput  = row.querySelector('.js-addl');
    const price  = parseFloat(priceInput ? priceInput.value : 0) || 0;
    const amount = parseFloat(costInput ? costInput.value : 0) || 0;
    const add    = parseFloat(addlInput ? addlInput.value : 0) || 0;
    const own    = amount > 0;
    const cost   = own ? variationUnitCost(amount, price, add) : parentUnitCost();
    const profit = price - cost;
    const margin = price > 0 ? (profit / price * 100) : 0;
    const markup = cost > 0 ? (profit / cost * 100) : 0;
    const cls    = profit >= 0 ? '' : 'fm-neg';

    const profitEl = row.querySelector('.js-profit');
    if (profitEl) {
        profitEl.textContent = profit.toFixed(2);
        profitEl.className = ('fm-num js-profit ' + cls).trim();
    }
    const marginEl = row.querySelector('.js-margin');
    if (marginEl) {
        marginEl.textContent = margin.toFixed(1) + '%';
        marginEl.className = ('fm-num js-margin ' + cls).trim();
    }
    const markupEl = row.querySelector('.js-markup');
    if (markupEl) {
        markupEl.textContent = markup.toFixed(1) + '%';
        markupEl.className = ('fm-num js-markup ' + cls).trim();
    }

    const unitEl = row.querySelector('.js-unitcost');
    if (unitEl) {
        const applies = own ? (parentCostFormula().pct !== 0 || add !== 0) : cost > 0;
        unitEl.classList.toggle('pf-hide', !applies);
        clearChildren(unitEl);
        if (applies) {
            unitEl.appendChild(document.createTextNode('= ' + cost.toFixed(2)));
            if (!own) unitEl.appendChild(createEl('span', { className: 'fm-vars__unit-why' }, 'the product\u2019s'));
        }
    }
}

function buildAdditionalCell(add, rowName, idx) {
    const td = document.createElement('td');
    const input = createInput('js-addl', 'number', add || 0, {
        step: '0.01',
        'aria-label': labelFor('Additional cost', rowName, idx),
    });
    applyCostLock(input);
    td.appendChild(input);
    return td;
}

function applyCostLock(input) {
    if (variationCostLocked) {
        input.setAttribute('readonly', 'readonly');
        input.setAttribute('tabindex', '-1');
    } else {
        input.removeAttribute('readonly');
        input.removeAttribute('tabindex');
    }
}

(function bindVariationCostLock() {
    const btn = document.getElementById('vars-cost-override-btn');
    const note = document.getElementById('vars-cost-lock-note');
    if (!btn) return;

    const applyAll = () => $tbody.querySelectorAll('.js-cost, .js-addl').forEach(applyCostLock);

    btn.addEventListener('click', () => {
        if (variationCostLocked) {
            window.confirmModal('Variation cost is normally set when a purchase order is received. Edit it by hand anyway?').then((ok) => {
                if (!ok) return;
                variationCostLocked = false;
                applyAll();
                if (note) note.textContent = 'Editing by hand. Saving will overwrite the purchase-order figures.';
                btn.textContent = 'Lock';
            });
        } else {
            variationCostLocked = true;
            applyAll();
            if (note) note.textContent = 'Cost and Additional are set when a purchase order is received.';
            btn.textContent = 'Edit by hand';
        }
    });
})();

let costCellSeq = 0;
function buildCostCell(amount, rowName, idx) {
    const td = document.createElement('td');
    const unitId = 'vcost-' + (costCellSeq++);

    const input = createInput('js-cost', 'number', amount || 0, {
        step: '0.01',
        'aria-label': labelFor('Cost', rowName, idx),
        'aria-describedby': unitId,
    });
    applyCostLock(input);
    td.appendChild(input);

    const unit = createEl('span', { className: 'fm-vars__unit js-unitcost pf-hide', id: unitId });
    td.appendChild(unit);

    return td;
}

function bindRowEvents(tr) {
    const priceEl = tr.querySelector('.js-price');
    const costEl  = tr.querySelector('.js-cost');
    const addlEl  = tr.querySelector('.js-addl');
    const qtyEl   = tr.querySelector('.js-qty');
    const recalcPrice = () => calcRowMetrics(tr);
    const recalcQty = () => recalcProductQty();
    if (priceEl) { priceEl.addEventListener('input', recalcPrice); priceEl.addEventListener('change', recalcPrice); }
    if (costEl)  { costEl.addEventListener('input', recalcPrice); costEl.addEventListener('change', recalcPrice); }
    if (addlEl)  { addlEl.addEventListener('input', recalcPrice); addlEl.addEventListener('change', recalcPrice); }
    if (qtyEl)   { qtyEl.addEventListener('input', recalcQty); qtyEl.addEventListener('change', recalcQty); }
}

function buildHeaderRow(is2) {
    const tr = document.createElement('tr');

    const th = (cls, text) => createEl('th', { className: cls, scope: 'col' }, text);

    tr.appendChild(th('fm-vcol-img', 'Image'));
    if (is2) {
        tr.appendChild(th('fm-vcol-opt', $opt1Name.value || 'Variation 1'));
        tr.appendChild(th('fm-vcol-opt', $opt2Name.value || 'Variation 2'));
    } else {
        tr.appendChild(th('fm-vcol-name', 'Value'));
    }
    tr.appendChild(th('fm-vcol-sku', 'SKU'));
    tr.appendChild(th('fm-vcol-qty num', 'Stock'));
    tr.appendChild(th('fm-vcol-price num', 'Price'));
    tr.appendChild(th('fm-vcol-cost num', 'Cost'));
    tr.appendChild(th('fm-vcol-addl num', 'Additional'));
    tr.appendChild(th('fm-vcol-on center', 'For sale'));
    const thAct = th('fm-vcol-act', '');
    thAct.appendChild(createEl('span', { className: 'sr-only' }, 'Row actions'));
    tr.appendChild(thAct);
    return tr;
}

function labelFor(column, rowName, idx) {
    const who = (rowName && String(rowName).trim())
        ? String(rowName).trim()
        : ('value ' + ((idx || 0) + 1));

    return column + ' for ' + who;
}

function buildStatusCell(enabled, rowName, idx) {
    const td = createEl('td', { className: 'fm-vcol-on center' });

    const label = createEl('label', { className: 'switch' });

    const input = createEl('input', {
        type: 'checkbox',
        role: 'switch',
        className: 'js-enabled',
        'aria-label': labelFor('Offered for sale', rowName, idx),
    });
    input.checked = enabled !== false && enabled !== 0 && enabled !== '0';

    label.appendChild(input);
    label.appendChild(createEl('span', { className: 'switch__track', 'aria-hidden': 'true' }));
    td.appendChild(label);

    return td;
}

function buildImageCell(imagePath, rowName, idx) {
    const td = createEl('td', { className: 'fm-vcol-img' });

    const hidden = createEl('input', { type: 'hidden', className: 'js-image' });
    hidden.value = imagePath || '';
    td.appendChild(hidden);

    const wrap = createEl('span', { className: 'vphoto-wrap' });
    const btn = createEl('button', {
        type: 'button',
        className: 'vphoto',
        'aria-haspopup': 'dialog',
    });
    btn.appendChild(iconEl('image'));

    const img = createEl('img', { alt: '', loading: 'lazy' });

    img.addEventListener('error', () => {
        if (img.parentNode) btn.removeChild(img);
        btn.classList.remove('vphoto--img');
    });
    const clear = createEl('button', {
        type: 'button',
        className: 'vphoto__clear',
        'aria-label': 'Use the product image instead',
    });
    clear.appendChild(iconEl('x'));

    function paint() {
        const own = hidden.value;
        const src = own || (window.pimPrimaryImage || '');

        if (src) {
            img.src = src.indexOf('/') === 0 || src.indexOf('http') === 0
                ? src
                : ('/storage/' + src.replace(/^\/+/, ''));
            img.classList.toggle('is-inherited', !own);
            if (!img.parentNode) btn.appendChild(img);
        } else if (img.parentNode) {
            btn.removeChild(img);
        }

        btn.classList.toggle('vphoto--img', !!src);
        const who = (rowName && String(rowName).trim())
            ? String(rowName).trim()
            : ('value ' + ((idx || 0) + 1));
        btn.setAttribute('aria-label', own
            ? 'Change the image for ' + who
            : 'Choose an image for ' + who + '. It currently uses the product image.');
        clear.hidden = !own;
    }

    btn.addEventListener('click', () => {
        if (typeof window.pimPickOne !== 'function') return;
        window.pimPickOne((picked) => {
            hidden.value = (picked && picked.path) || '';
            paint();
            syncVariationFields();
        });
    });

    clear.addEventListener('click', (e) => {
        e.stopPropagation();
        hidden.value = '';
        paint();
        syncVariationFields();
    });

    wrap.appendChild(btn);
    wrap.appendChild(clear);
    td.appendChild(wrap);
    paint();

    document.addEventListener('pim:primary-changed', () => {
        if (!hidden.value) paint();
    });

    return td;
}

function buildComboRow(i1, i2, v1Name, v2Name, data) {
    const tr = document.createElement('tr');
    tr.dataset.comboKey = comboKey(i1, i2);

    const rowName = [v1Name, v2Name].filter(Boolean).join(', ');
    tr.appendChild(buildImageCell(data.image, rowName, i1));

    const td1 = createEl('td', { className: 'fm-vcol-value' }, v1Name);
    const td2 = createEl('td', { className: 'fm-vcol-value' }, v2Name);
    tr.appendChild(td1);
    tr.appendChild(td2);

    const tdSku   = document.createElement('td');
    const skuCombo = createInput('js-sku', 'text', data.sku,
        { 'aria-label': labelFor('SKU', rowName, i1) });
    if (data.legacyBlankSku) skuCombo.dataset.legacyBlank = '1';
    tdSku.appendChild(skuCombo);
    tr.appendChild(tdSku);

    const tdQty   = document.createElement('td');
    tdQty.appendChild(createInput('js-qty', 'number', data.quantity,
        { 'aria-label': labelFor('Quantity', rowName, i1) }));
    tr.appendChild(tdQty);

    const tdPrice = document.createElement('td');
    tdPrice.appendChild(createInput('js-price', 'number', data.absolute_price,
        { step: '0.01', 'aria-label': labelFor('Price', rowName, i1) }));
    tr.appendChild(tdPrice);

    tr.appendChild(buildCostCell(data.cost_amount, rowName, i1));
    tr.appendChild(buildAdditionalCell(rowAdditional(data), rowName, i1));

    tr.appendChild(buildStatusCell(data.status, rowName, i1));

    tr.appendChild(createEl('td', { className: 'col-menu' }));

    bindRowEvents(tr);
    calcRowMetrics(tr);
    return tr;
}

function buildOneOptRow(v, idx) {
    const tr = document.createElement('tr');
    tr.dataset.rowIdx = idx;

    tr.appendChild(buildImageCell(v.image, v.name, idx));

    const tdName = document.createElement('td');
    const nameInput = createInput('js-value-name', 'text', v.name, {
        placeholder: 'Value name',
        'aria-label': labelFor('Variation value name', v.name, idx),
    });
    tdName.appendChild(nameInput);
    tr.appendChild(tdName);

    const tdSku = document.createElement('td');
    const skuOne = createInput('js-sku', 'text', v.sku || '',
        { 'aria-label': labelFor('SKU', v.name, idx) });
    if (v.legacyBlankSku) skuOne.dataset.legacyBlank = '1';
    tdSku.appendChild(skuOne);
    tr.appendChild(tdSku);

    const tdQty = document.createElement('td');
    tdQty.appendChild(createInput('js-qty', 'number', v.quantity || 0,
        { 'aria-label': labelFor('Quantity', v.name, idx) }));
    tr.appendChild(tdQty);

    const tdPrice = document.createElement('td');
    tdPrice.appendChild(createInput('js-price', 'number', v.absolute_price || 0,
        { step: '0.01', 'aria-label': labelFor('Price', v.name, idx) }));
    tr.appendChild(tdPrice);

    tr.appendChild(buildCostCell(v.cost_amount, v.name, idx));
    tr.appendChild(buildAdditionalCell(rowAdditional(v), v.name, idx));

    tr.appendChild(buildStatusCell(v.status, v.name, idx));

    const tdActions = document.createElement('td');
    tdActions.className = 'col-menu';
    const removeBtn = removeButton(labelFor('Remove', v.name, idx));
    removeBtn.addEventListener('click', () => {
        saveTableToState();
        opt1Values.splice(idx, 1);
        renderTable();
        recalcProductQty();
    });
    tdActions.appendChild(removeBtn);
    tr.appendChild(tdActions);

    bindRowEvents(tr);
    calcRowMetrics(tr);
    return tr;
}

function renderTable() {
    saveTableToState();
    clearChildren($thead);
    clearChildren($tbody);

    if (opt1Values.length === 0) {
        renderedMode = mode === 'one' ? 'one' : 'none';

        if (mode === 'one') {
            $tableWrap.classList.remove('pf-hide');
            $thead.appendChild(buildHeaderRow(false));
        } else {
            $tableWrap.classList.add('pf-hide');
        }
        syncVariationFields();
        return;
    }

    $tableWrap.classList.remove('pf-hide');

    const is2 = mode === 'two' && opt2Values.length > 0;

    $thead.appendChild(buildHeaderRow(is2));

    if (is2) {
        opt1Values.forEach((v1, i1) => {
            opt2Values.forEach((v2, i2) => {
                const key = comboKey(i1, i2);
                const d = comboData[key] || { sku: '', image: '', status: 1, quantity: 0, absolute_price: 0, cost_amount: 0 };
                $tbody.appendChild(buildComboRow(i1, i2, v1.name, v2.name, d));
            });
        });
    } else {
        opt1Values.forEach((v, idx) => {
            $tbody.appendChild(buildOneOptRow(v, idx));
        });
    }

    renderedMode = is2 ? 'two' : 'one';
    syncVariationFields();
}

function syncVariationFields() {
    beforeSubmit();
    const owner = $variationsRoot.closest('form');
    if (owner) owner.dispatchEvent(new Event('change', { bubbles: true }));
}

$variationsRoot.addEventListener('input', () => beforeSubmit());
$variationsRoot.addEventListener('change', (e) => { if (e.isTrusted) beforeSubmit(); });

function recalcProductQty() {
    const qtyInput = document.getElementById('product_quantity') || document.querySelector('input[name="quantity"]');
    if (!qtyInput) return;
    const hint = document.getElementById('qty_hint');

    if (mode !== 'none' && opt1Values.length > 0) {
        let total = 0;
        $tbody.querySelectorAll('.js-qty').forEach(el => {
            const v = parseInt(el.value || '0', 10);
            if (!isNaN(v)) total += v;
        });
        qtyInput.readOnly = true;
        qtyInput.value = total;
        qtyInput.title = 'Worked out from the variation quantities';
        if (hint) hint.classList.remove('pf-hide');
    } else {
        qtyInput.readOnly = false;
        qtyInput.title = '';
        if (hint) hint.classList.add('pf-hide');
    }
    const affix = qtyInput.closest('.affix');
    if (affix) affix.classList.toggle('affix--ro', qtyInput.readOnly);
    qtyInput.dispatchEvent(new Event('change', { bubbles: true }));
}

function beforeSubmit() {
    $variationsRoot.querySelectorAll('input[data-gen]').forEach(el => el.remove());

    if (mode === 'none' || opt1Values.length === 0) return;

    const addHidden = (name, value) => {
        const el = createEl('input', { type: 'hidden', name: name, 'data-gen': '1' });
        el.value = value;
        $variationsRoot.appendChild(el);
    };

    const opt1Name = $opt1Name.value.trim();
    if (!opt1Name) return;

    if (mode === 'two' && opt2Values.length > 0) {
        const opt2Name = $opt2Name.value.trim();
        if (!opt2Name) return;

        addHidden('type1_name', opt1Name);
        addHidden('type2_name', opt2Name);

        opt1Values.forEach((v, i) => addHidden('type1_values[' + i + ']', v.name));
        opt2Values.forEach((v, i) => addHidden('type2_values[' + i + ']', v.name));

        const comboRows = $tbody.querySelectorAll('tr[data-combo-key]');
        let ci = 0;
        comboRows.forEach(row => {
            const parts = row.dataset.comboKey.split('|').map(Number);
            const stored = (comboData[row.dataset.comboKey] || {}).id;
            if (stored) addHidden('combinations[' + ci + '][id]', stored);
            addHidden('combinations[' + ci + '][opt1]', opt1Values[parts[0]] ? opt1Values[parts[0]].name : '');
            addHidden('combinations[' + ci + '][opt2]', opt2Values[parts[1]] ? opt2Values[parts[1]].name : '');
            addHidden('combinations[' + ci + '][sku]', (row.querySelector('.js-sku') || {}).value || '');
            addHidden('combinations[' + ci + '][image]', (row.querySelector('.js-image') || {}).value || '');
            addHidden('combinations[' + ci + '][status]', (row.querySelector('.js-enabled') || {}).checked ? 1 : 0);
            addHidden('combinations[' + ci + '][quantity]', (row.querySelector('.js-qty') || {}).value || 0);
            addHidden('combinations[' + ci + '][absolute_price]', (row.querySelector('.js-price') || {}).value || 0);
            addHidden('combinations[' + ci + '][cost_amount]', (row.querySelector('.js-cost') || {}).value || 0);
            addHidden('combinations[' + ci + '][cost_additional]', (row.querySelector('.js-addl') || {}).value || 0);
            ci++;
        });
    } else {
        addHidden('variation_type_name', opt1Name);

        const rows = $tbody.querySelectorAll('tr');
        rows.forEach((row, idx) => {
            const nameInput = row.querySelector('.js-value-name');
            const name = nameInput ? nameInput.value.trim() : '';
            if (!name) return;

            addHidden('values[' + idx + '][name]', name);
            addHidden('values[' + idx + '][sku]', (row.querySelector('.js-sku') || {}).value || '');
            addHidden('values[' + idx + '][image]', (row.querySelector('.js-image') || {}).value || '');
            addHidden('values[' + idx + '][status]', (row.querySelector('.js-enabled') || {}).checked ? 1 : 0);
            addHidden('values[' + idx + '][quantity]', (row.querySelector('.js-qty') || {}).value || 0);
            addHidden('values[' + idx + '][absolute_price]', (row.querySelector('.js-price') || {}).value || 0);
            addHidden('values[' + idx + '][cost_amount]', (row.querySelector('.js-cost') || {}).value || 0);
            addHidden('values[' + idx + '][cost_additional]', (row.querySelector('.js-addl') || {}).value || 0);

            if (idx < opt1Values.length && opt1Values[idx].id) {
                addHidden('values[' + idx + '][id]', opt1Values[idx].id);
            }
            if (idx < opt1Values.length && opt1Values[idx].variation_value_id) {
                addHidden('values[' + idx + '][variation_value_id]', opt1Values[idx].variation_value_id);
            }
        });
    }
}

document.getElementById('add-type-btn').addEventListener('click', () => {
    setMode('one');
    $opt1Name.focus();
});

document.getElementById('remove-opt1-btn').addEventListener('click', () => {
    const wipe = () => {
        opt1Values = [];
        opt2Values = [];
        comboData = {};
        renderOpt1List();
        renderOpt2List();
        $opt1Name.value = '';
        $opt2Name.value = '';
        setMode('none');
    };

    const rows = $tbody.querySelectorAll('tr').length;

    if (rows === 0 || typeof window.confirmModal !== 'function') {
        wipe();
        return;
    }

    const label = ($opt1Name.value || '').trim() || 'this variation';

    window.confirmModal(
        'Remove ' + label + '? Its ' + rows + (rows === 1 ? ' row' : ' rows')
        + ', with their SKUs, stock, prices and images, are deleted when you save.',
        document.getElementById('remove-opt1-btn')
    ).then((ok) => { if (ok) wipe(); });
});

document.getElementById('add-opt2-btn').addEventListener('click', () => {
    const existing = opt1Values.length;

    if (existing === 0 || typeof window.confirmModal !== 'function') {
        setMode('two');
        $opt2Name.focus();
        return;
    }

    window.confirmModal(
        'Add a second variation? Your ' + existing + ' value' + (existing === 1 ? '' : 's')
        + ' become combinations of the two. The first column keeps its SKU, stock and price;'
        + ' the new combinations start empty.',
        document.getElementById('add-opt2-btn')
    ).then((ok) => {
        if (!ok) return;
        setMode('two');
        $opt2Name.focus();
    });
});

document.getElementById('remove-opt2-btn').addEventListener('click', () => {
    const dropped = Math.max(0, $tbody.querySelectorAll('tr').length - opt1Values.length);

    if (dropped > 0 && typeof window.confirmModal === 'function') {
        const label = ($opt2Name.value || '').trim() || 'the second variation';

        window.confirmModal(
            'Remove ' + label + '? The first column keeps its SKUs, stock and prices; '
            + dropped + (dropped === 1 ? ' other combination is' : ' other combinations are')
            + ' deleted when you save.',
            document.getElementById('remove-opt2-btn')
        ).then((ok) => { if (ok) removeSecondAxis(); });
        return;
    }

    removeSecondAxis();
});

function removeSecondAxis() {
    saveTableToState();
    opt1Values.forEach((v1, i1) => {
        const first = comboData[comboKey(i1, 0)];
        if (!first) return;

        const firstIsEmpty = !first.sku
            && !Number(first.quantity)
            && !Number(first.absolute_price)
            && !Number(first.cost_amount);

        const valueHasData = !!v1.sku
            || !!Number(v1.quantity)
            || !!Number(v1.absolute_price)
            || !!Number(v1.cost_amount);

        if (firstIsEmpty && valueHasData) return;

        v1.id = first.id || null;
        v1.sku = first.sku || '';
        v1.image = first.image || '';
        v1.status = first.status === undefined ? 1 : first.status;
        v1.quantity = first.quantity || 0;
        v1.absolute_price = first.absolute_price || 0;
        v1.cost_amount = first.cost_amount || 0;
    });
    opt2Values = [];
    renderOpt2List();
    $opt2Name.value = '';
    comboData = {};
    setMode('one');
}

$addRowBtn.addEventListener('click', () => {
    saveTableToState();
    opt1Values.push({ name: '', sku: '', image: '', status: 1, quantity: 0, absolute_price: 0, cost_amount: 0 });
    renderTable();
    const rows = $tbody.querySelectorAll('tr');
    const lastRow = rows[rows.length - 1];
    if (lastRow) {
        const nameInput = lastRow.querySelector('.js-value-name');
        if (nameInput) nameInput.focus();
    }
    recalcProductQty();
});

function handleAddOpt1() {
    const input = document.getElementById('opt1-new-value');
    addOpt1Value(input.value);
    input.value = '';
    input.focus();
}
document.getElementById('opt1-add-value-btn').addEventListener('click', handleAddOpt1);
document.getElementById('opt1-new-value').addEventListener('keydown', e => {
    if (e.key === 'Enter') { e.preventDefault(); handleAddOpt1(); }
});

function handleAddOpt2() {
    const input = document.getElementById('opt2-new-value');
    addOpt2Value(input.value);
    input.value = '';
    input.focus();
}
document.getElementById('opt2-add-value-btn').addEventListener('click', handleAddOpt2);
document.getElementById('opt2-new-value').addEventListener('keydown', e => {
    if (e.key === 'Enter') { e.preventDefault(); handleAddOpt2(); }
});

const form = $variationsRoot.closest('form');
if (form) {
    const $variationsError = document.getElementById('variations-error');

    function showOptError(messages) {
        const tab = document.getElementById('product-tab-variations');
        if (tab && tab.getAttribute('aria-selected') !== 'true') tab.click();
        $variationsError.textContent = '';
        messages.forEach(m => {
            const div = document.createElement('div');
            div.textContent = m;
            $variationsError.appendChild(div);
        });
        $variationsError.classList.remove('pf-hide');
        $variationsError.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    function showOptNotice(message) {
        $variationsError.textContent = '';
        const div = createEl('div', { className: 'fm-note--soft' }, message);
        $variationsError.appendChild(div);
        $variationsError.classList.remove('pf-hide');
    }

    function clearOptError() {
        $variationsError.textContent = '';
        $variationsError.classList.add('pf-hide');
        $tbody.querySelectorAll('.input-error').forEach(el => el.classList.remove('input-error'));
        $opt1Name.classList.remove('input-error');
        $opt2Name.classList.remove('input-error');
    }

    const checkSkusUrl = @json(route('products.check_skus'));
    const excludeProductId = {{ isset($product) ? (int) $product->product_id : 0 }};

    function submitPastThisListener() {
        beforeSubmit();

        if (form.requestSubmit) {
            form._variationsValidated = true;

            setTimeout(() => form.requestSubmit(), 0);
            return;
        }

        form.submit();
    }

    form.addEventListener('submit', (e) => {
        if (form._variationsValidated) {
            form._variationsValidated = false;
            return;
        }

        recalcProductQty();
        clearOptError();

        if (mode === 'none') {
            beforeSubmit();
            return;
        }

        e.preventDefault();

        const errors = [];
        const seenSkus = {};
        const parentSku = (form.querySelector('input[name="sku"]') || {}).value || '';
        const parentSkuLower = parentSku.trim().toLowerCase();
        let firstBadInput = null;
        const allSkus = [];

        if (!$opt1Name.value.trim()) {
            errors.push('Variation 1 name is required.');
            $opt1Name.classList.add('input-error');
            if (!firstBadInput) firstBadInput = $opt1Name;
        }
        if (mode === 'two' && !$opt2Name.value.trim()) {
            errors.push('Variation 2 name is required.');
            $opt2Name.classList.add('input-error');
            if (!firstBadInput) firstBadInput = $opt2Name;
        }

        if (mode === 'two' && $opt1Name.value.trim() && $opt2Name.value.trim()
            && $opt1Name.value.trim().toLowerCase() === $opt2Name.value.trim().toLowerCase()) {
            errors.push('Variation 1 and Variation 2 cannot have the same name.');
            $opt2Name.classList.add('input-error');
            if (!firstBadInput) firstBadInput = $opt2Name;
        }

        if (opt1Values.length === 0) {
            errors.push('Variation 1 must have at least one value.');
        }
        if (mode === 'two' && opt2Values.length === 0) {
            errors.push('Variation 2 must have at least one value.');
        }

        const seen1 = {};
        opt1Values.forEach(v => {
            const lower = (v.name || '').trim().toLowerCase();
            if (lower && seen1[lower]) {
                errors.push('Duplicate value name "' + v.name.trim() + '" in Variation 1.');
            }
            if (lower) seen1[lower] = true;
        });

        if (mode === 'two') {
            const seen2 = {};
            opt2Values.forEach(v => {
                const lower = (v.name || '').trim().toLowerCase();
                if (lower && seen2[lower]) {
                    errors.push('Duplicate value name "' + v.name.trim() + '" in Variation 2.');
                }
                if (lower) seen2[lower] = true;
            });
        }

        const skuInputMap = {};
        let legacyBlankCount = 0;
        $tbody.querySelectorAll('tr').forEach(row => {
            const nameInput = row.querySelector('.js-value-name');
            const skuInput = row.querySelector('.js-sku');
            const name = nameInput ? nameInput.value.trim() : '';
            const sku = skuInput ? skuInput.value.trim() : '';

            if (nameInput && !name) {
                nameInput.classList.add('input-error');
                if (!firstBadInput) firstBadInput = nameInput;
            }

            if (skuInput && !sku) {
                if (skuInput.dataset.legacyBlank) {
                    legacyBlankCount++;
                } else {
                    skuInput.classList.add('input-error');
                    if (!firstBadInput) firstBadInput = skuInput;
                }
            }

            if (sku) {
                const skuLower = sku.toLowerCase();
                if (parentSkuLower && skuLower === parentSkuLower) {
                    errors.push('SKU "' + sku + '" is already used as this product\'s parent SKU.');
                    if (skuInput) skuInput.classList.add('input-error');
                    if (!firstBadInput) firstBadInput = skuInput;
                } else if (seenSkus[skuLower]) {
                    errors.push('Duplicate SKU "' + sku + '" within this product\'s variations.');
                    if (skuInput) skuInput.classList.add('input-error');
                    if (!firstBadInput) firstBadInput = skuInput;
                } else {
                    allSkus.push(sku);
                    skuInputMap[skuLower] = skuInput;
                }
                seenSkus[skuLower] = true;
            }
        });

        if ($tbody.querySelectorAll('.js-value-name.input-error').length > 0) {
            errors.unshift('All variation values must have a name.');
        }
        if ($tbody.querySelectorAll('.js-sku.input-error').length > 0 && !errors.some(e => e.includes('SKU'))) {
            const missing = $tbody.querySelectorAll('.js-sku.input-error').length;
            errors.push(missing === 1
                ? 'One new variation needs an SKU.'
                : missing + ' new variations need an SKU.');
        }

        if (errors.length > 0) {
            showOptError(errors);
            if (firstBadInput) firstBadInput.focus();
            return;
        }

        if (legacyBlankCount > 0) {
            showOptNotice(legacyBlankCount === 1
                ? 'One variation has no SKU. It will not map to a listing.'
                : legacyBlankCount + ' variations have no SKU. They will not map to listings.');
        }

        if (allSkus.length === 0) {
            submitPastThisListener();
            return;
        }

        const body = new FormData();
        allSkus.forEach(s => body.append('skus[]', s));
        if (excludeProductId) body.append('exclude_product_id', excludeProductId);
        body.append('_token', form.querySelector('input[name="_token"]').value);

        fetch(checkSkusUrl, { method: 'POST', body: body })
            .then(r => r.json())
            .then(data => {
                const taken = data.taken || {};
                const remoteErrors = [];
                let remoteBad = null;
                for (const [key, type] of Object.entries(taken)) {
                    const input = skuInputMap[key];
                    const label = type === 'variation_value' ? "another product's variation value" : 'another product';
                    remoteErrors.push('SKU "' + (input ? input.value.trim() : key) + '" is already used by ' + label + '.');
                    if (input) { input.classList.add('input-error'); if (!remoteBad) remoteBad = input; }
                }
                if (remoteErrors.length > 0) {
                    showOptError(remoteErrors);
                    if (remoteBad) remoteBad.focus();
                    return;
                }
                submitPastThisListener();
            })
            .catch(() => {
                submitPastThisListener();
            });
    });
}

if (EXISTING_TYPE) {
    EXISTING_VALUES.forEach(v => {
        opt1Values.push({
            id: v.id || null,
            name: v.variation_value_name || v.name,
            variation_value_id: v.variation_value_id,
            sku: v.sku || '',
            legacyBlankSku: !String(v.sku || '').trim(),
            status: v.status === undefined ? 1 : Number(v.status),
            image: v.image || '',
            quantity: v.quantity || 0,
            absolute_price: parseFloat(v.absolute_price) || 0,
            cost_amount: parseFloat(v.cost_amount) || 0,
            cost_additional: parseFloat(v.cost_additional) || 0,
        });
    });

    $opt1Name.value = EXISTING_TYPE.variation_type_name || EXISTING_TYPE.name || '';

    if (EXISTING_TYPE2) {
        EXISTING_VALUES2.forEach(v => {
            opt2Values.push({ name: v.variation_value_name || v.name, variation_value_id: v.variation_value_id });
        });
        $opt2Name.value = EXISTING_TYPE2.variation_type_name || EXISTING_TYPE2.name || '';
        renderOpt1List();
        renderOpt2List();

        if (EXISTING_COMBOS.length > 0) {
            EXISTING_COMBOS.forEach(c => {
                const i1 = opt1Values.findIndex(v => v.name === c.opt1_name);
                const i2 = opt2Values.findIndex(v => v.name === c.opt2_name);
                if (i1 >= 0 && i2 >= 0) {
                    comboData[comboKey(i1, i2)] = {
                        id: c.id || null,
                        sku: c.sku || '',
                        legacyBlankSku: !String(c.sku || '').trim(),
                        status: c.status === undefined ? 1 : Number(c.status),
                        image: c.image || '',
                        quantity: c.quantity || 0,
                        absolute_price: parseFloat(c.absolute_price) || 0,
                        cost_amount: parseFloat(c.cost_amount) || 0,
                        cost_additional: parseFloat(c.cost_additional) || 0,
                    };
                }
            });
        }
        setMode('two');
    } else {
        setMode('one');
    }
} else {
    recalcProductQty();
}

function refreshCostFormula() {
    const note = document.getElementById('vars-cost-note');
    const { pct, add } = parentCostFormula();
    const applies = pct !== 0 || add !== 0;

    if (note) {
        note.classList.toggle('pf-hide', !applies);
        if (applies) {
            const parts = [];
            if (pct !== 0) parts.push('this product\u2019s ' + pct + '% cost share');
            if (add !== 0) parts.push('its own additional cost, which starts at the product\u2019s ' + add);
            note.textContent = 'Cost is what you pay per unit. Every variation also carries '
                + parts.join(' and ')
                + ', so the figure under each amount is what the unit really costs. A variation with no cost of its own costs what the product costs.';
        } else {
            note.textContent = '';
        }
    }

    $tbody.querySelectorAll('tr').forEach(calcRowMetrics);
}

['cost_percentage', 'cost_additional'].forEach((id) => {
    const el = document.getElementById(id);
    if (!el) return;
    el.addEventListener('input', refreshCostFormula);
    el.addEventListener('change', refreshCostFormula);
});

refreshCostFormula();

@if($errors->has('variation_sku'))
(function() {
    const errorBySku = @json(
        collect($errors->get('variation_sku'))->mapWithKeys(function($msg) {
            if (preg_match('/SKU "([^"]+)"/', $msg, $m)) return [strtolower($m[1]) => $msg];
            return [];
        })
    );
    if (!Object.keys(errorBySku).length) return;
    const skuInputs = document.querySelectorAll('#data-table .js-sku');
    skuInputs.forEach(input => {
        const msg = errorBySku[input.value.trim().toLowerCase()];
        if (msg) {
            input.classList.add('input-error');
            const errDiv = document.createElement('div');
            errDiv.className = 'fm-error';
            errDiv.textContent = msg;
            input.parentNode.appendChild(errDiv);
        }
    });
})();
@endif
</script>
@endpush
