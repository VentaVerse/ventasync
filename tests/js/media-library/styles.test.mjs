import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const read = (name) => readFileSync(new URL(`../../../resources/css/media-library/${name}`, import.meta.url), 'utf8');

/**
 * The style rules of a sheet as { media, selectors, body }, where media is
 * the condition of the @media block around the rule ('' outside any).
 * Enough for these sheets: no nesting beyond one @media level.
 */
function rules(css) {
    const out = [];
    const text = css.replace(/\/\*[\s\S]*?\*\//g, '');
    const walk = (chunk, media) => {
        let i = 0;
        while (i < chunk.length) {
            const open = chunk.indexOf('{', i);
            if (open < 0) break;
            const head = chunk.slice(i, open).trim();
            let depth = 1;
            let j = open + 1;
            while (j < chunk.length && depth) {
                if (chunk[j] === '{') depth++;
                if (chunk[j] === '}') depth--;
                j++;
            }
            const body = chunk.slice(open + 1, j - 1);
            if (head.startsWith('@media')) walk(body, head.slice(6).trim());
            else if (!head.startsWith('@')) out.push({ media, selectors: head.split(',').map((s) => s.trim()), body });
            i = j;
        }
    };
    walk(text, '');
    return out;
}

const display = (rule) => /display:\s*([a-z-]+)/.exec(rule.body)?.[1] ?? null;
const classes = (selector) => (selector.match(/\.[\w-]+/g) || []).length;

test('a folder\'s own folders show above its images on a wide screen', () => {
    const wide = rules(read('media-library.css')).filter((r) => r.media === '' && r.selectors.includes('.mlib-folders.is-rows'));

    assert.ok(wide.length, 'the folders in view have a wide-screen rule');
    assert.ok(wide.every((r) => display(r) !== 'none'), 'and it does not hide them');
    assert.ok(wide.some((r) => display(r)), 'and it shows them');
});

test('the Details button shows only on a narrow screen, where the details panel does not fit', () => {
    const all = rules(read('media-library.css'));
    const wide = all.filter((r) => r.media === '' && r.selectors.includes('.mlib-details-btn'));
    assert.ok(wide.length && wide.every((r) => display(r) === 'none'), 'hidden beside the panel');

    const narrow = all.filter((r) => /max-width/.test(r.media) && r.selectors.some((s) => s.endsWith('.mlib-details-btn')) && display(r));
    assert.ok(narrow.length && narrow.every((r) => display(r) !== 'none'), 'shown on a narrow screen');
});

test('every value the styles read is an --ml- property defined in tokens.css', () => {
    const defined = new Set([...read('tokens.css').matchAll(/^\s*(--ml-[\w-]+)\s*:/gm)].map((m) => m[1]));

    for (const sheet of ['media-library.css', 'controls.css', 'field.css']) {
        const css = read(sheet).replace(/\/\*[\s\S]*?\*\//g, '');
        const used = [...css.matchAll(/var\(\s*(--[\w-]+)/g)].map((m) => m[1]);
        assert.ok(used.length > 10, `${sheet} reads its values from properties`);
        for (const name of used) {
            // --mlib- properties are the layout's own sizes, set on .mlib; --level is set per tree row.
            if (name.startsWith('--mlib-') || name === '--level') continue;
            assert.ok(name.startsWith('--ml-'), `${sheet} reads ${name}, which is not one of the library's own`);
            assert.ok(defined.has(name), `${sheet} reads ${name}, which tokens.css does not define`);
        }
    }
});

test('the shared controls style only a library on a page without the admin UI kit', () => {
    for (const rule of rules(read('controls.css'))) {
        for (const selector of rule.selectors) {
            assert.ok(selector.startsWith(':where(.mlib--standalone) '), `${selector} would style the library on a kit page too, or reach outside it`);
        }
    }
});

test('every --ml- property is the admin UI kit token of the same name', () => {
    const tokens = read('tokens.css');
    const map = [...tokens.matchAll(/^\s*--ml-([\w-]+)\s*:\s*([^;]+);/gm)];

    assert.ok(map.length > 50);
    for (const [, name, value] of map) {
        assert.equal(value.trim(), `var(--${name})`, `--ml-${name}`);
    }
    // The values a page without the kit uses are set on the library's own root, never on :root.
    assert.doesNotMatch(tokens, /:root/);
    assert.match(tokens, /:where\(\.mlib--standalone\) \{/);
});
