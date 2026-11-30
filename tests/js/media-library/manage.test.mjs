import { test } from 'node:test';
import assert from 'node:assert/strict';
import { installDom } from '../support/mini-dom.mjs';

installDom();

const { moveTargets, deleteSummary, usesFromRefusal, renameError, createManageHooks } = await import('../../../resources/js/media-library/manage.js');
const { buildTree } = await import('../../../resources/js/media-library/tree.js');
const { createView, extend } = await import('../../../resources/js/media-library/view.js');

// The tree as its endpoint nests it.
const nodes = [{
    path: 'media', name: 'media', count: 6, fixed: true, children: [
        { path: 'media/banners', name: 'banners', count: 1, children: [] },
        { path: 'media/products', name: 'products', count: 4, children: [
            { path: 'media/products/Demo', name: 'Demo', count: 2, children: [
                { path: 'media/products/Demo/old', name: 'old', count: 1, children: [] },
            ] },
            { path: 'media/products/Demo-2', name: 'Demo-2', count: 0, children: [] },
            { path: 'media/products/demo', name: 'demo', count: 1, children: [] },
        ] },
    ],
}];
const tree = buildTree(nodes);

/** The folders a move may go to, and why each other one may not. */
const open = (rows) => rows.filter((r) => r.reason === null).map((r) => r.path);
const why = (rows, path) => rows.find((r) => r.path === path)?.reason;

test('a folder cannot be moved into itself or its children', () => {
    const rows = moveTargets(tree, ['media/products/Demo']);
    assert.deepEqual(open(rows), ['media', 'media/banners', 'media/products/Demo-2', 'media/products/demo']);
    assert.equal(why(rows, 'media/products/Demo'), 'The folder being moved');
    assert.equal(why(rows, 'media/products/Demo/old'), 'Inside a folder being moved');
    assert.equal(why(rows, 'media/products'), 'Already here');

    // "Demo-2" starts with "Demo" but is not inside it; "demo" differs by case.
    assert.equal(why(rows, 'media/products/Demo-2'), null);
    assert.equal(why(rows, 'media/products/demo'), null);

    // Moving two folders refuses both and everything inside either.
    assert.deepEqual(open(moveTargets(tree, ['media/products/Demo', 'media/banners'])), [
        'media', 'media/products', 'media/products/Demo-2', 'media/products/demo',
    ]);
});

test('pictures can go to any folder but the one they all sit in', () => {
    const rows = moveTargets(tree, ['media/products/demo/demo-001.jpg', 'media/products/demo/demo-002.jpg']);
    assert.equal(why(rows, 'media/products/demo'), 'Already here');
    assert.deepEqual(open(rows), [
        'media', 'media/banners', 'media/products', 'media/products/Demo', 'media/products/Demo/old', 'media/products/Demo-2',
    ]);

    // From two folders, either one is still somewhere to send the other.
    assert.equal(open(moveTargets(tree, ['media/products/demo/demo-001.jpg', 'media/banners/demo-002.jpg'])).length, 7);
});

test('images in use are blocked from deletion and listed', () => {
    const summary = deleteSummary(
        ['media/products/demo-001.jpg', 'media/products/demo-002.jpg', 'media/products/demo-003.jpg', 'media/products/demo-001.jpg'],
        {
            'media/products/demo-001.jpg': [{ label: 'products', count: 2 }, { label: 'menus', count: 1 }],
            'media/products/demo-003.jpg': [],
        },
    );

    assert.deepEqual(summary.deletable, ['media/products/demo-002.jpg', 'media/products/demo-003.jpg']);
    assert.deepEqual(summary.blocked, [
        { path: 'media/products/demo-001.jpg', uses: [{ label: 'products', count: 2 }, { label: 'menus', count: 1 }] },
    ]);

    // The usage from a refused delete (422) reads the same way, kind by kind where it has them.
    const held = usesFromRefusal({
        'media/a.jpg': { total: 1, label: 'settings', uses: [{ label: 'settings', count: 1 }] },
        'media/b.jpg': { total: 3, label: null, uses: [] },
    });
    assert.deepEqual(deleteSummary(['media/a.jpg', 'media/b.jpg'], held), {
        deletable: [],
        blocked: [
            { path: 'media/a.jpg', uses: [{ label: 'settings', count: 1 }] },
            { path: 'media/b.jpg', uses: [{ label: 'places', count: 3 }] },
        ],
    });
});

test('a rename is refused with the server\'s own words', () => {
    const shape = "A folder name starts with a letter or number, uses only letters, numbers, spaces and . _ , ( ) & ' -, and does not end with a dot.";
    assert.equal(renameError('   ', [], { folder: true }), 'A folder name must be 1 to 60 characters.');
    assert.equal(renameError('', [], { folder: false }), 'Give the picture a name.');
    assert.equal(renameError('a/b', [], { folder: true }), shape);
    assert.equal(renameError('.hidden', [], { folder: true }), shape);
    assert.equal(renameError('-x', [], { folder: true }), shape);
    assert.equal(renameError('end.', [], { folder: true }), shape);
    assert.equal(renameError('tab\there', [], { folder: true }), shape);
    assert.equal(renameError('x'.repeat(61), [], { folder: true }), 'A folder name must be 1 to 60 characters.');
    assert.equal(renameError('é'.repeat(60), [], { folder: true }), null);
    assert.equal(renameError('Summer Sale (2026)', [], { folder: true }), null);
});

test('a taken folder name is compared in any case, as the server compares it', () => {
    assert.equal(renameError(' Demo ', ['Demo', 'banners'], { folder: true }), 'Demo already exists in that folder.');
    assert.equal(renameError('demo', ['Demo'], { folder: true }), 'demo already exists in that folder.');
    assert.equal(renameError('Dem_', ['Demo'], { folder: true }), null);
    // A picture's name is cleaned by the server, which also says when it is taken.
    assert.equal(renameError('Demo', ['Demo'], { folder: false }), null);
});

/* ------------------------------------------------------- the page's tools */

const files = [
    { path: 'media/products/demo-001.jpg', name: 'demo-001.jpg', folder: 'media/products', url: '/s/1.jpg', thumb: '/s/cache/1-200x200.jpg', size: 2048, width: 800, height: 600, usedBy: { total: 2, label: 'products' } },
    { path: 'media/products/demo-002.jpg', name: 'demo-002.jpg', folder: 'media/products', url: '/s/2.jpg', thumb: '/s/cache/2-200x200.jpg', size: 1024, width: 400, height: 400, usedBy: { total: 0, label: null } },
];

function fakeApi() {
    return {
        has: () => true,
        tree: async () => nodes,
        browse: async () => ({ files, folders: [], foldersMore: false, page: 1, lastPage: 1, total: files.length }),
        usage: async () => ({ total: 2, label: 'products', uses: [{ label: 'products', count: 2 }] }),
    };
}

const URLS = { browse: '/b', tree: '/t', usage: '/us', upload: '/u', import: '/i', folder: '/f', rename: '/r', move: '/m', delete: '/d' };

async function pageWith(can) {
    const view = createView({
        api: fakeApi(),
        config: { root: 'media', can: { view: true, ...can }, urls: URLS, limits: { uploadAccept: ['jpg'] } },
        options: { mode: 'multi', limit: null },
        modal: false,
    });
    document.body.append(view.root);
    extend(view, createManageHooks(view));
    await view.start();
    view.selection().add([files[0].path]);
    view.redraw();
    return view;
}

const labels = (root, selector) => root.querySelectorAll(selector).map((b) => b.textContent.trim());

test('the tools the user lacks are not drawn', async () => {
    const looker = await pageWith({ upload: false, edit: false, delete: false });
    // Details is the only tool: it opens what the side panel shows, for phones.
    assert.deepEqual(labels(looker.els.picked, '.mlib-acts button'), ['Details']);
    assert.equal(looker.els.upload, null, 'no Upload without media.upload');
    assert.equal(looker.root.querySelector('.mlib-folder-btn'), null, 'no folder menu with nothing in it');
    assert.ok(looker.root.querySelector('.mlib-panel'), 'the details panel is still there to look at');
    looker.destroy();

    const editor = await pageWith({ upload: false, edit: true, delete: false });
    assert.deepEqual(labels(editor.els.picked, '.mlib-acts button'), ['Details', 'Rename', 'Move to...']);
    assert.ok(editor.root.querySelector('.mlib-folder-btn'), 'edit arranges folders');
    editor.destroy();

    const all = await pageWith({ upload: true, edit: true, delete: true });
    assert.deepEqual(labels(all.els.picked, '.mlib-acts button'), ['Details', 'Rename', 'Move to...', 'Delete']);
    // Import from a web address joins uploading, so Upload is a menu.
    assert.equal(all.els.upload.getAttribute('aria-haspopup'), 'menu');

    // Rename and Details are for one picture at a time.
    all.selection().add([files[1].path]);
    all.redraw();
    assert.deepEqual(labels(all.els.picked, '.mlib-acts button'), ['Move to...', 'Delete']);
    all.destroy();
});

test('with one picture selected, a user who may only look sees it described', async () => {
    const looker = await pageWith({ upload: false, edit: false, delete: false });
    assert.match(looker.els.picked.textContent, /1 selected/);

    // The side panel describes the selected picture even when none has focus.
    const panel = looker.root.querySelector('.mlib-details');
    assert.match(panel.textContent, /demo-001\.jpg/);
    assert.doesNotMatch(panel.textContent, /No picture selected/);

    // Two selected: the count says so and there is no one picture's Details button.
    looker.selection().add([files[1].path]);
    looker.redraw();
    assert.match(looker.els.picked.textContent, /2 selected/);
    assert.equal(looker.els.picked.querySelector('.mlib-details-btn'), null);
    looker.destroy();
});

test('Details shows the picture and what uses it in a dialog that gives focus back', async () => {
    const looker = await pageWith({ upload: false, edit: false, delete: false });
    const opener = looker.els.picked.querySelector('.mlib-details-btn');
    opener.focus();
    opener.click();

    const dialog = document.querySelector('dialog.mlib-dialog');
    assert.ok(dialog?.open, 'the dialog is open');
    assert.match(dialog.textContent, /demo-001\.jpg/);
    assert.match(dialog.textContent, /Used by/);
    await new Promise((resolve) => setTimeout(resolve, 0));
    assert.match(dialog.textContent, /2 products/);

    [...dialog.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Close').click();
    assert.equal(document.querySelector('dialog.mlib-dialog'), null, 'the dialog is gone');
    assert.equal(document.activeElement, opener, 'focus is back on Details');
    looker.destroy();
});

test('the move dialog holds back where the pictures are and says where a match sits', async () => {
    const page = await pageWith({ upload: false, edit: true, delete: false });
    [...page.els.picked.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Move to...').click();

    const dialog = document.querySelector('dialog.mlib-dialog');
    const row = (path) => dialog.querySelectorAll('.mlib-target').find((l) => l.querySelector('input').getAttribute('value') === path);
    const why = (path) => row(path).querySelector('.mlib-target__why')?.textContent ?? null;

    // The picture sits in products: it is listed, but held back as where it already is.
    assert.ok(row('media/products').querySelector('input').hasAttribute('disabled'));
    assert.equal(why('media/products'), 'Already here');
    assert.equal(why('media/products/Demo'), null);
    assert.equal(why('media/banners'), null);

    // Filtering names where each matching folder sits, since the indenting is gone.
    const filter = dialog.querySelector('input[type="search"]');
    filter.value = 'demo';
    filter.dispatchEvent(new Event('input'));
    assert.equal(row('media/products/Demo').querySelector('.mlib-target__where').textContent, 'Media / products');
    assert.equal(row('media/banners'), undefined);

    [...dialog.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Cancel').click();
    page.destroy();
});
