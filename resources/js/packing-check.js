import { readPermissionDenied } from './ui/permission-denied';

(function () {
    var meta = document.querySelector('meta[name="packing-check"]');
    if (!meta) return;

    var base = meta.getAttribute('content').replace(/\/$/, '');
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var WRONG = 'That count is wrong. Count again.';
    var FAILED = 'The count could not be checked. Try again.';

    var dialog = null;
    var current = null;

    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text !== undefined && text !== null) n.textContent = text;
        return n;
    }

    function icon(paths) {
        var ns = 'http://www.w3.org/2000/svg';
        var svg = document.createElementNS(ns, 'svg');
        svg.setAttribute('class', 'icon');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');
        paths.forEach(function (d) {
            var p = document.createElementNS(ns, 'path');
            p.setAttribute('d', d);
            svg.appendChild(p);
        });
        return svg;
    }

    function build() {
        if (dialog) return dialog;

        var overlay = el('div', 'overlay pc-overlay');
        overlay.hidden = true;
        var box = el('div', 'modal pc-modal');
        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-modal', 'true');
        box.setAttribute('aria-labelledby', 'pc-title');

        var head = el('div', 'modal__head');
        var title = el('h2', 'modal__title', 'How many did you pack?');
        title.id = 'pc-title';
        var close = el('button', 'btn btn--ghost btn--icon');
        close.type = 'button';
        close.setAttribute('aria-label', 'Cancel');
        close.appendChild(icon(['M18 6 6 18', 'm6 6 12 12']));
        head.appendChild(title);
        head.appendChild(close);

        var form = el('form', 'pc-form');
        form.noValidate = true;
        var body = el('div', 'modal__body pc-body');
        var meta = el('p', 'pc-meta');
        var error = el('div', 'banner banner--bad pc-error');
        error.setAttribute('role', 'alert');
        error.hidden = true;
        error.appendChild(icon(['M12 8v4', 'M12 16h.01', 'M12 2a10 10 0 1 0 0 20a10 10 0 1 0 0-20']));
        var errorBody = el('div', 'banner__body');
        error.appendChild(errorBody);
        var list = el('ul', 'pc-lines');
        body.appendChild(meta);
        body.appendChild(error);
        body.appendChild(list);
        form.appendChild(body);

        var foot = el('div', 'modal__foot');
        var cancel = el('button', 'btn btn--secondary', 'Cancel');
        cancel.type = 'button';
        var go = el('button', 'btn btn--primary', 'Continue');
        go.type = 'submit';
        foot.appendChild(cancel);
        foot.appendChild(go);
        form.appendChild(foot);

        box.appendChild(head);
        box.appendChild(form);
        overlay.appendChild(box);
        document.body.appendChild(overlay);

        close.addEventListener('click', function () { finish(false); });
        cancel.addEventListener('click', function () { finish(false); });
        overlay.addEventListener('click', function (e) {
            if (e.target === overlay) finish(false);
        });
        overlay.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); finish(false); }
        });
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            submitCount();
        });

        dialog = { backdrop: overlay, meta: meta, error: error, errorBody: errorBody, list: list, go: go };
        return dialog;
    }

    function showError(message) {
        dialog.errorBody.textContent = message;
        dialog.error.hidden = false;
        var first = dialog.list.querySelector('input');
        if (first) first.focus();
    }

    function busy(on) {
        dialog.go.disabled = on;
        dialog.go.setAttribute('aria-busy', on ? 'true' : 'false');
    }

    function request(method, url, body) {
        return fetch(url, {
            method: method,
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: body ? JSON.stringify(body) : undefined
        });
    }

    function renderLines(lines) {
        var list = dialog.list;
        while (list.firstChild) list.removeChild(list.firstChild);
        list.appendChild(el('li', 'pc-lines__head', 'Packed')).setAttribute('aria-hidden', 'true');

        lines.forEach(function (line) {
            var li = el('li', 'pc-line');
            if (line.image) {
                var img = el('img', 'pc-line__img');
                img.src = line.image;
                img.alt = '';
                img.loading = 'lazy';
                li.appendChild(img);
            } else {
                li.appendChild(el('span', 'pc-line__img pc-line__img--none'));
            }

            var what = el('span', 'pc-line__what');
            what.appendChild(el('span', 'pc-line__name', line.name || line.sku || 'Item'));
            if (line.sku) what.appendChild(el('span', 'pc-line__sku', line.sku));
            if (line.variation) what.appendChild(el('span', 'pc-line__var', line.variation));
            li.appendChild(what);

            var label = el('label', 'pc-line__count');
            label.appendChild(el('span', 'sr-only', 'How many of ' + (line.name || 'this item') + ' did you pack?'));
            var input = el('input', 'input mono num pc-input');
            input.type = 'text';
            input.inputMode = 'numeric';
            input.pattern = '[0-9]*';
            input.autocomplete = 'off';
            input.maxLength = 6;
            input.setAttribute('data-key', line.key);
            label.appendChild(input);
            li.appendChild(label);

            list.appendChild(li);
        });
    }

    function loadOrder() {
        var c = current;
        var id = c.orders[c.index];
        var d = build();
        d.error.hidden = true;
        d.go.textContent = c.index < c.orders.length - 1 ? 'Next order' : 'Continue';
        busy(true);

        request('GET', base + '/' + encodeURIComponent(c.channel) + '/' + encodeURIComponent(id))
            .then(function (res) {
                if (res.ok) return res.json();
                return readPermissionDenied(res).then(function (denied) { return Promise.reject(denied ? 'denied' : res.status); });
            })
            .then(function (data) {
                if (current !== c) return;
                d.meta.textContent = (c.orders.length > 1 ? 'Order ' + (c.index + 1) + ' of ' + c.orders.length + ', ' : 'Order ')
                    + (data.reference || id);
                renderLines(data.lines || []);
                busy(false);
                var first = d.list.querySelector('input');
                if (first) first.focus();
            })
            .catch(function (reason) {
                if (current !== c) return;
                busy(false);
                if (reason === 'denied') { finish(false); return; }
                showError(FAILED);
            });
    }

    function submitCount() {
        var c = current;
        if (!c) return;
        var counts = {};
        dialog.list.querySelectorAll('input[data-key]').forEach(function (input) {
            counts[input.getAttribute('data-key')] = input.value.trim();
        });
        busy(true);

        request('POST', base + '/' + encodeURIComponent(c.channel) + '/' + encodeURIComponent(c.orders[c.index]), { counts: counts })
            .then(function (res) {
                if (current !== c) return;
                busy(false);
                if (res.ok) {
                    c.index++;
                    if (c.index < c.orders.length) {
                        loadOrder();
                    } else {
                        finish(true);
                    }
                    return;
                }
                return readPermissionDenied(res).then(function (denied) {
                    if (current !== c) return;
                    if (denied) finish(false); else showError(res.status === 422 ? WRONG : FAILED);
                });
            })
            .catch(function () {
                if (current !== c) return;
                busy(false);
                showError(FAILED);
            });
    }

    function start(channel, orders, onPass) {
        current = { channel: channel, orders: orders, index: 0, onPass: onPass, opener: document.activeElement };
        var d = build();
        d.backdrop.hidden = false;
        loadOrder();
    }

    function finish(passed) {
        var c = current;
        current = null;
        if (dialog) dialog.backdrop.hidden = true;
        if (!c) return;
        if (passed) {
            c.onPass();
        } else if (c.opener && c.opener.focus) {
            c.opener.focus();
        }
    }

    document.addEventListener('click', function (e) {
        var trigger = e.target.closest('[data-pc-channel][data-pc-order]');
        if (!trigger || trigger.tagName === 'FORM') return;
        if (trigger.type === 'submit' && trigger.form) return;
        if (trigger._pcPassed) { trigger._pcPassed = false; return; }

        e.preventDefault();
        e.stopImmediatePropagation();
        start(trigger.getAttribute('data-pc-channel'), [trigger.getAttribute('data-pc-order')], function () {
            trigger._pcPassed = true;
            trigger.click();
        });
    }, true);

    document.addEventListener('submit', function (e) {
        var form = e.target;
        var submitter = e.submitter || null;
        var trigger = submitter && submitter.hasAttribute('data-pc-channel') ? submitter
            : (form.hasAttribute && form.hasAttribute('data-pc-channel') ? form : null);
        if (!trigger) return;
        if (form._pcPassed) { form._pcPassed = false; return; }

        var orders;
        var bulk = trigger.getAttribute('data-pc-bulk');
        if (bulk) {
            orders = [];
            var boxes = form.elements.namedItem(bulk);
            boxes = boxes ? (boxes.length !== undefined && !boxes.tagName ? Array.prototype.slice.call(boxes) : [boxes]) : [];
            boxes.forEach(function (box) { if (box.checked) orders.push(box.value); });
            if (orders.length === 0) return;
        } else {
            orders = [trigger.getAttribute('data-pc-order')];
        }

        e.preventDefault();
        e.stopImmediatePropagation();
        start(trigger.getAttribute('data-pc-channel'), orders, function () {
            form._pcPassed = true;
            if (form.requestSubmit) {
                form.requestSubmit(submitter);
            } else {
                form.submit();
            }
        });
    }, true);
})();
