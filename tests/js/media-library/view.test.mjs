import { test } from 'node:test';
import assert from 'node:assert/strict';
import { installDom } from '../support/mini-dom.mjs';

installDom();

const { createView, folderRowShows } = await import('../../../resources/js/media-library/view.js');

// The tree as its endpoint nests it.
const nodes = [{
    path: 'media', name: 'media', count: 2, fixed: true, children: [
        { path: 'media/banners', name: 'banners', count: 0, children: [] },
        { path: 'media/products', name: 'products', count: 2, fixed: true, children: [
            { path: 'media/products/Demo', name: 'Demo', count: 1, children: [] },
            { path: 'media/products/demo', name: 'demo', count: 1, children: [] },
        ] },
    ],
}];

/** The folders directly inside a path, as browse lists them. */
function foldersIn(path, list = nodes) {
    for (const node of list) {
        if (node.path === path) return node.children.map(({ path: p, name, count }) => ({ path: p, name, count }));
        const found = foldersIn(path, node.children);
        if (found) return found;
    }
    return null;
}

const image = { path: 'media/products/demo-001.jpg', name: 'demo-001.jpg', folder: 'media/products', url: '/s/1.jpg', thumb: '/s/cache/1-200x200.jpg', size: 2048, width: 800, height: 600, usedBy: { total: 0, label: null } };

/** A library whose every folder holds the given images and its own folders. */
async function libraryAt(path, files) {
    const view = createView({
        api: {
            has: () => true,
            tree: async () => nodes,
            browse: async ({ folder }) => ({
                files,
                folders: foldersIn(folder) || [],
                foldersMore: false,
                page: 1,
                lastPage: 1,
                total: files.length,
            }),
            usage: async () => ({ total: 0, label: null, uses: [] }),
        },
        config: { root: 'media', can: { view: true, upload: true }, urls: { browse: '/b', tree: '/t', upload: '/u' }, limits: { uploadAccept: ['jpg'] } },
        options: { mode: 'single', limit: null, folder: path },
        modal: false,
    });
    document.body.append(view.root);
    await view.start();
    return view;
}

const chips = (view) => view.root.querySelectorAll('.mlib-folders .mlib-fchip').map((b) => b.textContent.trim());

test('a folder holding only folders shows them and is not called empty', async () => {
    const view = await libraryAt('media/products', []);

    assert.match(view.els.folders.className, /\bis-rows\b/, 'the folders are drawn above the images');
    assert.deepEqual(chips(view), ['Demo1', 'demo1']);
    assert.equal(view.els.state.hidden, true, 'no "No pictures" message while it has folders');
    view.destroy();
});

test('on a wide screen a folder with pictures leaves its folders to the tree', async () => {
    const view = await libraryAt('media/products', [image]);

    assert.deepEqual(chips(view), [], 'no folder row: the tree lists them');
    assert.doesNotMatch(view.els.folders.className, /\bis-rows\b/);
    assert.equal(view.els.count.textContent, '1 picture', 'and the count leaves out the folders too');
    assert.equal(view.els.grid.querySelectorAll('.mlib-tile').length, 1);
    assert.equal(view.els.state.hidden, true);
    view.destroy();
});

test('on a phone a folder with pictures shows its folders above them', async () => {
    const wide = globalThis.matchMedia;
    globalThis.matchMedia = () => ({ matches: true, addEventListener() {}, removeEventListener() {} });
    try {
        const view = await libraryAt('media/products', [image]);

        assert.deepEqual(chips(view), ['Demo1', 'demo1']);
        assert.equal(view.els.count.textContent, '1 picture, 2 folders');
        assert.equal(view.els.grid.querySelectorAll('.mlib-tile').length, 1);
        view.destroy();
    } finally {
        globalThis.matchMedia = wide;
    }
});

test('the folder row shows in search results, on a phone, or in place of an empty grid', () => {
    // Nothing to show without folders.
    assert.equal(folderRowShows({ folders: 0 }), false);
    assert.equal(folderRowShows({ searching: true, folders: 0, phone: true }), false);
    // Wide screen: only in place of an empty grid, or for search results.
    assert.equal(folderRowShows({ folders: 2, images: 0 }), true);
    assert.equal(folderRowShows({ folders: 2, images: 5 }), false);
    assert.equal(folderRowShows({ searching: true, folders: 1, images: 5 }), true);
    // Phone: whenever there are folders, since the tree is hidden.
    assert.equal(folderRowShows({ folders: 2, images: 5, phone: true }), true);
});

test('a folder with no folders and no pictures says it has no pictures', async () => {
    const view = await libraryAt('media/banners', []);

    assert.deepEqual(chips(view), []);
    assert.equal(view.els.state.hidden, false);
    assert.match(view.els.state.textContent, /No pictures in banners/);
    view.destroy();
});

test('New folder opens a dialog named New folder that a mouse alone can make', async () => {
    const made = [];
    const view = createView({
        api: {
            has: () => true,
            tree: async () => nodes,
            browse: async ({ folder }) => ({ files: [], folders: foldersIn(folder) || [], foldersMore: false, page: 1, lastPage: 1, total: 0 }),
            usage: async () => ({ total: 0, label: null, uses: [] }),
            makeFolder: async (parent, name) => {
                made.push([parent, name]);
                return { path: `${parent}/${name}` };
            },
        },
        config: { root: 'media', can: { view: true, edit: true }, urls: { browse: '/b', tree: '/t', folder: '/f' }, limits: { folderNameMax: 60 } },
        options: { mode: 'single', limit: null, folder: 'media/banners' },
        modal: false,
    });
    document.body.append(view.root);
    await view.start();

    view.els.newFolder.click();
    const dialog = document.body.querySelector('dialog.mlib-dialog');
    assert.ok(dialog, 'a dialog opens');
    assert.equal(view.els.tree.querySelector('input'), null, 'no text box is put in the tree');
    assert.equal(dialog.querySelector('input').value, 'New folder');

    [...dialog.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Make folder').click();
    await new Promise((r) => setTimeout(r, 0));

    assert.deepEqual(made, [['media/banners', 'New folder']]);
    view.destroy();
});
