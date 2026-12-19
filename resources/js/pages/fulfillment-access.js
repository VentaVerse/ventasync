/*
 * Channel settings, Fulfillment access: each store's two lanes (View and pack, View orders) hold
 * people as chips. The lane's ids live in its hidden field, so the save pattern sees every edit.
 * One shared search menu lists the people for the lane that opened it. A store whose lanes are
 * unchanged is left out of the post, so a save never rewrites it.
 */
const form = document.querySelector('form[data-fulfillment-access]');
const menu = document.getElementById('cs-people-menu');
const source = document.getElementById('cs-people');

if (form && menu && source) {
    const people = new Map();
    let order = [];
    try {
        JSON.parse(source.textContent).forEach((p) => {
            people.set(Number(p.id), { id: Number(p.id), name: String(p.name), group: String(p.group || '') });
        });
        order = Array.from(people.keys());
    } catch (err) {
        order = [];
    }

    const LANES = ['pack', 'orders'];
    const LABELS = { pack: 'View and pack', orders: 'View orders' };
    const NOW = { pack: 'Now views and packs', orders: 'Now views orders' };
    let openLane = null;
    let filter = 'all';

    const fieldOf = (store, lane) => store.querySelector(`[data-cs-lane="${lane}"] [data-cs-ids]`);

    const idsOf = (store, lane) => {
        const field = fieldOf(store, lane);
        if (!field || field.value === '') return [];
        return field.value.split(',').map(Number).filter((id) => people.has(id));
    };

    const levelOf = (store, id) => LANES.find((lane) => idsOf(store, lane).includes(id)) || null;

    const whereOf = (store) => {
        const section = store.closest('[data-cs-channel]');
        const channel = section ? section.getAttribute('data-cs-channel') : '';
        const name = store.querySelector('.cs-store__title').textContent.trim();
        return channel ? `${channel}: ${name}` : name;
    };

    const writeIds = (store, lane, ids) => {
        const field = fieldOf(store, lane);
        const sorted = order.filter((id) => ids.includes(id));
        const value = sorted.join(',');
        if (field.value === value) return;
        field.value = value;
        field.dispatchEvent(new Event('input', { bubbles: true }));
        field.dispatchEvent(new Event('change', { bubbles: true }));
    };

    const countGaps = () => {
        const count = form.querySelectorAll('[data-cs-store].is-gap').length;
        const badge = form.querySelector('[data-cs-gap-count]');
        if (badge) {
            badge.textContent = count.toLocaleString('en-US');
            badge.classList.toggle('is-zero', count === 0);
        }
    };

    const paint = (store) => {
        const where = whereOf(store);
        LANES.forEach((lane) => {
            const holder = store.querySelector(`[data-cs-lane="${lane}"] .cs-lane__chips`);
            const empty = holder.querySelector('[data-cs-empty]');
            const template = document.getElementById(`cs-chip-${lane}`);
            holder.querySelectorAll('[data-chip]').forEach((chip) => chip.remove());
            const ids = idsOf(store, lane);
            ids.forEach((id) => {
                const person = people.get(id);
                const chip = template.content.firstElementChild.cloneNode(true);
                chip.setAttribute('data-person', String(id));
                chip.querySelector('.chip__label').textContent = person.name;
                chip.querySelector('[data-chip-remove]').setAttribute('aria-label', `Remove ${person.name} from ${LABELS[lane]}, ${where}`);
                holder.insertBefore(chip, empty);
            });
            empty.hidden = ids.length > 0;
        });
        const gap = idsOf(store, 'pack').length === 0 && !store.hasAttribute('data-cs-mine');
        store.classList.toggle('is-gap', gap);
        store.querySelector('[data-cs-gap]').hidden = !gap;
        countGaps();
    };

    const applyFilter = () => {
        form.querySelectorAll('[data-cs-store]').forEach((store) => {
            store.hidden = filter === 'gap' && !store.classList.contains('is-gap');
        });
        form.querySelectorAll('[data-cs-channel]').forEach((section) => {
            section.hidden = filter === 'gap' && !section.querySelector('[data-cs-store]:not([hidden])');
        });
    };

    const addButtonOf = (store, lane) => store.querySelector(`[data-cs-lane="${lane}"] [data-cs-add]`);

    const option = (person, now) => {
        const item = document.createElement('button');
        item.type = 'button';
        item.className = 'menu__item menu__item--two';
        item.setAttribute('data-cs-pick', String(person.id));
        item.setAttribute('data-search-text', person.name);
        const main = document.createElement('span');
        main.className = 'menu__item-main';
        main.textContent = person.name;
        item.appendChild(main);
        const subText = now ? NOW[now] : person.group;
        if (subText) {
            const sub = document.createElement('span');
            sub.className = 'menu__item-sub';
            sub.textContent = subText;
            item.appendChild(sub);
        }
        return item;
    };

    menu.addEventListener('ui:menu-open', (ev) => {
        const opener = ev.detail && ev.detail.opener;
        openLane = opener && opener.closest('[data-cs-lane]') && opener.closest('[data-cs-store]') ? opener : null;
        const list = menu.querySelector('[data-menu-list]');
        list.textContent = '';
        menu.setAttribute('data-empty', people.size ? 'Everyone is added' : 'Nobody to add');
        if (!openLane) return;
        const store = openLane.closest('[data-cs-store]');
        const lane = openLane.closest('[data-cs-lane]').getAttribute('data-cs-lane');
        const items = document.createDocumentFragment();
        order.forEach((id) => {
            const now = levelOf(store, id);
            if (now !== lane) items.appendChild(option(people.get(id), now));
        });
        list.appendChild(items);
    });

    menu.addEventListener('click', (ev) => {
        const pick = ev.target.closest('[data-cs-pick]');
        if (!pick || !openLane) return;
        const opener = openLane;
        const store = opener.closest('[data-cs-store]');
        const lane = opener.closest('[data-cs-lane]').getAttribute('data-cs-lane');
        const id = Number(pick.getAttribute('data-cs-pick'));
        if (!people.has(id)) return;
        LANES.forEach((other) => {
            if (other !== lane) writeIds(store, other, idsOf(store, other).filter((x) => x !== id));
        });
        writeIds(store, lane, idsOf(store, lane).concat([id]));
        paint(store);
        window.setTimeout(() => opener.focus({ preventScroll: true }), 0);
    });

    form.addEventListener('click', (ev) => {
        const remove = ev.target.closest('[data-chip-remove]');
        if (remove) {
            const store = remove.closest('[data-cs-store]');
            const lane = remove.closest('[data-cs-lane]').getAttribute('data-cs-lane');
            const id = Number(remove.closest('[data-chip]').getAttribute('data-person'));
            writeIds(store, lane, idsOf(store, lane).filter((x) => x !== id));
            paint(store);
            addButtonOf(store, lane).focus({ preventScroll: true });
            return;
        }
        const choice = ev.target.closest('[data-cs-filter]');
        if (choice) pickFilter(choice, false);
    });

    const filters = Array.from(form.querySelectorAll('[data-cs-filter]'));

    function pickFilter(choice, focus) {
        filter = choice.getAttribute('data-cs-filter');
        filters.forEach((b) => {
            const on = b === choice;
            b.setAttribute('aria-checked', on ? 'true' : 'false');
            b.tabIndex = on ? 0 : -1;
        });
        if (focus) choice.focus();
        applyFilter();
    }

    filters.forEach((b, i) => {
        b.addEventListener('keydown', (ev) => {
            const step = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[ev.key];
            if (!step) return;
            ev.preventDefault();
            pickFilter(filters[(i + step + filters.length) % filters.length], true);
        });
    });

    const fields = Array.from(form.querySelectorAll('[data-cs-ids]'));
    fields.forEach((field) => field.setAttribute('data-cs-loaded', field.value));

    form.addEventListener('formdata', (ev) => {
        form.querySelectorAll('[data-cs-store]').forEach((store) => {
            const own = Array.from(store.querySelectorAll('[data-cs-ids]'));
            if (own.every((field) => field.value === field.getAttribute('data-cs-loaded'))) {
                own.forEach((field) => ev.formData.delete(field.name));
            }
        });
    });
}
