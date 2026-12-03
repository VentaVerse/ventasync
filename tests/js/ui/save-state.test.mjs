import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fieldEntries, samePicture, retakePart, retakeName, whenDrawn } from '../../../resources/js/ui/save-state.js';

function field(name, value, opts = {}) {
    return {
        tagName: (opts.tag || 'input').toUpperCase(),
        type: opts.type || 'text',
        name,
        value,
        checked: Boolean(opts.checked),
        disabled: Boolean(opts.disabled),
        part: opts.part || null,
        ignored: Boolean(opts.ignored),
        closest(selector) {
            if (selector === '[data-savebar-ignore]') return this.ignored ? {} : null;
            if (selector === '[data-savebar-part]') return this.part ? { getAttribute: () => this.part } : null;
            return null;
        },
        getAttribute() { return null; },
    };
}

function form(elements) {
    return { elements };
}

test('only named fields count; the token, buttons, unchecked boxes and ignored fields do not', () => {
    const entries = fieldEntries(form([
        field('_token', 'abc', { type: 'hidden' }),
        field('', 'typed', { type: 'search' }),
        field('q', 'typed', { type: 'search', ignored: true }),
        field('name', 'Fuel'),
        field('status', '1', { type: 'checkbox', checked: false }),
        field('save', '1', { tag: 'button', type: 'submit' }),
        field('off', 'x', { disabled: true }),
        field('rows[0][qty]', '2', { part: 'rows' }),
    ]));

    assert.deepEqual(entries, [
        { part: '', text: 'name=Fuel' },
        { part: 'rows', text: 'rows[0][qty]=2' },
    ]);
});

test('a value changed and changed back is the same picture again', () => {
    const name = field('name', 'Fuel');
    const f = form([name]);
    const loaded = fieldEntries(f);

    name.value = 'Fuel and oil';
    assert.equal(samePicture(fieldEntries(f), loaded), false);
    name.value = 'Fuel';
    assert.equal(samePicture(fieldEntries(f), loaded), true);
});

test('typing in an ignored search box inside the form leaves it clean', () => {
    const search = field('q', '', { type: 'search', ignored: true });
    const f = form([field('name', 'Fuel'), search]);
    const loaded = fieldEntries(f);

    search.value = 'courier';
    assert.equal(samePicture(fieldEntries(f), loaded), true);
});

test('rows a page draws after the first picture are clean once the part is taken again', () => {
    const elements = [field('category', '12')];
    const f = form(elements);
    let loaded = fieldEntries(f);

    elements.push(field('attributes[color]', 'Red', { part: 'attributes' }), field('attributes[size]', 'M', { part: 'attributes' }));
    assert.equal(samePicture(fieldEntries(f), loaded), false, 'drawn rows differ from the first picture');

    loaded = retakePart(loaded, fieldEntries(f), 'attributes');
    assert.equal(samePicture(fieldEntries(f), loaded), true);

    elements[0].value = '13';
    assert.equal(samePicture(fieldEntries(f), loaded), false, 'a field outside the part still counts');
});

test('taking a part again keeps a change outside it', () => {
    const cat = field('category', '12');
    const elements = [cat, field('logistic_ids[]', '1', { type: 'checkbox', checked: true, part: 'couriers' })];
    const f = form(elements);
    let loaded = fieldEntries(f);

    cat.value = '99';
    elements.push(field('logistic_ids[]', '2', { type: 'checkbox', checked: true, part: 'couriers' }));
    loaded = retakePart(loaded, fieldEntries(f), 'couriers');
    assert.equal(samePicture(fieldEntries(f), loaded), false);
    cat.value = '12';
    assert.equal(samePicture(fieldEntries(f), loaded), true);
});

test('order counts within a part', () => {
    const a = [{ part: '', text: 'ids[]=1' }, { part: '', text: 'ids[]=2' }];
    const b = [{ part: '', text: 'ids[]=2' }, { part: '', text: 'ids[]=1' }];
    assert.equal(samePicture(a, b), false);
});

test('a rebase by name takes only that field again', () => {
    const loaded = [{ part: '', text: 'description=<p>a</p>' }, { part: '', text: 'name=Fuel' }];
    const now = [{ part: '', text: 'description=<p>a</p>\n' }, { part: '', text: 'name=Oil' }];
    const next = retakeName(loaded, now, 'description');
    assert.deepEqual(next, [{ part: '', text: 'description=<p>a</p>\n' }, { part: '', text: 'name=Fuel' }]);
});

test('the picture waits for DOMContentLoaded, then a frame, then a task', async () => {
    const order = [];
    const listeners = {};
    const doc = { readyState: 'loading', addEventListener(type, fn) { listeners[type] = fn; } };
    const win = {
        requestAnimationFrame(cb) { order.push('frame'); setTimeout(cb, 0); },
        setTimeout(cb, ms) { return setTimeout(cb, ms); },
    };

    const done = new Promise((resolve) => whenDrawn(doc, win, () => { order.push('picture'); resolve(); }));
    order.push('page scripts');
    listeners.DOMContentLoaded();
    order.push('page load handlers');
    await done;

    assert.deepEqual(order, ['page scripts', 'frame', 'page load handlers', 'picture']);
});
