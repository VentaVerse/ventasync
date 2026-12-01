function all(selector, scope) {
    return Array.prototype.slice.call((scope || document).querySelectorAll(selector));
}

function levelOf(row) {
    const picked = row.querySelector('.ug-seg__input:checked');
    return picked ? picked.value : 'none';
}

function sync(form) {
    const counts = { rw: 0, read: 0, none: 0 };

    all('[data-ug-row]', form).forEach((row) => {
        const level = levelOf(row);
        row.setAttribute('data-level', level);
        counts[level] += 1;
    });

    all('[data-ug-sec]', form).forEach((section) => {
        const tally = section.querySelector('[data-ug-tally]');
        if (!tally) return;
        const rows = all('[data-ug-row]', section);
        const open = rows.filter((row) => levelOf(row) !== 'none').length;
        tally.textContent = open + ' of ' + rows.length;
    });

    all('[data-ug-count]', form).forEach((cell) => {
        cell.textContent = String(counts[cell.getAttribute('data-ug-count')] || 0);
    });
}

function setAll(form, scope, level) {
    let changed = null;

    all('[data-ug-row]', scope).forEach((row) => {
        const want = row.querySelector('.ug-seg__input[value="' + level + '"]')
            || row.querySelector('.ug-seg__input[value="read"]');
        if (want && !want.disabled && !want.checked) {
            want.checked = true;
            changed = want;
        }
    });

    if (changed) {
        changed.dispatchEvent(new Event('input', { bubbles: true }));
        changed.dispatchEvent(new Event('change', { bubbles: true }));
    }

    sync(form);
}

export function initUserGroupForm(form) {
    form.addEventListener('change', () => sync(form));
    form.addEventListener('reset', () => window.setTimeout(() => sync(form), 0));

    document.addEventListener('click', (event) => {
        const item = event.target.closest('[data-ug-setall]');
        if (!item) return;
        const scope = document.getElementById(item.getAttribute('data-ug-target'));
        if (!scope || !form.contains(scope)) return;
        setAll(form, scope, item.getAttribute('data-ug-setall'));
    });

    sync(form);
}

document.querySelectorAll('[data-ug-form]').forEach(initUserGroupForm);
