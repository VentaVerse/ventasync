/*
 * The permission matrix (<x-ui.permission-matrix>): keeps each row's data-level, each section's
 * "N of M" tally and any [data-ug-count] cell in the same form in step with the picked levels,
 * and runs the set-all menus ([data-ug-setall] on the element named by data-ug-target). A row
 * that cannot take the level asked for takes Read; a disabled choice is never picked.
 */

const GRID = '.ug-pages';
const ready = new WeakSet();

function all(selector, scope) {
    return Array.prototype.slice.call((scope || document).querySelectorAll(selector));
}

function levelOf(row) {
    const picked = row.querySelector('.ug-seg__input:checked');
    return picked ? picked.value : 'none';
}

function scopeOf(grid) {
    return grid.closest('form') || grid;
}

export function syncMatrix(grid) {
    const scope = scopeOf(grid);
    const counts = { rw: 0, read: 0, none: 0 };

    all('[data-ug-row]', scope).forEach((row) => {
        const level = levelOf(row);
        row.setAttribute('data-level', level);
        counts[level] = (counts[level] || 0) + 1;
    });

    all('[data-ug-sec]', grid).forEach((section) => {
        const tally = section.querySelector('[data-ug-tally]');
        if (!tally) return;
        const rows = all('[data-ug-row]', section);
        const open = rows.filter((row) => levelOf(row) !== 'none').length;
        tally.textContent = open + ' of ' + rows.length;
    });

    all('[data-ug-count]', scope).forEach((cell) => {
        cell.textContent = String(counts[cell.getAttribute('data-ug-count')] || 0);
    });
}

export function setAllLevels(grid, target, level) {
    let changed = null;

    all('[data-ug-row]', target).forEach((row) => {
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

    syncMatrix(grid);
}

export function initMatrix(grid) {
    if (ready.has(grid)) return;
    ready.add(grid);

    grid.addEventListener('change', () => syncMatrix(grid));
    const form = grid.closest('form');
    if (form) {
        form.addEventListener('reset', () => window.setTimeout(() => syncMatrix(grid), 0));
    }

    syncMatrix(grid);
}

document.addEventListener('click', (event) => {
    const item = event.target.closest('[data-ug-setall]');
    if (!item) return;
    const target = document.getElementById(item.getAttribute('data-ug-target'));
    const grid = target ? target.closest(GRID) : null;
    if (!grid) return;
    initMatrix(grid);
    setAllLevels(grid, target, item.getAttribute('data-ug-setall'));
});

all(GRID).forEach(initMatrix);
