/*
 * Sortable lists: [data-sortable] holds a list ([data-sortable-list], else itself) whose items
 * carry data-sort-id and a grip button ([data-sortable-grip]). A pointer drags an item by its
 * grip, by mouse, pen or touch. On the focused grip, Arrow Up and Arrow Down move the item one
 * place, Home and End to either end. Each new order is posted to data-sortable-url as ids[]
 * (data-sortable-field names another field), with the token from data-sortable-token; a
 * refused post puts the saved order back and says so. Without a URL the order is only shown.
 * Every new order dispatches ui:sorted on the list's root (detail: { ids }).
 */

function items(list) {
    return Array.prototype.filter.call(list.children, function (el) { return el.hasAttribute('data-sort-id'); });
}

function order(list) {
    return items(list).map(function (el) { return el.getAttribute('data-sort-id'); });
}

function nameOf(item) {
    var grip = item.querySelector('[data-sortable-grip]');
    return (grip && grip.getAttribute('data-sortable-name')) || 'Item';
}

function setUp(root) {
    var list = root.querySelector('[data-sortable-list]') || root;
    var status = root.querySelector('[data-sortable-status]');
    var url = root.getAttribute('data-sortable-url');
    var field = root.getAttribute('data-sortable-field') || 'ids[]';
    var token = root.getAttribute('data-sortable-token') || '';
    var saved = order(list);
    var timer = null;
    var busy = false;
    var again = false;

    function say(text) {
        if (!status) return;
        status.textContent = '';
        window.setTimeout(function () { status.textContent = text; }, 30);
    }

    function restore(ids) {
        var byId = {};
        items(list).forEach(function (el) { byId[el.getAttribute('data-sort-id')] = el; });
        ids.forEach(function (id) { if (byId[id]) list.appendChild(byId[id]); });
    }

    function save() {
        var ids = order(list);
        if (ids.join(',') === saved.join(',')) return;
        root.dispatchEvent(new CustomEvent('ui:sorted', { bubbles: true, detail: { ids: ids } }));
        if (!url) { saved = ids; return; }
        if (busy) { again = true; return; }
        busy = true;
        root.setAttribute('aria-busy', 'true');
        var body = new FormData();
        ids.forEach(function (id) { body.append(field, id); });
        window.fetch(url, {
            method: 'POST',
            body: body,
            credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        }).then(function (response) {
            if (!response.ok) throw new Error(String(response.status));
            saved = ids;
            say('Order saved.');
        }).catch(function () {
            restore(saved);
            say('The new order was not saved.');
            document.dispatchEvent(new CustomEvent('ui:toast', { detail: { state: 'bad', text: 'The new order could not be saved.' } }));
        }).then(function () {
            busy = false;
            root.removeAttribute('aria-busy');
            if (again) { again = false; save(); }
        });
    }

    function saveSoon() {
        window.clearTimeout(timer);
        timer = window.setTimeout(save, 500);
    }

    function announce(item) {
        var all = items(list);
        say(nameOf(item) + ', position ' + (all.indexOf(item) + 1) + ' of ' + all.length + '.');
    }

    list.addEventListener('keydown', function (ev) {
        var grip = ev.target.closest('[data-sortable-grip]');
        if (!grip || !list.contains(grip)) return;
        var item = grip.closest('[data-sort-id]');
        var all = items(list);
        var at = all.indexOf(item);
        var to = at;
        if (ev.key === 'ArrowUp') to = at - 1;
        else if (ev.key === 'ArrowDown') to = at + 1;
        else if (ev.key === 'Home') to = 0;
        else if (ev.key === 'End') to = all.length - 1;
        else return;
        ev.preventDefault();
        if (to < 0 || to >= all.length || to === at) return;
        if (to < at) list.insertBefore(item, all[to]);
        else list.insertBefore(item, all[to].nextSibling);
        grip.focus({ preventScroll: false });
        announce(item);
        saveSoon();
    });

    var dragged = null;
    var start = null;

    list.addEventListener('pointerdown', function (ev) {
        var grip = ev.target.closest('[data-sortable-grip]');
        if (!grip || !list.contains(grip) || ev.button > 0) return;
        dragged = grip.closest('[data-sort-id]');
        if (!dragged) return;
        ev.preventDefault();
        start = order(list);
        grip.setPointerCapture(ev.pointerId);
        dragged.classList.add('is-dragging');
        root.classList.add('is-sorting');
    });

    list.addEventListener('pointermove', function (ev) {
        if (!dragged) return;
        var others = items(list).filter(function (el) { return el !== dragged; });
        var before = null;
        for (var i = 0; i < others.length; i++) {
            var box = others[i].getBoundingClientRect();
            if (ev.clientY < box.top + box.height / 2) { before = others[i]; break; }
        }
        if (before === null) {
            var last = others[others.length - 1];
            if (last && last.nextSibling !== dragged) list.insertBefore(dragged, last.nextSibling);
        } else if (dragged.nextSibling !== before) {
            list.insertBefore(dragged, before);
        }
    });

    function drop() {
        if (!dragged) return;
        var item = dragged;
        dragged.classList.remove('is-dragging');
        root.classList.remove('is-sorting');
        dragged = null;
        if (order(list).join(',') !== start.join(',')) {
            announce(item);
            save();
        }
    }

    list.addEventListener('pointerup', drop);
    list.addEventListener('pointercancel', drop);
    list.addEventListener('lostpointercapture', drop);
}

export function mountSortables(scope) {
    Array.prototype.forEach.call((scope || document).querySelectorAll('[data-sortable]'), setUp);
}
