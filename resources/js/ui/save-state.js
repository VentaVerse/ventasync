/*
 * The save pattern's picture of a form: each named field the form would send, as name=value,
 * kept in the order the page shows them. A field marked data-savebar-ignore (or inside an
 * element so marked) is left out, as is a field without a name. A field inside an element
 * marked data-savebar-part="key" belongs to that part, so a page can take a new picture of
 * that part alone once it has drawn it again (ui:form-ready dispatched on the part).
 */

var FIELDS = ['input', 'select', 'textarea'];
var SKIPPED = ['submit', 'button', 'reset', 'image'];

function partOf(el) {
    var holder = el.closest ? el.closest('[data-savebar-part]') : null;
    return holder ? String(holder.getAttribute('data-savebar-part') || '') : '';
}

function valuesOf(el) {
    var type = String(el.type || '').toLowerCase();
    var tag = String(el.tagName || '').toLowerCase();
    if (type === 'checkbox' || type === 'radio') return el.checked ? [el.value === undefined ? 'on' : String(el.value)] : [];
    if (type === 'file') {
        return Array.prototype.map.call(el.files || [], function (f) { return f.name + ':' + f.size; });
    }
    if (tag === 'select' && el.multiple) {
        return Array.prototype.filter.call(el.options || [], function (o) { return o.selected; })
            .map(function (o) { return String(o.value); });
    }
    return [String(el.value === undefined || el.value === null ? '' : el.value)];
}

/** Every field the form would send, as [{ part, text }], skipping the token and the ignored. */
export function fieldEntries(form) {
    var out = [];
    Array.prototype.forEach.call(form.elements || [], function (el) {
        var name = el.name;
        if (!name || name === '_token' || name === '_method') return;
        if (FIELDS.indexOf(String(el.tagName || '').toLowerCase()) === -1) return;
        if (SKIPPED.indexOf(String(el.type || '').toLowerCase()) !== -1) return;
        if (el.disabled || (el.matches && el.matches(':disabled'))) return;
        if (el.closest && el.closest('[data-savebar-ignore]')) return;
        var part = partOf(el);
        valuesOf(el).forEach(function (value) { out.push({ part: part, text: name + '=' + value }); });
    });
    return out;
}

function grouped(list) {
    var map = {};
    list.forEach(function (e) { (map[e.part] = map[e.part] || []).push(e.text); });
    return map;
}

/** Whether two pictures hold the same values, part by part, in order within each part. */
export function samePicture(a, b) {
    var ga = grouped(a);
    var gb = grouped(b);
    var keys = Object.keys(ga).concat(Object.keys(gb));
    return keys.every(function (k) { return (ga[k] || []).join('&') === (gb[k] || []).join('&'); });
}

/** The loaded picture with one part taken again from the picture now. */
export function retakePart(loaded, now, part) {
    return loaded.filter(function (e) { return e.part !== part; })
        .concat(now.filter(function (e) { return e.part === part; }));
}

/** The loaded picture with one field's values taken again from now, place by place. */
export function retakeName(loaded, now, name) {
    var prefix = name + '=';
    var fresh = now.filter(function (e) { return e.text.indexOf(prefix) === 0; });
    var k = 0;
    return loaded.map(function (e) {
        return e.text.indexOf(prefix) === 0 && k < fresh.length ? fresh[k++] : e;
    });
}

/**
 * Runs fn once the page has finished drawing: after DOMContentLoaded (so every page script's own
 * load handler has run), then the next frame, then a task (so promise and nextTick work is done).
 */
export function whenDrawn(doc, win, fn) {
    function go() {
        var frame = win.requestAnimationFrame || function (cb) { return win.setTimeout(cb, 16); };
        frame(function () { win.setTimeout(fn, 0); });
    }
    if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', go, { once: true });
    else go();
}
