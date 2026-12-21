import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

// The "?" help tip must never be cut off by the section it sits in. Sections
// hide what overflows them, so the tip floats above the page (position: fixed),
// placed from the "?" by the admin script. These checks fail if the tip goes
// back inside its section, or if a page wrapper starts trapping it.

const root = new URL('../../../', import.meta.url);
const read = (path) => readFileSync(new URL(path, root), 'utf8');
const css = read('resources/css/ui/components.css');
const js = read('resources/js/ui/admin.js');
const kitCss = [
    'resources/css/ui/components.css',
    'resources/css/ui/shell.css',
    'resources/css/ui/pages.css',
    'resources/css/ui/settings.css',
    'resources/css/ui/chip.css',
    'resources/css/ui/search-menu.css',
].map(read).join('\n');

/** Every rule as [selector, declarations], comments removed. */
function rules(source) {
    const clean = source.replace(/\/\*[\s\S]*?\*\//g, '');
    return [...clean.matchAll(/([^{}@;]+)\{([^{}]*)\}/g)].map((m) => [m[1].trim(), m[2]]);
}

function declarationsFor(selector) {
    return rules(css)
        .filter(([sel]) => sel.split(',').map((s) => s.trim()).includes(selector))
        .map(([, body]) => body)
        .join(';');
}

test('the tip floats above the page, so no section edge cuts it off', () => {
    const tip = declarationsFor('.help::after');
    assert.match(tip, /position:\s*fixed/, '.help::after must be position: fixed');
    assert.doesNotMatch(tip, /position:\s*absolute/, '.help::after must not be position: absolute');
    assert.match(tip, /left:\s*var\(--tip-x/, 'the tip is placed across from the "?"');
    assert.match(tip, /bottom:\s*var\(--tip-bottom/, 'the tip opens upward from the "?"');
});

test('near the top of the page the tip opens downward instead', () => {
    const below = declarationsFor('.help.is-below::after');
    assert.match(below, /top:\s*var\(--tip-top/, 'a tip below the "?" is placed from its bottom edge');
});

test('the admin script places the tip from the "?" and keeps it there while scrolling', () => {
    for (const name of ['--tip-x', '--tip-bottom', '--tip-top']) {
        assert.ok(js.includes(`'${name}'`), `admin.js must set ${name}`);
    }
    assert.ok(js.includes("'is-below'"), 'admin.js must switch the tip below when there is no room above');
    assert.match(js, /addEventListener\(\s*'scroll'/, 'admin.js must move the tip when the page scrolls');
});

test('no page wrapper traps the floating tip', () => {
    // A transform, filter, perspective, contain or will-change on a wrapper
    // makes a fixed tip position against that wrapper instead of the window,
    // and the wrapper's edge cuts it off again.
    const wrappers = /(^|[\s>+~,])\.(shell|set-shell|set-sheet|set-sheet__body|sheet|page|main)(?![\w-])/;
    const trapping = /(^|;)\s*(transform|filter|backdrop-filter|perspective|contain|will-change)\s*:\s*(?!none)/;
    const offenders = rules(kitCss)
        .filter(([sel, body]) => wrappers.test(sel) && !/::?(before|after)/.test(sel) && trapping.test(body))
        .map(([sel]) => sel);
    assert.deepEqual(offenders, [], `these wrappers would trap the tip: ${offenders.join(' | ')}`);
});
