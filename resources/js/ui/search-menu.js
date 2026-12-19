/*
 * The search menu (<x-ui.search-menu>): a menu whose field filters its items as the admin
 * types. admin.js opens and places it and dispatches ui:menu-open on it; the page fills the
 * items then, and this file clears the field and shows them. Down and Up move between the field
 * and the list, Enter in the field picks the first match, a letter typed on an item goes back
 * to the field.
 */
export function fold(text) {
    return String(text || '').toLocaleLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/\s+/g, ' ').trim();
}

export function matches(text, query) {
    var wanted = fold(query);
    return wanted === '' || fold(text).indexOf(wanted) !== -1;
}

export function mountSearchMenus(doc) {
    function itemsOf(menu) {
        return Array.prototype.slice.call(menu.querySelectorAll('[data-menu-list] .menu__item'));
    }

    function shownOf(menu) {
        return itemsOf(menu).filter(function (item) { return !item.hidden && !item.disabled; });
    }

    function refresh(menu) {
        var field = menu.querySelector('[data-menu-search]');
        var query = field ? field.value : '';
        var items = itemsOf(menu);
        var shown = 0;
        items.forEach(function (item) {
            var hit = matches(item.getAttribute('data-search-text') || item.textContent, query);
            item.hidden = !hit;
            if (hit) shown++;
        });
        var none = menu.querySelector('[data-menu-none]');
        if (none) {
            none.textContent = items.length ? menu.getAttribute('data-none') || '' : menu.getAttribute('data-empty') || '';
            none.hidden = shown > 0;
        }
    }

    doc.addEventListener('ui:menu-open', function (ev) {
        var menu = ev.target;
        if (!menu || !menu.matches || !menu.matches('[data-search-menu]')) return;
        var field = menu.querySelector('[data-menu-search]');
        if (field) field.value = '';
        refresh(menu);
    });

    doc.addEventListener('input', function (ev) {
        var field = ev.target.closest && ev.target.closest('[data-menu-search]');
        if (!field) return;
        var menu = field.closest('[data-search-menu]');
        if (!menu) return;
        var bottom = menu.classList.contains('menu--up') ? menu.getBoundingClientRect().bottom : null;
        refresh(menu);
        if (bottom !== null) menu.style.top = Math.round(bottom - menu.offsetHeight) + 'px';
    });

    doc.addEventListener('keydown', function (ev) {
        var menu = ev.target.closest && ev.target.closest('[data-search-menu]');
        if (!menu || menu.hidden) return;
        var field = menu.querySelector('[data-menu-search]');
        var shown = shownOf(menu);

        if (ev.target === field) {
            if (ev.key === 'Home' || ev.key === 'End') { ev.stopPropagation(); return; }
            if (ev.key !== 'ArrowDown' && ev.key !== 'ArrowUp' && ev.key !== 'Enter') return;
            ev.preventDefault();
            ev.stopPropagation();
            var target = ev.key === 'ArrowUp' ? shown[shown.length - 1] : shown[0];
            if (!target) return;
            if (ev.key === 'Enter') target.click(); else target.focus();
            return;
        }

        if (!field) return;
        var at = shown.indexOf(ev.target);
        if ((ev.key === 'ArrowUp' && at === 0) || (ev.key === 'ArrowDown' && at === shown.length - 1)) {
            ev.preventDefault();
            ev.stopPropagation();
            field.focus();
            return;
        }
        if (ev.key.length === 1 && !ev.ctrlKey && !ev.metaKey && !ev.altKey && ev.key !== ' ') field.focus();
    }, true);
}

if (typeof document !== 'undefined') mountSearchMenus(document);
