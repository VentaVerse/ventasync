/*
 * Fulfillment's store cards: one row, then More. The server prints every card, and without this
 * script they wrap. Here the row keeps as many whole cards as fit at the card's least width (the
 * width that still shows the today line), always keeps the open store, and the rest move into More,
 * whose list holds each of those stores with its counts and a find box. Escape and a click outside
 * close the list. The Filters fold of each queue closes the same way.
 */
(function () {
    'use strict';

    function px(el, name, fallback) {
        var v = parseFloat(getComputedStyle(el).getPropertyValue(name));
        return isNaN(v) ? fallback : v;
    }

    function setupStores(root) {
        var grid = root.querySelector('[data-store-grid]');
        var more = root.querySelector('[data-store-more]');
        if (!grid || !more) return;
        var cards = Array.prototype.slice.call(grid.querySelectorAll('[data-store-card]'));
        var open = more.querySelector('[data-store-more-open]');
        var list = more.querySelector('[data-store-more-list]');
        var find = more.querySelector('[data-store-more-find]');
        var none = more.querySelector('[data-store-more-none]');
        var items = Array.prototype.slice.call(list.querySelectorAll('[data-store-item]'));
        var unit = grid.getAttribute('data-store-unit') || 'waiting';
        var current = -1;

        function close(focusBack) {
            if (list.hidden) return;
            list.hidden = true;
            open.setAttribute('aria-expanded', 'false');
            if (focusBack) open.focus();
        }

        function lay() {
            var min = px(root, '--fqh-store-min', 178);
            var gap = px(grid, 'column-gap', 10);
            var width = grid.clientWidth;
            var fit = Math.max(2, Math.floor((width + gap) / (min + gap)));
            if (fit === current) return;
            current = fit;

            if (cards.length <= fit) {
                cards.forEach(function (c) { c.hidden = false; });
                more.hidden = true;
                grid.style.gridTemplateColumns = '';
                close(false);
                return;
            }

            var keep = [];
            for (var i = 0; i < fit - 1; i++) keep.push(i);
            var openAt = cards.findIndex(function (c) { return c.classList.contains('is-open'); });
            if (openAt >= 0 && keep.indexOf(openAt) < 0) {
                if (keep.length) keep.pop();
                keep.push(openAt);
            }

            var hiddenIds = {};
            var total = 0;
            var count = 0;
            cards.forEach(function (c, k) {
                var shown = keep.indexOf(k) >= 0;
                c.hidden = !shown;
                if (!shown) {
                    hiddenIds[c.getAttribute('data-store-card')] = true;
                    total += parseInt(c.getAttribute('data-store-waiting') || '0', 10) || 0;
                    count++;
                }
            });
            items.forEach(function (li) { li.hidden = !hiddenIds[li.getAttribute('data-store-item')]; li.removeAttribute('data-store-filtered'); });
            if (find) find.value = '';
            if (none) none.hidden = true;

            more.querySelector('[data-store-more-n]').textContent = String(count);
            var totalEl = more.querySelector('[data-store-more-total]');
            totalEl.textContent = total.toLocaleString('en-US');
            totalEl.classList.toggle('is-clear', total === 0);
            more.querySelector('[data-store-more-label]').textContent = unit + ' in ' + count + (count === 1 ? ' more store' : ' more stores');
            more.hidden = false;
            grid.style.gridTemplateColumns = 'repeat(' + fit + ', minmax(0, 1fr))';
        }

        open.addEventListener('click', function (ev) {
            ev.stopPropagation();
            var opening = list.hidden;
            list.hidden = !opening;
            open.setAttribute('aria-expanded', opening ? 'true' : 'false');
            if (opening && find) find.focus();
        });
        list.addEventListener('click', function (ev) { ev.stopPropagation(); });
        document.addEventListener('click', function () { close(false); });
        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape' && !list.hidden) { ev.preventDefault(); close(true); }
        });
        if (find) {
            find.addEventListener('input', function () {
                var q = find.value.trim().toLowerCase();
                var any = false;
                items.forEach(function (li) {
                    var mine = li.hasAttribute('data-store-filtered') || !li.hidden;
                    if (!mine) return;
                    li.setAttribute('data-store-filtered', '');
                    var hit = q === '' || (li.getAttribute('data-store-find') || '').indexOf(q) >= 0;
                    li.hidden = !hit;
                    if (hit) any = true;
                });
                if (none) none.hidden = any;
            });
            find.addEventListener('keydown', function (ev) {
                if (ev.key !== 'ArrowDown') return;
                var first = list.querySelector('li:not([hidden]) a');
                if (first) { ev.preventDefault(); first.focus(); }
            });
        }
        list.addEventListener('keydown', function (ev) {
            if (ev.key !== 'ArrowDown' && ev.key !== 'ArrowUp') return;
            var links = Array.prototype.slice.call(list.querySelectorAll('li:not([hidden]) a'));
            var at = links.indexOf(document.activeElement);
            if (at < 0) return;
            ev.preventDefault();
            var next = links[at + (ev.key === 'ArrowDown' ? 1 : -1)];
            if (next) next.focus(); else if (ev.key === 'ArrowUp' && find) find.focus();
        });

        lay();
        if (window.ResizeObserver) {
            new ResizeObserver(function () { lay(); }).observe(grid);
        } else {
            window.addEventListener('resize', lay);
        }
    }

    function setupFolds() {
        var folds = Array.prototype.slice.call(document.querySelectorAll('details[data-fold]'));
        if (!folds.length) return;
        document.addEventListener('click', function (ev) {
            folds.forEach(function (d) { if (d.open && !d.contains(ev.target)) d.open = false; });
        });
        document.addEventListener('keydown', function (ev) {
            if (ev.key !== 'Escape') return;
            folds.forEach(function (d) {
                if (!d.open) return;
                d.open = false;
                var s = d.querySelector('summary');
                if (s) s.focus();
            });
        });
    }

    function run() {
        document.querySelectorAll('[data-store-cards]').forEach(setupStores);
        setupFolds();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', run, { once: true });
    } else {
        run();
    }
})();
