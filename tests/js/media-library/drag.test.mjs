import { test } from 'node:test';
import assert from 'node:assert/strict';
import { installDom } from '../support/mini-dom.mjs';

installDom();

const { createManageHooks } = await import('../../../resources/js/media-library/manage.js');
const { createView, extend, pickerHooksFor } = await import('../../../resources/js/media-library/view.js');
const { rememberFolder } = await import('../../../resources/js/media-library/memory.js');

const nodes = [{
    path: 'media', name: 'media', count: 3, fixed: true, children: [
        { path: 'media/banners', name: 'banners', count: 0, children: [] },
        { path: 'media/_no_brand_', name: '_no_brand_', count: 0, children: [] },
        { path: 'media/products', name: 'products', count: 3, children: [
            { path: 'media/products/Demo', name: 'Demo', count: 1, children: [
                { path: 'media/products/Demo/old', name: 'old', count: 1, children: [] },
            ] },
        ] },
    ],
}];

const files = [
    { path: 'media/products/a.jpg', name: 'a.jpg', folder: 'media/products', url: '/s/a.jpg', thumb: '/s/a-200.jpg', size: 10, usedBy: { total: 0, label: null } },
];

const URLS = { browse: '/b', tree: '/t', usage: '/us', upload: '/u', folder: '/f', rename: '/r', move: '/m', delete: '/d' };

function library({ options = {}, can = { edit: true, delete: true }, manage = 'page' } = {}) {
    const moves = [];
    const browsed = [];
    const view = createView({
        api: {
            has: () => true,
            tree: async () => nodes,
            browse: async ({ folder }) => {
                browsed.push(folder);
                return { files: folder === 'media/products' ? files : [], folders: [], foldersMore: false, page: 1, lastPage: 1, total: folder === 'media/products' ? 1 : 0 };
            },
            usage: async () => ({ total: 0, label: null, uses: [] }),
            move: async (paths, to) => {
                moves.push([paths, to]);
                return { moved: Object.fromEntries(paths.map((p) => [p, `${to}/${p.split('/').pop()}`])) };
            },
        },
        config: { root: 'media', can: { view: true, ...can }, urls: URLS, limits: { uploadAccept: ['jpg'] } },
        options: { mode: 'multi', limit: null, kind: 'products', ...options },
        modal: false,
    });
    document.body.append(view.root);
    if (manage === 'page') extend(view, createManageHooks(view));
    if (manage === 'picker') {
        const hooks = pickerHooksFor(view);
        if (hooks) extend(view, hooks);
    }
    return { view, moves, browsed };
}

const row = (view, path) => view.els.tree.querySelectorAll('.mlib-tree__item').find((li) => li.dataset.path === path);

function drag(type, target, data = {}) {
    const e = new Event(type, { bubbles: true, cancelable: true });
    e.dataTransfer = { types: ['text/plain'], effectAllowed: 'all', dropEffect: 'none', setData() {}, getData: () => '', ...data };
    target.dispatchEvent(e);
    return e;
}

const settle = () => new Promise((resolve) => setTimeout(resolve, 0));

test('a product picker opens where its main picture is, before the last folder used', async () => {
    rememberFolder('products', 'media/banners');

    const { view } = library({ options: { start: 'media/products/Demo', folder: 'media/products' } });
    await view.start();
    assert.equal(view.state().path, 'media/products/Demo');
    view.destroy();

    // A picture the field holds still opens its own folder first.
    const held = library({ options: { mode: 'single', value: 'media/products/a.jpg', start: 'media/products/Demo' } });
    await held.view.start();
    assert.equal(held.view.state().path, 'media/products');
    held.view.destroy();
});

test('with no main picture the picker opens in the last folder used', async () => {
    rememberFolder('products', 'media/banners');
    const { view } = library({ options: { start: undefined, folder: 'media/products' } });
    await view.start();
    assert.equal(view.state().path, 'media/banners');
    view.destroy();

    // A start folder that is gone falls back the same way.
    const gone = library({ options: { start: 'media/deleted', folder: 'media/products' } });
    await gone.view.start();
    assert.equal(gone.view.state().path, 'media/banners');
    gone.view.destroy();
});

test('dropping a picture on a folder in the tree moves it there', async () => {
    rememberFolder('products', 'media/products');
    const { view, moves } = library();
    await view.start();

    const tile = view.els.grid.querySelector('.mlib-tile');
    assert.equal(tile.getAttribute('draggable'), 'true');
    drag('dragstart', tile);
    assert.ok(tile.classList.contains('is-dragging'));

    const target = row(view, 'media/banners');
    const over = drag('dragover', target.firstElementChild);
    assert.ok(over.defaultPrevented, 'the folder takes the drop');
    assert.ok(target.classList.contains('is-drop'), 'and is highlighted');

    // The folder the picture already sits in is no target.
    const home = row(view, 'media/products');
    assert.equal(drag('dragover', home.firstElementChild).defaultPrevented, false);
    assert.equal(home.classList.contains('is-drop'), false);

    drag('dragover', target.firstElementChild);
    drag('drop', target.firstElementChild);
    await settle();
    assert.deepEqual(moves, [[['media/products/a.jpg'], 'media/banners']]);
    assert.equal(view.els.tree.querySelector('.is-drop'), null, 'the highlight is gone');
    view.destroy();
});

test('a folder dropped on itself or a folder inside it is refused', async () => {
    rememberFolder('products', 'media/products/Demo');
    const { view, moves } = library();
    await view.start();

    const demo = row(view, 'media/products/Demo');
    assert.equal(demo.firstElementChild.getAttribute('draggable'), 'true');
    assert.equal(row(view, 'media').firstElementChild.getAttribute('draggable'), null, 'the root never moves');

    drag('dragstart', demo.firstElementChild);
    for (const path of ['media/products/Demo', 'media/products/Demo/old', 'media/products']) {
        const li = row(view, path);
        const e = drag('dragover', li.firstElementChild);
        assert.equal(e.defaultPrevented, false, path);
        assert.equal(li.classList.contains('is-drop'), false, path);
        drag('drop', li.firstElementChild);
    }
    await settle();
    assert.deepEqual(moves, []);

    drag('dragstart', row(view, 'media/products/Demo').firstElementChild);
    drag('drop', row(view, 'media/banners').firstElementChild);
    await settle();
    assert.deepEqual(moves, [[['media/products/Demo'], 'media/banners']]);
    view.destroy();
});

test('the old no-brand folder is an ordinary folder that can be dragged and has a full menu', async () => {
    const { view } = library();
    await view.start();
    const li = row(view, 'media/_no_brand_');
    assert.equal(li.firstElementChild.getAttribute('draggable'), 'true');

    li.querySelector('.mlib-tree__more').click();
    const items = document.querySelectorAll('.mlib-menu .menu__item');
    assert.deepEqual(items.map((b) => b.textContent.trim()), ['New folder', 'Rename', 'Move', 'Delete']);
    assert.deepEqual(items.filter((b) => b.getAttribute('aria-disabled') === 'true').map((b) => b.textContent.trim()), []);
    view.closeMenu();
    view.destroy();
});

test('the picker has the folder menu with Move and moves by drag, without the page tools', async () => {
    rememberFolder('products', 'media/products');
    const { view, moves } = library({ manage: 'picker' });
    await view.start();

    assert.equal(view.root.querySelector('.mlib-panel'), null, 'no details panel');
    assert.equal(view.hooks.selectionBar, undefined, 'choosing keeps its own footer');

    const more = row(view, 'media/banners').querySelector('.mlib-tree__more');
    assert.ok(more, 'each folder has its actions button');
    more.click();
    const labels = document.querySelectorAll('.mlib-menu .menu__item').map((b) => b.textContent.trim());
    assert.deepEqual(labels, ['New folder', 'Rename', 'Move', 'Delete']);
    view.closeMenu();

    drag('dragstart', view.els.grid.querySelector('.mlib-tile'));
    drag('drop', row(view, 'media/products/Demo').firstElementChild);
    await settle();
    assert.deepEqual(moves, [[['media/products/a.jpg'], 'media/products/Demo']]);
    view.destroy();
});

test('without edit the picker offers no Move and nothing can be dragged', async () => {
    rememberFolder('products', 'media/products');
    const { view } = library({ manage: 'picker', can: { edit: false, delete: false } });
    await view.start();

    assert.equal(view.els.tree.querySelector('.mlib-tree__more'), null);
    assert.equal(view.els.grid.querySelector('.mlib-tile').getAttribute('draggable'), null);
    assert.equal(row(view, 'media/banners').firstElementChild.getAttribute('draggable'), null);
    view.destroy();
});

test('the current folder row and its actions button are the tree\'s tab stops', async () => {
    rememberFolder('products', 'media/products');
    const { view } = library();
    await view.start();

    const current = row(view, 'media/products');
    assert.equal(current.tabIndex, 0);
    assert.equal(current.firstElementChild.querySelector('.mlib-tree__more').tabIndex, 0);
    assert.equal(row(view, 'media/banners').firstElementChild.querySelector('.mlib-tree__more').tabIndex, -1);
    view.destroy();
});
