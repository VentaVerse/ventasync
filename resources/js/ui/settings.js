/*
 * The settings shell's search: a box above the list of settings that narrows the list as the
 * admin types and offers the matches in a listbox. It searches every setting in every group,
 * by its name, its one-line description and its keywords, all read from the list's own rows,
 * so the page needs no data of its own. "/" focuses the box from anywhere on the page that is
 * not a field. Arrow keys move through the matches, Enter opens one, Escape clears the box.
 *
 * Every piece of text placed on the page goes through textContent, never innerHTML.
 *
 * The matching is plain functions, exported so they can be tested without a page.
 */

/** Lower case, single spaces, no accents, trimmed. */
export function normalize(text) {
    return String(text == null ? '' : text)
        .normalize('NFD').replace(/[̀-ͯ]/g, '')
        .toLowerCase().replace(/\s+/g, ' ').trim();
}

/** The words a query asks for, in order, with no blanks. */
export function words(query) {
    const q = normalize(query);
    return q === '' ? [] : q.split(' ');
}

/** The text one item is searched by: its name, its line and its keywords. */
export function haystack(item) {
    const keywords = Array.isArray(item.keywords) ? item.keywords.join(' ') : (item.keywords || '');
    return ' ' + normalize([item.label, item.line, keywords].join(' '));
}

/**
 * True when every word of the query starts a word of the item's text. An empty query matches
 * everything.
 */
export function matches(item, query) {
    const hay = haystack(item);
    return words(query).every((w) => hay.indexOf(' ' + w) >= 0);
}

/**
 * The items that match, best first: a name that starts with the first word, then a name that
 * holds it, then the rest, each kept in the list's own order. At most limit of them.
 */
export function search(items, query, limit = 8) {
    const ws = words(query);
    if (!ws.length) return [];
    const first = ws[0];
    const rank = (item) => {
        const name = normalize(item.label);
        if (name.indexOf(first) === 0) return 0;
        if ((' ' + name).indexOf(' ' + first) >= 0) return 1;
        return 2;
    };

    return items
        .map((item, at) => ({ item, at, rank: rank(item) }))
        .filter(({ item }) => matches(item, query))
        .sort((a, b) => a.rank - b.rank || a.at - b.at)
        .slice(0, limit)
        .map(({ item }) => item);
}

/* ---------------------------------------------------------------- the page */

function all(selector, scope) {
    return Array.prototype.slice.call(scope.querySelectorAll(selector));
}

function readItems(shell) {
    return all('[data-settings-item]', shell).map((li) => ({
        el: li,
        label: li.getAttribute('data-label') || '',
        line: li.getAttribute('data-line') || '',
        keywords: li.getAttribute('data-keywords') || '',
        group: li.getAttribute('data-group') || '',
        url: li.getAttribute('data-url') || '',
    }));
}

function mount(doc, shell) {
    const input = shell.querySelector('[data-settings-search]');
    const list = shell.querySelector('[data-settings-results]');
    const none = shell.querySelector('[data-settings-none]');
    if (!input || !list) return;

    const items = readItems(shell);
    const groups = all('[data-settings-group]', shell);
    let current = [];
    let active = -1;

    function close() {
        list.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        active = -1;
    }

    function mark() {
        all('[role="option"]', list).forEach((option, i) => {
            option.classList.toggle('is-active', i === active);
            option.setAttribute('aria-selected', i === active ? 'true' : 'false');
        });
        if (active >= 0) input.setAttribute('aria-activedescendant', list.id + '-' + active);
        else input.removeAttribute('aria-activedescendant');
    }

    // The list itself narrows to the matches, group by group.
    function narrow(query) {
        let any = false;
        items.forEach((item) => {
            const hit = matches(item, query);
            if (hit) any = true;
            if (hit) item.el.removeAttribute('data-settings-hidden');
            else item.el.setAttribute('data-settings-hidden', '');
        });
        groups.forEach((group) => {
            const shown = all('[data-settings-item]', group).some((li) => !li.hasAttribute('data-settings-hidden'));
            if (shown) group.removeAttribute('data-settings-hidden');
            else group.setAttribute('data-settings-hidden', '');
        });
        if (none) none.hidden = any;
    }

    function render() {
        const query = input.value;
        narrow(query);
        while (list.firstChild) list.removeChild(list.firstChild);
        if (!words(query).length) { close(); return; }

        current = search(items, query);
        if (!current.length) {
            const p = doc.createElement('p');
            p.className = 'set-results__none';
            p.textContent = 'No setting matches “' + query.trim() + '”.';
            list.appendChild(p);
        }
        current.forEach((item, i) => {
            const a = doc.createElement('a');
            a.className = 'menu__item set-result';
            a.id = list.id + '-' + i;
            a.href = item.url;
            a.tabIndex = -1;
            a.setAttribute('role', 'option');
            const name = doc.createElement('span');
            name.className = 'set-result__name';
            name.textContent = item.label;
            const where = doc.createElement('span');
            where.className = 'set-result__where';
            where.textContent = item.group;
            a.appendChild(name);
            a.appendChild(where);
            // Keeps the box focused until the click lands.
            a.addEventListener('mousedown', (ev) => ev.preventDefault());
            list.appendChild(a);
        });
        active = current.length ? 0 : -1;
        mark();
        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
    }

    input.addEventListener('input', render);
    input.addEventListener('focus', () => { if (input.value.trim()) render(); });
    input.addEventListener('blur', () => { window.setTimeout(close, 120); });
    input.addEventListener('keydown', (ev) => {
        if (ev.key === 'ArrowDown' && current.length) {
            ev.preventDefault();
            if (list.hidden) render();
            active = (active + 1) % current.length;
            mark();
        } else if (ev.key === 'ArrowUp' && current.length) {
            ev.preventDefault();
            active = (active - 1 + current.length) % current.length;
            mark();
        } else if (ev.key === 'Enter') {
            ev.preventDefault();
            if (!list.hidden && active >= 0 && current[active]) window.location.assign(current[active].url);
        } else if (ev.key === 'Escape') {
            if (input.value) { ev.preventDefault(); input.value = ''; render(); } else input.blur();
        }
    });
}

function mountAll(doc) {
    const shells = all('[data-settings-shell]', doc);
    if (!shells.length) return;
    shells.forEach((shell) => mount(doc, shell));

    doc.addEventListener('keydown', (ev) => {
        if (ev.key !== '/' || ev.ctrlKey || ev.metaKey || ev.altKey || ev.defaultPrevented) return;
        const t = ev.target;
        const typing = t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable);
        if (typing) return;
        const input = all('[data-settings-search]', doc).filter((i) => i.offsetParent !== null)[0];
        if (!input) return;
        ev.preventDefault();
        input.focus();
        input.select();
    });
}

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => mountAll(document));
    else mountAll(document);
}
