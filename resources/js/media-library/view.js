/**
 * The media library's screen: a folder tree with counts and a filter, a grid of pictures with
 * search, sort and two thumbnail sizes, uploads into the folder in view, and a footer that shows
 * what is picked.
 *
 * The same view runs in a near full-screen <dialog> (choosing pictures for a field) and inside a
 * page (the Media library page). The page adds its tools (rename, move, delete, the details
 * panel) through extend(), so this file only chooses; it offers the page a menu, the focused
 * picture and a hook on every change.
 */

import { Selection } from './selection.js';
import { buildTree, filterTree, ancestors, folderLabel } from './tree.js';
import { lastFolder, rememberFolder, thumbSize, rememberThumbSize } from './memory.js';
import { usedByText, checkFiles, typesFor, isVideo, pictureOf, megabytes, formatDuration, unindexed, selectable } from './files.js';
import { icon } from './icons.js';
import { folderNameError, nameTaken, phpTrim } from './names.js';
import { h, hostClass } from './dom.js';
import { dialog, button } from './dialogs.js';

export { h };

export const PHONE = '(max-width: 719px)';
/** Below this width the page's details panel gives way to a Details button. */
export const NARROW = '(max-width: 1099px)';

let views = 0;

/* --------------------------------------------------------------- helpers */

/**
 * Whether the row of folders above the pictures shows. In search results it holds the matching
 * folders. On a phone the tree is hidden, so the row is the only way into a folder's own
 * folders. On a wider screen the tree already lists them, so the row shows only in place of an
 * empty grid, for a folder that holds folders and no pictures of its own.
 */
export function folderRowShows({ searching = false, folders = 0, images = 0, phone = false } = {}) {
    if (!folders) return false;
    return searching || phone || !images;
}

export function formatSize(bytes) {
    const n = Number(bytes) || 0;
    if (n < 1024) return `${n} B`;
    if (n < 1024 * 1024) return `${Math.round(n / 1024)} KB`;
    return `${(n / 1024 / 1024).toFixed(1)} MB`;
}

export const fmt = (n) => Number(n).toLocaleString('en-US');
export const plural = (n, one, many = `${one}s`) => `${fmt(n)} ${n === 1 ? one : many}`;
export const basename = (path) => String(path).split('/').pop();
export const dirname = (path) => String(path).split('/').slice(0, -1).join('/');
const matches = (query) => Boolean(globalThis.matchMedia?.(query).matches);
const isPhone = () => matches(PHONE);

/** The first field message a refusal carries, else its message. */
export function firstMessage(error) {
    if (error?.kind === 'denied') return '';
    const fields = Object.values(error?.fields || {});
    const first = fields.find((list) => Array.isArray(list) && list.length);
    return first ? first[0] : error?.message || 'Something went wrong. Try again.';
}

function highlight(text, term) {
    if (!term) return [text];
    const at = text.toLowerCase().indexOf(term.toLowerCase());
    if (at < 0) return [text];
    return [text.slice(0, at), h('mark', { text: text.slice(at, at + term.length) }), text.slice(at + term.length)];
}

/** What onChoose receives for each picture, whatever the server sent. */
export function describe(file) {
    return {
        path: file.path,
        url: file.url ?? null,
        // A video has no thumb: its picture on a page is a poster chosen there.
        thumb: pictureOf(file),
        name: file.name ?? basename(file.path),
        folder: file.folder ?? dirname(file.path),
        width: file.width ?? null,
        height: file.height ?? null,
        size: file.size ?? 0,
        usedBy: file.usedBy ?? { total: 0, label: null },
        type: isVideo(file) ? 'video' : 'image',
        mime: file.mime ?? null,
        durationMs: file.durationMs ?? null,
    };
}

/** What the view may do: an ability the admin holds and an endpoint the config lists. */
export function abilities(config) {
    const can = config.can || {};
    const urls = config.urls || {};
    return {
        view: Boolean(can.view),
        upload: Boolean(can.upload && urls.upload),
        import: Boolean(can.upload && urls.import),
        folder: Boolean(can.edit && urls.folder),
        rename: Boolean(can.edit && urls.rename),
        move: Boolean(can.edit && urls.move),
        delete: Boolean(can.delete && urls.delete),
        usage: Boolean(can.view && urls.usage),
    };
}

/* ------------------------------------------------------- page extensions */

let manageFactory = null;

/** The Media library page registers its tools here; a view mounted with `manage: true` gets them. */
export function provideManage(factory) {
    manageFactory = factory;
}

/**
 * Fills the view's hook points:
 * - toolbar(view): nodes added to the tools row, before Upload
 * - selectionBar(view): what the footer shows, drawn again on every change
 * - sidePanel(view): a panel beside the pictures
 * - change(view): called when the selection or the focused picture changes
 * - uploadMenu(view): more items for Upload, which then opens a menu
 * - treeMenu({ path, anchor, view }): a folder's menu, from its actions button, its context menu or Shift+F10
 * - canMoveTo(paths, folder) and moveTo(paths, folder): whether pictures or a folder dragged onto a
 *   folder in the tree may go there, and the move itself
 */
export function extend(view, hooks = {}) {
    Object.assign(view.hooks, hooks);
    view.applyHooks();
    return view;
}

export function manageHooksFor(view) {
    return manageFactory ? manageFactory(view) : null;
}

/** A picker dialog's share of the page's tools: the folder menu and moving by drag. */
export function pickerHooksFor(view) {
    const all = manageHooksFor(view);
    if (!all) return null;
    const hooks = {};
    ['toolbar', 'treeMenu', 'canMoveTo', 'moveTo'].forEach((name) => {
        if (all[name]) hooks[name] = all[name];
    });
    return Object.keys(hooks).length ? hooks : null;
}

/* ------------------------------------------------------- no permission */

/** Shown instead of the library to someone without media.view. */
export function createRefusal({ modal, onClose }) {
    const id = `mlib-${(views += 1)}`;
    const title = h('h2', { class: 'mlib-title', id: `${id}-title`, tabindex: '-1', text: 'Media library' });
    const done = h('button', { type: 'button', class: 'btn btn--primary', text: 'Close' });
    const root = h(modal ? 'dialog' : 'div', {
        class: `mlib ${modal ? 'mlib--modal mlib--small' : 'mlib--page mlib--refused'}${hostClass()}`,
        'aria-labelledby': `${id}-title`,
    },
    h('div', { class: 'mlib-frame' },
        h('header', { class: 'mlib-head' }, h('div', { class: 'mlib-heading' }, title)),
        h('div', { class: 'mlib-state mlib-state--refused' },
            h('span', { class: 'mlib-state__icon' }, icon('lock')),
            h('p', { class: 'mlib-state__title', text: 'You need permission to see the media library' })),
        modal ? h('footer', { class: 'mlib-foot mlib-foot--end' }, done) : null));

    done.addEventListener('click', () => onClose?.());
    if (modal) {
        root.addEventListener('close', () => onClose?.());
        root.addEventListener('cancel', (e) => {
            e.preventDefault();
            onClose?.();
        });
    }

    return { root, focus: () => done.focus() };
}

/* ------------------------------------------------------------- the view */

/**
 * @param {object} args
 * @param {object} args.api      requests, from createApi()
 * @param {object} args.config   the page's #media-library-config block
 * @param {object} args.options  open() or mount() options
 * @param {boolean} args.modal   true inside the dialog
 * @param {Function} args.onDone called with the chosen pictures, or null on cancel
 */
export function createView({ api, config, options, modal, onDone }) {
    const id = `mlib-${(views += 1)}`;
    const ROOT = config.root || 'media';
    const limits = config.limits || {};
    const can = abilities(config);
    const mode = options.mode === 'multi' ? 'multi' : 'single';
    const values = Array.isArray(options.value) ? options.value.filter(Boolean) : options.value ? [options.value] : [];
    const kind = options.kind || 'default';
    const accept = (options.accept || limits.accept || []).map((e) => String(e).toLowerCase());
    const pictureUploads = (limits.uploadAccept || ['jpg', 'jpeg', 'png', 'webp']).map((e) => String(e).toLowerCase());
    // Videos are uploaded only where the page's own accept asks for one.
    const videoExtensions = (limits.videoAccept || []).map((e) => String(e).toLowerCase()).filter((e) => accept.includes(e));
    const videoMaxBytes = videoExtensions.length ? Number(limits.videoMaxBytes) || 0 : 0;
    const uploadExtensions = [...pictureUploads, ...(videoMaxBytes ? videoExtensions : [])];
    // A chooser that takes only a video (Choose a video) uploads only videos and offers no import.
    const videoOnly = videoMaxBytes > 0 && accept.length > 0 && accept.every((e) => videoExtensions.includes(e));
    const fileExtensions = videoOnly ? videoExtensions : uploadExtensions;
    // The count and the foot say items once videos are in play.
    const noun = () => (videoExtensions.length || S.files.some(isVideo) ? 'item' : 'picture');
    const maxFiles = limits.maxFiles || 20;
    const inUse = new Set(options.inUse || []);

    const S = {
        path: ROOT, q: '', sort: 'newest', size: thumbSize(), filter: '', expanded: new Set([ROOT]),
        tree: new Map(), files: [], folders: [], foldersMore: false, page: 0, lastPage: 1, total: 0,
        error: null, moreError: null, loadingMore: false, token: 0,
        uploads: [], uploadsDone: 0, running: false, focus: 0, focused: null,
        known: new Map(), closed: false, menu: null,
        sel: new Selection({ mode, limit: mode === 'single' ? 1 : (options.limit ?? null), value: values, inUse: [...inUse] }),
    };

    let searchTimer = 0;
    let observer = null;
    let dragDepth = 0;
    let dragging = null;

    /* ----------------------------------------------------------- skeleton */

    const els = {};
    const iconBtn = (cls, label, name) => h('button', { type: 'button', class: `btn btn--ghost btn--icon ${cls}`.trim(), 'aria-label': label }, icon(name));

    els.title = h('h2', { class: 'mlib-title', id: `${id}-title`, tabindex: '-1', text: options.title || (mode === 'multi' ? 'Add pictures' : 'Choose a picture') });
    els.where = h('p', { class: 'mlib-where' });
    els.close = modal ? iconBtn('mlib-close', 'Close', 'close') : null;

    els.newFolder = can.folder
        ? h('button', { type: 'button', class: 'btn btn--ghost btn--row mlib-newfolder' }, icon('folder-plus'), 'New folder')
        : null;
    els.filter = h('input', { class: 'input input--row', type: 'search', placeholder: 'Filter folders', 'aria-label': 'Filter folders', autocomplete: 'off', maxlength: '120' });
    els.tree = h('ul', { class: 'mlib-tree', role: 'tree', 'aria-label': 'Folders' });
    els.side = h('nav', { class: 'mlib-side', 'aria-labelledby': `${id}-folders` },
        h('div', { class: 'mlib-side__head' }, h('h3', { class: 'mlib-side__title', id: `${id}-folders`, text: 'Folders' }), els.newFolder),
        h('div', { class: 'mlib-filter' }, icon('filter'), els.filter),
        els.tree);

    els.search = h('input', {
        class: 'input', type: 'search', placeholder: 'Search all pictures', 'aria-label': 'Search all pictures',
        autocomplete: 'off', maxlength: String(limits.searchMax || 120),
    });
    els.sort = h('select', { class: 'select mlib-sort', id: `${id}-sort` },
        h('option', { value: 'newest', text: 'Newest first' }),
        h('option', { value: 'name', text: 'Name A to Z' }));
    els.sizes = ['small', 'large'].map((size) => h('button', {
        type: 'button', class: 'seg__opt mlib-size__opt', 'data-size': size, 'aria-pressed': 'false',
        'aria-label': size === 'small' ? 'Small thumbnails' : 'Large thumbnails',
    }, icon(`grid-${size}`)));
    els.upload = can.upload ? h('button', { type: 'button', class: 'btn btn--secondary mlib-upload' },
        icon('upload'), h('span', { class: 'mlib-upload__label', text: 'Upload' }),
        icon('chevron-down', 'mlib-upload__caret')) : null;
    els.file = can.upload ? h('input', {
        type: 'file', multiple: true, hidden: true, tabindex: '-1',
        accept: [...fileExtensions.map((e) => `.${e}`), ...typesFor(fileExtensions)].join(','),
    }) : null;
    els.tools = h('div', { class: 'mlib-tools' },
        h('div', { class: 'mlib-search' }, icon('search'), els.search),
        h('label', { class: 'sr-only', for: `${id}-sort`, text: 'Sort' }), els.sort,
        h('div', { class: 'seg mlib-size', role: 'group', 'aria-label': 'Thumbnail size' }, els.sizes),
        els.upload, els.file);

    els.up = iconBtn('mlib-up', 'Up one folder', 'arrow-left');
    els.crumbs = h('nav', { class: 'mlib-crumbs', 'aria-label': 'Folder path' });
    els.count = h('p', { class: 'mlib-count' });
    els.bar = h('div', { class: 'mlib-bar' }, els.up, els.crumbs, els.count);

    els.folders = h('div', { class: 'mlib-folders' });
    // Uploads in progress or refused sit in their own list above the pictures: they are not
    // options of the listbox.
    els.ups = h('div', { class: 'mlib-grid mlib-ups', role: 'list', 'aria-label': 'Uploads' });
    els.grid = h('div', { class: 'mlib-grid', role: 'listbox', 'aria-label': 'Pictures', tabindex: '-1' });
    els.state = h('div', { class: 'mlib-state', hidden: true });
    els.sentinel = h('div', { class: 'mlib-sentinel', 'aria-hidden': 'true' });
    els.scroll = h('div', { class: 'mlib-scroll' }, els.folders, els.ups, els.grid, els.state, els.sentinel);
    els.dropText = h('p', { class: 'mlib-drop__text' });
    els.drop = h('div', { class: 'mlib-drop', hidden: true }, icon('upload'), els.dropText);
    els.main = h('section', { class: 'mlib-main', 'aria-label': 'Pictures' }, els.tools, els.bar, els.scroll, els.drop);
    els.body = h('div', { class: 'mlib-body' }, els.side, els.main);

    els.picked = h('div', { class: 'mlib-picked' });
    els.cancel = modal ? h('button', { type: 'button', class: 'btn btn--ghost mlib-cancel', text: 'Cancel' }) : null;
    els.choose = options.onChoose || modal ? h('button', { type: 'button', class: 'btn btn--primary mlib-choose', disabled: true }) : null;
    els.actions = h('div', { class: 'mlib-actions' }, els.cancel, els.choose);
    els.foot = h('footer', { class: 'mlib-foot' }, els.picked, els.actions);
    els.live = h('p', { class: 'sr-only', 'aria-live': 'polite' });

    els.frame = h('div', { class: 'mlib-frame' },
        h('header', { class: 'mlib-head' }, h('div', { class: 'mlib-heading' }, els.title, els.where), els.close),
        els.body, els.foot, els.live);
    const root = h(modal ? 'dialog' : 'div', {
        class: `mlib ${modal ? 'mlib--modal' : 'mlib--page'}${config.standalone === true ? ' mlib--standalone' : ''}`, 'aria-labelledby': `${id}-title`,
        'data-mode': mode, 'data-size': S.size,
    }, els.frame);

    const where = (options.where || []).filter(Boolean).map(String);
    if (where.length) {
        els.where.append(icon('image'), h('span', null, h('strong', { text: where[0] }), where.length > 1 ? `, ${where.slice(1).join(', ')}` : ''));
    } else {
        els.where.hidden = true;
    }

    /* --------------------------------------------------------------- tree */

    const nameOf = (path) => S.tree.get(path)?.name ?? (path === ROOT ? 'Media' : basename(path));

    async function loadTree() {
        const data = await api.tree();
        S.tree = buildTree(Array.isArray(data) ? data : []);
        if (!S.tree.has(ROOT)) S.tree.set(ROOT, { path: ROOT, name: 'Media', parent: null, count: 0, fixed: true, children: [] });
    }

    function treeRows() {
        const term = S.filter.trim();
        const keep = term ? filterTree(S.tree, term) : null;
        const rows = [];
        const walk = (path, level) => {
            const node = S.tree.get(path);
            if (!node || (keep && !keep.has(path))) return;
            const open = keep ? true : S.expanded.has(path);
            rows.push({ node, level, open });
            if (open) node.children.forEach((child) => walk(child, level + 1));
        };
        walk(ROOT, 0);
        const matched = term ? [...S.tree.values()].filter((n) => n.path !== ROOT && n.name.toLowerCase().includes(term.toLowerCase())).length : null;
        return { rows, matched };
    }

    function drawTree() {
        const { rows, matched } = treeRows();
        const term = S.filter.trim();
        const items = new Map();
        let top = null;

        rows.forEach(({ node, level, open }) => {
            const hasKids = node.children.length > 0;
            const li = h('li', {
                class: 'mlib-tree__item', role: 'treeitem', 'aria-level': level + 1, 'data-path': node.path,
                'aria-selected': String(node.path === S.path && !S.q), 'aria-expanded': hasKids ? String(open) : null, tabindex: '-1',
            },
            h('div', {
                class: 'mlib-tree__row', style: `--level: ${Math.min(level, 6)}`,
                draggable: view.hooks.moveTo && node.path !== ROOT && !node.fixed ? 'true' : null,
            },
                hasKids
                    ? h('span', { class: 'mlib-tree__toggle', 'aria-hidden': 'true' }, icon('chevron-right'))
                    : h('span', { class: 'mlib-tree__toggle mlib-tree__toggle--none', 'aria-hidden': 'true' }),
                icon(node.path === ROOT ? 'image' : 'folder', 'mlib-tree__icon'),
                h('span', { class: 'mlib-tree__name' }, ...highlight(node.name, term)),
                h('span', { class: 'mlib-tree__count', text: fmt(node.count) }),
                view.hooks.treeMenu ? h('button', {
                    type: 'button', class: 'mlib-tree__more', tabindex: '-1',
                    'aria-label': `Actions for ${node.name}`, 'aria-haspopup': 'menu', 'aria-expanded': 'false',
                }, icon('more')) : null));
            items.set(node.path, li);

            const parent = items.get(node.parent);
            if (!parent) {
                top = li;
            } else {
                let group = [...parent.children].find((c) => c.classList.contains('mlib-tree__group'));
                if (!group) {
                    group = h('ul', { class: 'mlib-tree__group', role: 'group' });
                    parent.append(group);
                }
                group.append(li);
            }
        });

        els.tree.classList.toggle('has-menu', Boolean(view.hooks.treeMenu));
        els.tree.replaceChildren(...(top ? [top] : []));
        if (matched === 0) els.tree.append(h('li', { class: 'mlib-tree__none', role: 'none', text: 'No folder matches.' }));
        syncTreeTabStop();
    }

    const treeItems = () => [...els.tree.querySelectorAll('.mlib-tree__item')];
    const treeItem = (path) => treeItems().find((li) => li.dataset.path === path) || null;

    /** One row is the tree's tab stop, and its actions button is the next one. */
    function setTreeTabStop(current) {
        treeItems().forEach((li) => {
            li.tabIndex = li === current ? 0 : -1;
            const more = li.firstElementChild?.querySelector('.mlib-tree__more');
            if (more) more.tabIndex = li === current ? 0 : -1;
        });
    }

    function syncTreeTabStop() {
        const items = treeItems();
        setTreeTabStop(items.find((li) => li.getAttribute('aria-selected') === 'true') || items[0]);
    }

    function scrollTreeToCurrent() {
        const row = els.tree.querySelector('.mlib-tree__item[aria-selected="true"] > .mlib-tree__row');
        if (!row) return;
        const box = els.tree.getBoundingClientRect();
        const r = row.getBoundingClientRect();
        if (r.top < box.top || r.bottom > box.bottom) els.tree.scrollTop += r.top - box.top - box.height / 3;
    }

    function toggle(path, force) {
        const open = force ?? !S.expanded.has(path);
        if (open) S.expanded.add(path);
        else S.expanded.delete(path);
        drawTree();
        treeItem(path)?.focus();
    }

    els.tree.addEventListener('click', (e) => {
        const li = e.target.closest('.mlib-tree__item');
        const row = e.target.closest('.mlib-tree__row');
        if (!li || !row || row.parentNode !== li) return;
        const more = e.target.closest('.mlib-tree__more');
        if (more && view.hooks.treeMenu) {
            view.hooks.treeMenu({ path: li.dataset.path, anchor: more, view });
            return;
        }
        if (e.target.closest('.mlib-tree__toggle') && li.hasAttribute('aria-expanded')) {
            toggle(li.dataset.path);
            return;
        }
        goFolder(li.dataset.path);
    });

    els.tree.addEventListener('contextmenu', (e) => {
        const li = e.target.closest('.mlib-tree__item');
        if (!li || !view.hooks.treeMenu) return;
        e.preventDefault();
        view.hooks.treeMenu({ path: li.dataset.path, anchor: li.querySelector('.mlib-tree__more') || li, view });
    });

    els.tree.addEventListener('keydown', (e) => {
        const li = e.target.closest('.mlib-tree__item');
        if (!li || e.target.tagName === 'INPUT' || e.target.closest('.mlib-tree__more')) return;
        const items = treeItems();
        const i = items.indexOf(li);
        const path = li.dataset.path;
        const moveTo = (el) => {
            if (!el) return;
            setTreeTabStop(el);
            el.focus();
        };
        switch (e.key) {
            case 'ArrowDown': moveTo(items[i + 1]); break;
            case 'ArrowUp': moveTo(items[i - 1]); break;
            case 'Home': moveTo(items[0]); break;
            case 'End': moveTo(items[items.length - 1]); break;
            case 'ArrowRight':
                if (li.getAttribute('aria-expanded') === 'false') toggle(path, true);
                else if (li.getAttribute('aria-expanded') === 'true') moveTo(items[i + 1]);
                break;
            case 'ArrowLeft':
                if (li.getAttribute('aria-expanded') === 'true' && !S.filter) toggle(path, false);
                else moveTo(items.find((x) => x.dataset.path === S.tree.get(path)?.parent));
                break;
            case 'Enter':
            case ' ':
                goFolder(path, { keepFocus: true });
                break;
            case 'F10':
                if (!e.shiftKey || !view.hooks.treeMenu) return;
                view.hooks.treeMenu({ path, anchor: li.querySelector('.mlib-tree__more') || li, view });
                break;
            case 'ContextMenu':
                if (!view.hooks.treeMenu) return;
                view.hooks.treeMenu({ path, anchor: li.querySelector('.mlib-tree__more') || li, view });
                break;
            default: return;
        }
        e.preventDefault();
    });

    /* --------------------------------------------------- moving by drag */

    function markDrop(target) {
        els.tree.querySelectorAll('.is-drop').forEach((li) => { if (li !== target) li.classList.remove('is-drop'); });
        target?.classList.add('is-drop');
    }

    function startDrag(e, paths, el) {
        dragging = { paths, el };
        el.classList.add('is-dragging');
        if (e.dataTransfer) {
            e.dataTransfer.effectAllowed = 'move';
            try {
                e.dataTransfer.setData('text/plain', paths.join('\n'));
            } catch {
                // The paths stay with the view either way.
            }
        }
    }

    function endDrag() {
        dragging?.el.classList.remove('is-dragging');
        dragging = null;
        markDrop(null);
    }

    /** The tree row under a drag that may take what is dragged, or null. */
    function dropTarget(e) {
        const li = e.target.closest?.('.mlib-tree__item');
        if (!dragging || !li || !els.tree.contains(li) || !view.hooks.canMoveTo) return null;
        return view.hooks.canMoveTo(dragging.paths, li.dataset.path) ? li : null;
    }

    els.grid.addEventListener('dragstart', (e) => {
        const tile = e.target.closest?.('.mlib-tile');
        if (!tile || !view.hooks.moveTo) return;
        const path = tile.dataset.path;
        startDrag(e, S.sel.has(path) ? S.sel.paths() : [path], tile);
    });

    els.tree.addEventListener('dragstart', (e) => {
        const row = e.target.closest?.('.mlib-tree__row');
        const li = row?.parentNode;
        const node = li ? S.tree.get(li.dataset.path) : null;
        if (!node || !view.hooks.moveTo || node.path === ROOT || node.fixed) {
            e.preventDefault();
            return;
        }
        startDrag(e, [node.path], li);
    });

    els.tree.addEventListener('dragover', (e) => {
        if (!dragging) return;
        const li = dropTarget(e);
        markDrop(li);
        if (!li) return;
        e.preventDefault();
        if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
    });

    els.tree.addEventListener('dragleave', (e) => {
        if (dragging && !(e.relatedTarget && els.tree.contains(e.relatedTarget))) markDrop(null);
    });

    els.tree.addEventListener('drop', (e) => {
        const li = dropTarget(e);
        const paths = dragging?.paths;
        endDrag();
        if (!li) return;
        e.preventDefault();
        view.hooks.moveTo(paths, li.dataset.path);
    });

    root.addEventListener('dragend', () => endDrag());

    els.filter.addEventListener('input', () => {
        S.filter = els.filter.value;
        drawTree();
    });

    els.filter.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && els.filter.value) {
            e.preventDefault();
            e.stopPropagation();
            els.filter.value = '';
            S.filter = '';
            drawTree();
            return;
        }
        if (e.key !== 'ArrowDown') return;
        e.preventDefault();
        const items = treeItems();
        const first = S.filter ? items.find((li) => li.firstElementChild?.querySelector('mark')) : items[0];
        first?.focus();
    });

    /* --------------------------------------------------------- new folder */

    els.newFolder?.addEventListener('click', () => startNewFolder(S.path));

    /** Asks for a folder name in a dialog, filled with "New folder", made with a button or Enter. */
    function startNewFolder(parent) {
        if (!can.folder) return;
        const node = S.tree.get(parent);
        const siblings = (node?.children || []).map((c) => S.tree.get(c)?.name).filter(Boolean);
        const d = dialog({ title: 'New folder', where: `In ${nameOf(parent)}`, refocus: () => (treeItem(parent) || els.newFolder || els.search)?.focus() });
        const fieldId = `${id}-new-folder`;
        const input = h('input', {
            class: 'input', type: 'text', maxlength: String(limits.folderNameMax || 60), autocomplete: 'off', id: fieldId,
        });
        input.value = 'New folder';
        const go = button('btn btn--primary', 'Make folder', () => submit());

        async function submit() {
            const name = phpTrim(input.value);
            const problem = folderNameError(input.value, limits.folderNameMax) || (nameTaken(name, siblings) ? `A folder named ${name} already exists here.` : null);
            if (problem) {
                d.setError(problem, input);
                input.focus();
                return;
            }
            go.disabled = true;
            d.setError('', input);
            try {
                const data = await api.makeFolder(parent, name);
                if (S.closed) return;
                d.close();
                await loadTree().catch(() => {});
                announce(`Folder ${name} made.`);
                goFolder(data.path || `${node?.path ?? parent}/${name}`, { keepFocus: true });
            } catch (e) {
                d.setError(firstMessage(e), input);
                go.disabled = false;
                input.focus();
            }
        }

        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                submit();
            }
        });
        d.body.append(h('div', { class: 'field' }, h('label', { class: 'label', for: fieldId, text: 'Folder name' }), input));
        d.actions.append(button('btn btn--ghost', 'Cancel', () => d.close()), go);
        input.focus();
        input.select();
    }

    /* --------------------------------------------------------- navigation */

    function goFolder(path, { keepFocus = false } = {}) {
        S.path = path;
        S.q = '';
        els.search.value = '';
        S.expanded.add(path);
        ancestors(path).forEach((a) => S.expanded.add(a));
        drawTree();
        if (keepFocus) treeItem(path)?.focus();
        return load();
    }

    els.up.addEventListener('click', () => {
        if (S.q) {
            clearSearch();
            return;
        }
        const parent = S.tree.get(S.path)?.parent;
        if (parent) goFolder(parent);
    });

    function clearSearch() {
        clearTimeout(searchTimer);
        S.q = '';
        els.search.value = '';
        drawTree();
        return load();
    }

    els.search.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            const q = els.search.value.trim();
            if (q === S.q) return;
            S.q = q;
            drawTree();
            load();
        }, 250);
    });

    els.search.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && els.search.value) {
            e.preventDefault();
            e.stopPropagation();
            clearSearch();
        }
        if (e.key === 'Enter') e.preventDefault();
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            tileAt(S.focus)?.focus();
        }
    });

    els.sort.addEventListener('change', () => {
        S.sort = els.sort.value;
        load();
    });

    els.sizes.forEach((b) => b.addEventListener('click', () => {
        S.size = b.dataset.size;
        rememberThumbSize(S.size);
        root.dataset.size = S.size;
        syncSize();
    }));

    function syncSize() {
        els.sizes.forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.size === S.size)));
    }

    /* ------------------------------------------------------------ loading */

    function take(data) {
        S.page = data.page || 1;
        S.lastPage = data.lastPage || 1;
        S.total = data.total ?? (data.files || []).length;
        if (S.page === 1) {
            S.folders = data.folders || [];
            S.foldersMore = Boolean(data.foldersMore);
        }
        const fresh = (data.files || []).filter((f) => !S.files.some((x) => x.path === f.path));
        fresh.forEach((f) => S.known.set(f.path, f));
        S.files.push(...fresh);
        return fresh;
    }

    async function load() {
        const token = ++S.token;
        S.error = null;
        S.moreError = null;
        S.files = [];
        S.folders = [];
        S.foldersMore = false;
        S.page = 0;
        S.lastPage = 1;
        S.total = 0;
        S.focus = 0;
        S.focused = null;
        els.scroll.scrollTop = 0;
        drawBar();
        showLoading(false);
        try {
            const data = await api.browse({ folder: S.path, q: S.q, sort: S.sort, page: 1 });
            if (token !== S.token || S.closed) return false;
            take(data);
        } catch (e) {
            if (token !== S.token || S.closed) return false;
            S.error = e;
        }
        drawFolders();
        drawGrid();
        drawCount();
        drawFoot();
        if (!S.error) announce(S.q ? `${plural(S.total, noun())} found` : `${nameOf(S.path)}, ${plural(S.total, noun())}`);
        else announce(`${S.q ? 'The search did not finish' : `${nameOf(S.path)} did not load`}. ${S.error.message}`);
        return true;
    }

    /** The next page of the list in view. Resolves true when tiles were added. */
    async function more() {
        if (S.loadingMore || S.error || S.page >= S.lastPage) return false;
        S.loadingMore = true;
        S.moreError = null;
        els.grid.append(...Array.from({ length: 6 }, skeletonTile));
        const token = S.token;
        try {
            const data = await api.browse({ folder: S.path, q: S.q, sort: S.sort, page: S.page + 1 });
            if (token !== S.token || S.closed) return false;
            appendTiles(take(data));
            return true;
        } catch (e) {
            if (token !== S.token) return false;
            S.moreError = e;
            announce(`More pictures did not load. ${e.message}`);
            return false;
        } finally {
            S.loadingMore = false;
            if (token === S.token && !S.closed) {
                els.grid.querySelectorAll('.mlib-tile--sk').forEach((t) => t.remove());
                drawState();
            }
        }
    }

    function showLoading(tree) {
        els.state.hidden = true;
        els.folders.className = 'mlib-folders';
        els.folders.replaceChildren();
        els.grid.setAttribute('aria-busy', 'true');
        els.grid.replaceChildren(...Array.from({ length: 18 }, skeletonTile));
        els.count.textContent = '';
        if (tree) {
            els.tree.replaceChildren(...Array.from({ length: 8 }, () => h('li', { class: 'mlib-sk mlib-tree__sk', role: 'none', 'aria-hidden': 'true' })));
            els.crumbs.replaceChildren(h('span', { class: 'mlib-sk mlib-crumbs__sk', 'aria-hidden': 'true' }));
            drawFoot();
        }
    }

    function skeletonTile() {
        return h('div', { class: 'mlib-tile mlib-tile--sk', 'aria-hidden': 'true' },
            h('span', { class: 'mlib-tile__img mlib-sk' }), h('span', { class: 'mlib-sk mlib-sk__name' }));
    }

    function drawBar() {
        const atRoot = !S.q && S.path === ROOT;
        els.up.hidden = atRoot;
        els.up.setAttribute('aria-label', S.q ? 'Back to folders' : 'Up one folder');
        els.bar.classList.toggle('is-root', atRoot);
        if (S.q) {
            els.crumbs.replaceChildren(
                h('span', { class: 'mlib-crumbs__here' }, `Results for "${S.q}"`),
                h('button', { type: 'button', class: 'link mlib-crumbs__clear', onclick: () => clearSearch() }, 'Clear search'));
            return;
        }
        const chain = [...ancestors(S.path), S.path];
        const parts = [];
        chain.forEach((p, i) => {
            if (i) parts.push(icon('chevron-right', 'mlib-crumbs__sep'));
            parts.push(i === chain.length - 1
                ? h('span', { class: 'mlib-crumbs__here', 'aria-current': 'location', text: nameOf(p) })
                : h('button', { type: 'button', class: 'mlib-crumbs__link', onclick: () => goFolder(p), text: nameOf(p) }));
        });
        els.crumbs.replaceChildren(...parts);
    }

    function drawCount() {
        const live = S.uploads.filter((u) => u.state !== 'failed');
        if (live.length) {
            const done = S.uploadsDone;
            const all = live.length + done;
            els.count.className = 'mlib-count mlib-count--busy';
            els.count.textContent = `Uploading ${Math.min(done + 1, all)} of ${all} to ${nameOf(live[0].to)}`;
            return;
        }
        S.uploadsDone = 0;
        els.count.className = 'mlib-count';
        if (S.error) {
            els.count.textContent = '';
            return;
        }
        const kids = S.tree.get(S.path)?.children.length || 0;
        const bits = [plural(S.total, noun())];
        if (S.q && S.folders.length) bits.unshift(`${plural(S.folders.length, 'folder')}${S.foldersMore ? ' or more' : ''}`);
        if (!S.q && kids && !S.total) bits.splice(0, 1);
        if (!S.q && kids && rowShows()) bits.push(plural(kids, 'folder'));
        els.count.textContent = bits.join(', ');
    }

    /* The folder's own folders, or the folders that match a search. */
    function drawFolders() {
        const rowsFor = (list, showWhere) => list.map((f) => {
            const parent = dirname(f.path);
            const count = S.tree.get(f.path)?.count ?? f.count ?? 0;
            return h('button', { type: 'button', class: 'mlib-fchip', onclick: () => goFolder(f.path) },
                icon('folder', 'mlib-fchip__icon'),
                h('span', { class: 'mlib-fchip__name' }, h('span', { class: 'mlib-fchip__label' }, ...highlight(f.name, S.q)),
                    showWhere ? h('span', { class: 'mlib-fchip__where', text: `in ${folderLabel(parent)}` }) : null),
                h('span', { class: 'mlib-fchip__count', text: fmt(count) }),
                icon('chevron-right', 'mlib-fchip__go'));
        });

        if (S.error || !rowShows()) {
            els.folders.className = 'mlib-folders';
            els.folders.replaceChildren();
            return;
        }
        els.folders.className = S.q ? 'mlib-folders is-results' : 'mlib-folders is-rows';
        els.folders.replaceChildren(...rowsFor(S.folders, Boolean(S.q)));
        if (S.q && S.foldersMore) {
            els.folders.append(h('p', { class: 'mlib-folders__more', text: 'More folders match.' }));
        }
    }

    function rowShows() {
        return folderRowShows({ searching: Boolean(S.q), folders: S.folders.length, images: S.total, phone: isPhone() });
    }

    function drawGrid() {
        els.grid.setAttribute('aria-busy', 'false');
        els.grid.setAttribute('aria-multiselectable', String(mode === 'multi'));
        els.ups.replaceChildren(...S.uploads.filter((u) => u.to === S.path && !S.q).map(uploadTile));
        els.grid.replaceChildren(...(S.error ? [] : S.files.map((f, i) => fileTile(f, i))));
        syncTabStops();
        drawState();
        watchSentinel();
    }

    function appendTiles(fresh) {
        const start = S.files.length - fresh.length;
        els.grid.append(...fresh.map((f, i) => fileTile(f, start + i)));
        syncTabStops();
    }

    function stateBox(kindClass, iconName, title, text, action) {
        els.state.hidden = false;
        els.state.className = `mlib-state${kindClass ? ` ${kindClass}` : ''}`;
        els.state.replaceChildren(...[h('span', { class: 'mlib-state__icon' }, icon(iconName)), title,
            text ? h('p', { class: 'mlib-state__text', text }) : null, action].filter(Boolean));
    }

    function drawState() {
        if (S.error) {
            const title = S.q ? 'The search did not finish' : `${nameOf(S.path)} did not load`;
            stateBox('mlib-state--error', 'alert', h('p', { class: 'mlib-state__title', text: title }), S.error.message,
                h('button', { type: 'button', class: 'btn btn--secondary', onclick: () => load() }, 'Try again'));
            return;
        }
        if (S.moreError) {
            stateBox('mlib-state--error mlib-state--more', 'alert', h('p', { class: 'mlib-state__title', text: 'More pictures did not load' }), S.moreError.message,
                h('button', { type: 'button', class: 'btn btn--secondary', onclick: () => more() }, 'Try again'));
            return;
        }
        const shownUploads = S.uploads.some((u) => u.to === S.path && !S.q);
        const empty = !S.files.length && !shownUploads;
        // A folder's own folders show above the grid, so one with folders and no loose pictures is not empty.
        if (!empty || S.folders.length) {
            els.state.hidden = true;
            return;
        }
        if (S.q) {
            stateBox('', 'search', h('p', { class: 'mlib-state__title' }, 'Nothing named ', h('q', { text: S.q })), '',
                h('button', { type: 'button', class: 'btn btn--secondary', onclick: () => clearSearch() }, 'Clear search'));
            return;
        }
        // A picker for a video alone says so in labels only.
        if (videoOnly) {
            stateBox('', 'video', h('p', { class: 'mlib-state__title', text: 'No videos' }), '',
                can.upload ? h('button', { type: 'button', class: 'btn btn--secondary', onclick: () => pickFiles(videoExtensions, false) }, icon('upload'), 'Upload video') : null);
            return;
        }
        stateBox('', 'image', h('p', { class: 'mlib-state__title', text: `No pictures in ${nameOf(S.path)}` }),
            '',
            can.upload ? h('button', { type: 'button', class: 'btn btn--secondary', onclick: () => els.file.click() }, icon('upload'), 'Upload pictures') : null);
    }

    function watchSentinel() {
        observer?.disconnect();
        if (typeof IntersectionObserver === 'undefined') return;
        // On a phone the page scrolls with the window rather than inside the frame.
        const scrolls = getComputedStyle(els.scroll).overflowY !== 'visible';
        observer = new IntersectionObserver((entries) => {
            if (entries.some((e) => e.isIntersecting)) more();
        }, { root: scrolls ? els.scroll : null, rootMargin: '0px 0px 600px 0px' });
        observer.observe(els.sentinel);
    }

    // The Media library page selects every listed file, a video with no library row included,
    // to rename, move or delete it; a picker keeps to its accept and never offers that video.
    const manage = options.manage === true;
    const choosable = (path) => selectable(path, S.known.get(path), { manage, accept });

    function fileTile(f, index) {
        const n = S.sel.number(f.path);
        const picked = S.sel.has(f.path);
        const dims = f.width && f.height ? `${f.width} × ${f.height}` : '';
        const length = isVideo(f) ? formatDuration(f.durationMs) : '';
        const added = inUse.has(f.path) && mode === 'multi';
        const off = !choosable(f.path) || S.sel.disabled(f.path);
        return h('div', {
            class: `mlib-tile${off ? ' is-off' : ''}`, role: 'option', id: `${id}-tile-${index}`, 'data-index': index, 'data-path': f.path,
            'aria-selected': String(picked), 'aria-disabled': off ? 'true' : null, tabindex: '-1', draggable: view.hooks.moveTo ? 'true' : null,
            'aria-label': [f.name, isVideo(f) ? 'video' : null, length || null, dims ? `${f.width} by ${f.height}` : null, formatSize(f.size), added ? 'already added' : null,
                unindexed(f) ? 'not indexed' : null, !choosable(f.path) ? 'cannot be chosen here' : null, S.q ? `in ${folderLabel(f.folder)}` : null].filter(Boolean).join(', '),
        },
        h('span', { class: `mlib-tile__img${isVideo(f) ? ' mlib-tile__img--video' : ''}` },
            isVideo(f)
                ? icon('video', 'mlib-tile__video')
                : h('img', { src: pictureOf(f), alt: '', loading: 'lazy', decoding: 'async', width: '240', height: '240', draggable: 'false' }),
            added ? h('span', { class: 'mlib-tile__pill', text: 'Already added' }) : null,
            !added && unindexed(f) ? h('span', { class: 'mlib-tile__pill', text: 'Not indexed' }) : null,
            h('span', { class: 'mlib-tile__mark', 'aria-hidden': 'true' }, markContent(picked, n)),
            h('span', { class: 'mlib-tile__meta', 'aria-hidden': 'true', text: [length || dims, formatSize(f.size)].filter(Boolean).join(' · ') })),
        h('span', { class: 'mlib-tile__text', 'aria-hidden': 'true' },
            h('span', { class: 'mlib-tile__name' }, ...highlight(f.name, S.q)),
            S.q ? h('span', { class: 'mlib-tile__where', text: folderLabel(f.folder) }) : null));
    }

    function markContent(picked, n) {
        if (!picked) return null;
        return mode === 'multi' ? String(n) : icon('check');
    }

    function uploadTile(u) {
        if (u.state === 'failed') {
            return h('div', { class: 'mlib-tile mlib-tile--up mlib-tile--failed', role: 'listitem' },
                h('span', { class: 'mlib-tile__img' }, icon('alert', 'mlib-tile__alert'),
                    h('button', { type: 'button', class: 'mlib-tile__dismiss', 'aria-label': `Dismiss ${u.name}`, onclick: () => dismissUpload(u.id) }, icon('close'))),
                h('span', { class: 'mlib-tile__text' }, h('span', { class: 'mlib-tile__name', text: u.name }), h('span', { class: 'mlib-tile__note', text: u.error })));
        }
        const queued = u.state === 'queued';
        const bar = h('progress', { class: 'mlib-tile__progress', max: '100', 'aria-label': `Uploading ${u.name}` });
        bar.value = u.progress || 0;
        return h('div', { class: `mlib-tile mlib-tile--up${queued ? ' mlib-tile--queued' : ''}`, role: 'listitem', 'data-up': u.id },
            h('span', { class: 'mlib-tile__img' }, u.src ? h('img', { src: u.src, alt: '', draggable: 'false' }) : null, bar),
            h('span', { class: 'mlib-tile__text' }, h('span', { class: 'mlib-tile__name', text: u.name }),
                h('span', { class: 'mlib-tile__note', text: queued ? 'Waiting' : `${u.progress || 0}%` })));
    }

    /** Moves one tile's bar and percentage without drawing the grid again. */
    function showProgress(u, percent) {
        u.progress = percent;
        const tile = els.ups.querySelector(`[data-up="${u.id}"]`);
        if (!tile) return;
        tile.querySelector('.mlib-tile__progress').value = percent;
        tile.querySelector('.mlib-tile__note').textContent = `${percent}%`;
    }

    /* ----------------------------------------------------------- choosing */

    const tiles = () => [...els.grid.querySelectorAll('.mlib-tile[role="option"]')];
    const tileAt = (i) => tiles().find((t) => Number(t.dataset.index) === i) || null;

    function syncTabStops() {
        const list = tiles();
        list.forEach((t) => { t.tabIndex = Number(t.dataset.index) === S.focus ? 0 : -1; });
        if (!tileAt(S.focus) && list[0]) list[0].tabIndex = 0;
    }

    function roomMessage() {
        const limit = S.sel.limit;
        announce(`${limit === 1 ? 'Only 1 picture fits' : `Only ${limit} pictures fit`}. Remove one to pick another.`);
        const room = els.picked.querySelector('.mlib-sum__room');
        if (room) {
            room.classList.remove('is-nudged');
            void room.offsetWidth;
            room.classList.add('is-nudged');
        }
    }

    function select(path, { range = false } = {}) {
        if (!choosable(path)) return;
        if (mode === 'single') {
            S.sel.set(path);
        } else {
            if (S.sel.disabled(path)) return;
            if (!S.sel.has(path) && S.sel.full()) {
                roomMessage();
                return;
            }
            S.sel.toggle(path, { range, list: S.files.map((f) => f.path) });
            if (range && S.sel.full()) roomMessage();
        }
        syncMarks(path);
        drawFoot();
    }

    function syncMarks(justPicked) {
        tiles().forEach((t) => {
            const picked = S.sel.has(t.dataset.path);
            t.setAttribute('aria-selected', String(picked));
            t.classList.toggle('is-picked-now', t.dataset.path === justPicked && picked);
            t.querySelector('.mlib-tile__mark').replaceChildren(...[markContent(picked, S.sel.number(t.dataset.path))].filter(Boolean));
        });
    }

    els.grid.addEventListener('click', (e) => {
        const tile = e.target.closest('.mlib-tile[role="option"]');
        if (!tile) return;
        S.focus = Number(tile.dataset.index);
        S.focused = tile.dataset.path;
        syncTabStops();
        tile.focus({ preventScroll: true });
        select(tile.dataset.path, { range: e.shiftKey });
    });

    els.grid.addEventListener('dblclick', (e) => {
        const tile = e.target.closest('.mlib-tile[role="option"]');
        if (tile && mode === 'single' && els.choose && S.sel.has(tile.dataset.path)) choose();
    });

    function columns() {
        const list = tiles();
        if (list.length < 2) return 1;
        const top = list[0].offsetTop;
        const i = list.findIndex((t) => t.offsetTop !== top);
        return i < 0 ? list.length : i;
    }

    els.grid.addEventListener('keydown', async (e) => {
        const tile = e.target.closest('.mlib-tile[role="option"]');
        if (!tile) return;
        const i = Number(tile.dataset.index);
        const cols = columns();
        const known = S.files.length - 1;
        const last = S.total - 1;
        let next = null;
        switch (e.key) {
            case 'ArrowRight': next = Math.min(last, i + 1); break;
            case 'ArrowLeft': next = Math.max(0, i - 1); break;
            case 'ArrowDown': next = i + cols <= last ? i + cols : i; break;
            case 'ArrowUp':
                if (i - cols < 0) {
                    e.preventDefault();
                    els.search.focus();
                    return;
                }
                next = i - cols;
                break;
            case 'Home': next = 0; break;
            case 'End': next = known; break;
            case 'PageDown': next = Math.min(last, i + cols * 4); break;
            case 'PageUp': next = Math.max(0, i - cols * 4); break;
            case ' ':
                e.preventDefault();
                S.focused = tile.dataset.path;
                select(tile.dataset.path);
                return;
            case 'Enter':
                e.preventDefault();
                if (!els.choose) return;
                if (!S.sel.has(tile.dataset.path) && (mode === 'single' || !S.sel.paths().length)) select(tile.dataset.path);
                choose();
                return;
            default: return;
        }
        e.preventDefault();
        // Arrow keys past the loaded pictures load the next batch.
        while (next > S.files.length - 1 && (await more()));
        next = Math.min(next, S.files.length - 1);
        S.focus = next;
        syncTabStops();
        const t = tileAt(next);
        if (!t) return;
        t.focus({ preventScroll: true });
        t.scrollIntoView({ block: 'nearest' });
        S.focused = t.dataset.path;
        if (mode === 'single' && !e.shiftKey) select(t.dataset.path);
        else if (mode === 'multi' && e.shiftKey) select(t.dataset.path, { range: true });
        else changed();
    });

    function thumbOf(file, cls) {
        const src = pictureOf(file);
        return src ? h('img', { class: cls, src, alt: '' }) : h('span', { class: `${cls} mlib-blank` }, icon(isVideo(file) ? 'video' : 'image'));
    }

    function drawFoot() {
        if (view.hooks.selectionBar) {
            els.picked.replaceChildren(...[view.hooks.selectionBar(view)].flat().filter(Boolean));
        } else if (mode === 'single') {
            drawFootSingle();
        } else {
            drawFootMulti();
        }
        if (els.choose) {
            els.choose.textContent = S.sel.buttonLabel();
            els.choose.disabled = S.sel.paths().length === 0;
        }
        els.foot.hidden = !els.choose && !els.picked.childElementCount;
        changed();
    }

    /** Tells the page the selection or the focused picture may have changed. */
    function changed() {
        view.hooks.change?.(view);
    }

    function drawFootSingle() {
        const path = S.sel.paths()[0];
        if (!path) {
            els.picked.replaceChildren(...(isPhone() ? [] : [h('p', { class: 'mlib-none', text: 'Nothing selected' })]));
            return;
        }
        const known = S.known.has(path);
        const f = describe(S.known.get(path) || { path });
        const meta = [
            isVideo(f) ? formatDuration(f.durationMs) || null : null,
            f.width && f.height ? `${f.width} × ${f.height}` : null,
            known ? formatSize(f.size) : null,
            folderLabel(f.folder),
            known ? usedByText(f.usedBy) || 'Not used' : null,
        ].filter(Boolean);
        els.picked.replaceChildren(h('div', { class: 'mlib-one' },
            thumbOf(S.known.get(path), 'mlib-one__thumb'),
            h('div', { class: 'mlib-one__text' },
                h('span', { class: 'mlib-one__name', text: f.name }),
                h('span', { class: 'mlib-one__meta' }, ...meta.map((text) => h('span', { text }))))));
    }

    function drawFootMulti() {
        const picked = S.sel.paths();
        const n = picked.length;
        const room = S.sel.remaining();
        els.picked.replaceChildren(...[
            n ? h('ol', { class: 'mlib-many', 'aria-label': 'Picked, in order' }, ...picked.map((p, i) => {
                const file = S.known.get(p);
                const name = file?.name ?? basename(p);
                return h('li', null, h('button', {
                    type: 'button', class: 'mlib-many__thumb', 'aria-label': `Remove ${name}`,
                    onclick: () => {
                        S.sel.remove(p);
                        syncMarks();
                        drawFoot();
                        (els.picked.querySelector('.mlib-many__thumb') || els.grid.querySelector('[tabindex="0"]'))?.focus();
                    },
                }, thumbOf(file, 'mlib-many__img'), h('span', { class: 'mlib-many__n', 'aria-hidden': 'true', text: String(i + 1) }),
                h('span', { class: 'mlib-many__x', 'aria-hidden': 'true' }, icon('close'))));
            })) : null,
            h('div', { class: 'mlib-sum' },
                h('span', { class: 'mlib-sum__count', text: n ? `${fmt(n)} selected` : 'None selected' }),
                room === null ? null : h('span', {
                    class: `mlib-sum__room${room === 0 ? ' is-full' : ''}`,
                    text: room === 0 ? 'No more fit' : `${room} more ${room === 1 ? 'fits' : 'fit'}`,
                })),
            n ? h('button', {
                type: 'button', class: 'link mlib-clear',
                onclick: () => {
                    S.sel.paths().forEach((p) => S.sel.remove(p));
                    syncMarks();
                    drawFoot();
                },
            }, 'Clear') : null,
        ].filter(Boolean));
    }

    function choose() {
        const picked = S.sel.paths();
        if (!picked.length) return;
        rememberFolder(kind, S.path);
        finish(picked.map((p) => describe(S.known.get(p) || { path: p })));
    }

    els.choose?.addEventListener('click', choose);
    els.cancel?.addEventListener('click', () => finish(null));
    els.close?.addEventListener('click', () => finish(null));

    function finish(chosen) {
        if (S.closed) return;
        if (!modal && chosen === null) return;
        onDone?.(chosen);
    }

    if (modal) {
        // However the dialog closes, the same cleanup runs: finish() is the one way out.
        root.addEventListener('close', () => finish(null));
        root.addEventListener('cancel', (e) => {
            e.preventDefault();
            if (S.menu) {
                closeMenu();
                return;
            }
            if (!els.drop.hidden) {
                showDrop(false);
                return;
            }
            finish(null);
        });
    }

    root.addEventListener('keydown', (e) => {
        if (e.key === '/' && !['INPUT', 'SELECT', 'TEXTAREA'].includes(e.target.tagName)) {
            e.preventDefault();
            els.search.focus();
            els.search.select();
            return;
        }
        if (!modal || e.key !== 'Tab') return;
        // Tab stays inside the library: header, folders, tools, pictures, footer.
        const focusable = [...root.querySelectorAll('button, input, select, a[href], [tabindex="0"]')]
            .filter((el) => !el.disabled && el.offsetParent !== null && !el.closest('[hidden]') && el.tabIndex >= 0);
        if (!focusable.length) return;
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (e.shiftKey && document.activeElement === first) {
            e.preventDefault();
            last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault();
            first.focus();
        }
    });

    /* ------------------------------------------------------------ uploads */

    if (can.upload) {
        els.upload.addEventListener('click', () => {
            const more = uploadMore();
            const limited = videoMaxBytes && limits.videoServerLimited;
            if (!more.length && !videoMaxBytes) {
                pickFiles(uploadExtensions, true);
                return;
            }
            // Where videos are taken, pictures and the video are two lines, each with what it
            // takes; a chooser for a video alone offers only the video line.
            const limitId = `${id}-video-limit`;
            openMenu(els.upload, [
                videoOnly ? null : videoMaxBytes
                    ? { label: 'Pictures', icon: 'image', hint: formats(pictureUploads), run: () => pickFiles(pictureUploads, true) }
                    : { label: 'Upload pictures', icon: 'upload', run: () => pickFiles(uploadExtensions, true) },
                videoMaxBytes ? { label: 'Video', icon: 'video', hint: formats(videoExtensions), describedBy: limited ? limitId : null, run: () => pickFiles(videoExtensions, false) } : null,
                ...more,
                limited ? { sep: true } : null,
                limited ? { note: 'Server limit: ', value: `${megabytes(videoMaxBytes)} MB`, id: limitId } : null,
            ]);
        });
        els.file.addEventListener('change', () => {
            const files = [...els.file.files];
            els.file.value = '';
            pickFiles(fileExtensions, true, false);
            if (files.length) upload(files);
        });

        const hasFiles = (e) => [...(e.dataTransfer?.types || [])].includes('Files');
        els.main.addEventListener('dragenter', (e) => {
            if (!hasFiles(e)) return;
            dragDepth += 1;
            showDrop(true);
        });
        els.main.addEventListener('dragover', (e) => {
            if (hasFiles(e)) e.preventDefault();
        });
        els.main.addEventListener('dragleave', () => {
            dragDepth = Math.max(0, dragDepth - 1);
            if (!dragDepth) showDrop(false);
        });
        els.main.addEventListener('drop', (e) => {
            if (!hasFiles(e)) return;
            e.preventDefault();
            dragDepth = 0;
            showDrop(false);
            const files = [...(e.dataTransfer?.files || [])];
            if (files.length) upload(files);
        });
    }

    /** Opens the file chooser for these extensions (or only sets it back, with open false). */
    function pickFiles(extensions, many, open = true) {
        els.file.accept = [...extensions.map((e) => `.${e}`), ...typesFor(extensions)].join(',');
        els.file.multiple = many;
        if (open) els.file.click();
    }

    /** Extensions as people say them: JPG, PNG, WebP; MP4, MOV, WebM. */
    function formats(extensions) {
        const say = { jpg: 'JPG', jpeg: 'JPG', png: 'PNG', webp: 'WebP', gif: 'GIF', mp4: 'MP4', mov: 'MOV', webm: 'WebM' };
        return [...new Set(extensions.map((e) => say[e] || e.toUpperCase()))].join(', ');
    }

    /**
     * What Upload's menu offers beside uploading: import from a web address when that endpoint is
     * open and pictures can be chosen (the import takes pictures only), then a page's own items.
     */
    function uploadMore() {
        return [
            can.import && !videoOnly ? { label: 'Import from a web address', icon: 'link', run: () => importDialog() } : null,
            ...(view.hooks.uploadMenu ? [view.hooks.uploadMenu(view)].flat() : []),
        ].filter(Boolean);
    }

    /** Imports one picture from a web address into the folder in view; it is then picked, as an upload is. */
    function importDialog() {
        const into = S.path;
        const d = dialog({ title: 'Import from a web address', where: `Into ${nameOf(into)}`, refocus: () => (els.upload?.isConnected ? els.upload : els.search).focus() });
        const fieldId = `${id}-import-url`;
        const input = h('input', {
            class: 'input', type: 'url', inputmode: 'url', placeholder: 'https://example.com/photo.jpg', autocomplete: 'off', id: fieldId,
        });
        const go = button('btn btn--primary', 'Import', () => submit());

        async function submit() {
            const url = input.value.trim();
            if (!url) {
                d.setError('Paste the address of a JPG, PNG or WebP picture.', input);
                input.focus();
                return;
            }
            go.disabled = true;
            go.setAttribute('aria-busy', 'true');
            input.disabled = true;
            d.setError('', input);
            try {
                const data = await api.importUrl(url, into);
                if (S.closed) return;
                const file = (data.files || [])[0];
                d.close();
                const picked = file ? takeNew(file, into) : false;
                announce(file ? `${file.name} imported${picked ? ' and selected' : ''}.` : 'Imported.');
                loadTree().then(() => !S.closed && drawTree()).catch(() => {});
            } catch (e) {
                d.setError(firstMessage(e), input);
                go.disabled = false;
                go.removeAttribute('aria-busy');
                input.disabled = false;
                input.focus();
            }
        }

        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                submit();
            }
        });
        d.body.append(h('div', { class: 'field' },
            h('label', { class: 'label', for: fieldId, text: 'Picture address' }), input));
        d.actions.append(button('btn btn--ghost', 'Cancel', () => d.close()), go);
        input.focus();
    }

    /**
     * A picture just stored (uploaded or imported) into `to`: shown first in that folder and
     * picked, as far as the mode and the limit allow. Resolves whether it was picked.
     */
    function takeNew(file, to) {
        S.known.set(file.path, file);
        if (S.path === to && !S.q) {
            S.files = [file, ...S.files.filter((x) => x.path !== file.path)];
            S.total += 1;
        }
        let picked = false;
        if (choosable(file.path)) {
            if (mode === 'single') {
                S.sel.set(file.path);
                picked = true;
            } else {
                picked = S.sel.add([file.path]).length > 0;
            }
        }
        const keep = els.scroll.scrollTop;
        drawGrid();
        els.scroll.scrollTop = keep;
        drawCount();
        drawFoot();
        return picked;
    }

    function showDrop(on) {
        els.drop.hidden = !on;
        els.dropText.textContent = `Drop to upload to ${nameOf(S.path)}`;
    }

    let uploadIds = 0;

    function upload(files) {
        if (S.q) clearSearch();
        const to = S.path;
        const { refused } = checkFiles(files, { maxBytes: limits.maxBytes, extensions: pictureUploads, videoMaxBytes, videoExtensions });
        const reasons = new Map(refused.map((r) => [r.file, r.reason]));
        let room = maxFiles;
        const added = files.map((file) => {
            let error = reasons.get(file) || '';
            if (!error && room <= 0) error = `Upload at most ${maxFiles} pictures at a time.`;
            if (!error) room -= 1;
            return {
                id: `${id}-up-${(uploadIds += 1)}`, name: file.name, file, to, error,
                state: error ? 'failed' : 'queued',
                // Only a picture is previewed: a video's preview would be a broken img.
                src: !error && String(file.type).startsWith('image/') && globalThis.URL?.createObjectURL ? URL.createObjectURL(file) : null,
            };
        });
        S.uploads = [...added, ...S.uploads];
        drawGrid();
        drawCount();
        const going = added.filter((u) => !u.error).length;
        const refusedText = added.filter((u) => u.error).map((u) => u.error);
        announce([going ? `Uploading ${plural(going, 'picture')} to ${nameOf(to)}.` : 'Nothing was uploaded.', ...refusedText].join(' '));
        runUploads();
    }

    function redrawUpload(u) {
        const tile = els.ups.querySelector(`[data-up="${u.id}"]`);
        if (tile) tile.replaceWith(uploadTile(u));
    }

    async function runUploads() {
        if (S.running) return;
        S.running = true;
        let next;
        let last = null;
        const refusedNow = [];
        while (!S.closed && (next = S.uploads.find((u) => u.state === 'queued'))) {
            const sending = next;
            sending.state = 'sending';
            sending.progress = 0;
            redrawUpload(sending);
            drawCount();
            try {
                const data = await api.upload([sending.file], sending.to, { onProgress: (p) => showProgress(sending, p) });
                if (S.closed) break;
                last = finishUpload(sending, (data.files || [])[0]) || last;
            } catch (e) {
                if (S.closed) break;
                if (e.kind === 'denied') {
                    if (sending.src) URL.revokeObjectURL(sending.src);
                    dismissUpload(sending.id);
                    continue;
                }
                sending.state = 'failed';
                sending.error = firstMessage(e);
                if (sending.src) URL.revokeObjectURL(sending.src);
                sending.src = null;
                redrawUpload(sending);
                drawCount();
                refusedNow.push(sending.error);
                announce(refusedNow[refusedNow.length - 1]);
            }
        }
        S.running = false;
        if (S.closed) return;
        // Counts in the tree include the new pictures.
        loadTree().then(() => !S.closed && drawTree()).catch(() => {});
        // The last word names every refusal, so one said while another file was sending is not lost.
        const done = last ? [`${last.file.name} uploaded${last.picked ? ' and selected' : ''}.`] : [];
        if (done.length || refusedNow.length) announce([...done, ...refusedNow].join(' '));
    }

    function finishUpload(u, file) {
        S.uploads = S.uploads.filter((x) => x !== u);
        S.uploadsDone += 1;
        if (u.src) URL.revokeObjectURL(u.src);
        if (!file) {
            drawGrid();
            drawCount();
            return null;
        }
        return { file, picked: takeNew(file, u.to) };
    }

    function dismissUpload(uploadId) {
        S.uploads = S.uploads.filter((u) => u.id !== uploadId);
        drawGrid();
        drawCount();
        (tileAt(S.focus) || els.search).focus();
    }

    /* --------------------------------------------------------------- menus */

    /**
     * A small menu under `anchor`. Items are { label, icon, hint, disabled, danger, run }; a
     * disabled item stays in the list with its hint, so the reason an action is missing is said
     * rather than hidden. Arrow keys move, Esc and Tab close, and focus goes back to the anchor.
     */
    function openMenu(anchor, items) {
        closeMenu(false);
        const list = items.filter(Boolean);
        if (!list.length) return null;

        // A separator and a note (a line of fact, not an action) are drawn but never focused.
        const extras = new Map();
        const actions = list.filter((item) => {
            if (item.sep) extras.set(item, h('hr', { class: 'menu__sep' }));
            else if (item.note) {
                // role none keeps it out of the menu's items; the item it speaks for points at it with aria-describedby.
                extras.set(item, h('div', { class: 'menu__item mlib-menu__item mlib-menu__note', role: 'none', id: item.id || null },
                    h('span', { class: 'mlib-menu__blank' }), h('span', { class: 'mlib-menu__text' }, h('span', { class: 'mlib-menu__hint' }, item.note, item.value ? h('span', { class: 'mono', text: item.value }) : null))));
            }
            return !item.sep && !item.note;
        });

        const buttons = actions.map((item) => {
            const b = h('button', {
                type: 'button', class: `menu__item mlib-menu__item${item.danger ? ' menu__item--bad' : ''}`, role: 'menuitem', tabindex: '-1',
                'aria-disabled': item.disabled ? 'true' : null, 'aria-describedby': item.describedBy || null,
            },
            item.icon ? icon(item.icon) : h('span', { class: 'mlib-menu__blank' }),
            h('span', { class: 'mlib-menu__text' }, h('span', { text: item.label }),
                item.hint ? h('span', { class: 'mlib-menu__hint', text: item.hint }) : null));
            b.addEventListener('click', () => {
                if (item.disabled) return;
                // Focus goes back to the menu's button first, so a dialog the item opens has a
                // real opener to return to.
                closeMenu(true);
                item.run();
            });
            return b;
        });
        const menu = h('div', { class: 'menu mlib-menu', role: 'menu' }, list.map((item) => extras.get(item) || buttons[actions.indexOf(item)]));
        const focusables = () => buttons;

        menu.addEventListener('keydown', (e) => {
            const all = focusables();
            const i = all.indexOf(document.activeElement);
            const to = { ArrowDown: all[(i + 1) % all.length], ArrowUp: all[(i - 1 + all.length) % all.length], Home: all[0], End: all[all.length - 1] }[e.key];
            if (to) {
                e.preventDefault();
                to.focus();
            } else if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();
                closeMenu();
            } else if (e.key === 'Tab') {
                e.preventDefault();
                closeMenu();
            }
        });

        const outside = (e) => {
            if (!menu.contains(e.target) && !anchor.contains(e.target)) closeMenu(false);
        };
        document.addEventListener('pointerdown', outside, true);

        els.frame.append(menu);
        place(menu, anchor);
        anchor.setAttribute('aria-expanded', 'true');
        S.menu = { menu, anchor, outside };
        (buttons.find((b) => b.getAttribute('aria-disabled') !== 'true') || buttons[0]).focus();
        return menu;
    }

    function place(menu, anchor) {
        const frame = els.frame.getBoundingClientRect();
        const a = anchor.getBoundingClientRect();
        const width = menu.offsetWidth || 220;
        const height = menu.offsetHeight || 0;
        let top = a.bottom - frame.top + 4;
        if (height && top + height > frame.height - 8) top = Math.max(8, a.top - frame.top - height - 4);
        const left = Math.min(Math.max(8, a.left - frame.left), Math.max(8, frame.width - width - 8));
        menu.style.top = `${top}px`;
        menu.style.left = `${left}px`;
    }

    function closeMenu(refocus = true) {
        if (!S.menu) return;
        const { menu, anchor, outside } = S.menu;
        S.menu = null;
        document.removeEventListener('pointerdown', outside, true);
        anchor.setAttribute('aria-expanded', 'false');
        menu.remove();
        if (!refocus || !anchor.isConnected) return;
        // A tree row's actions button is not a tab stop; its row is.
        const row = anchor.closest('.mlib-tree__item');
        (anchor.classList.contains('mlib-tree__more') && row ? row : anchor).focus();
    }

    function announce(text) {
        els.live.textContent = '';
        setTimeout(() => { els.live.textContent = text; }, 30);
    }

    const media = globalThis.matchMedia?.(PHONE);
    const onMedia = () => {
        drawFolders();
        drawCount();
        drawFoot();
        drawState();
    };
    media?.addEventListener?.('change', onMedia);

    /* -------------------------------------------------------------- start */

    function startFolder() {
        const exists = (p) => S.tree.has(p);
        const candidates = [values[0] ? dirname(values[0]) : null, options.start, lastFolder(kind, exists), options.folder, ROOT];
        return candidates.find((p) => p && exists(p)) || ROOT;
    }

    async function start() {
        root.dataset.size = S.size;
        syncSize();
        showLoading(true);
        try {
            await loadTree();
        } catch (e) {
            if (S.closed) return;
            S.error = e;
            els.tree.replaceChildren();
            els.crumbs.replaceChildren();
            els.grid.replaceChildren();
            els.grid.setAttribute('aria-busy', 'false');
            announce(`The media library did not load. ${e.message}`);
            stateBox('mlib-state--error', 'alert', h('p', { class: 'mlib-state__title', text: 'The media library did not load' }), e.message,
                h('button', { type: 'button', class: 'btn btn--secondary', onclick: () => start() }, 'Try again'));
            return;
        }
        if (S.closed) return;
        S.path = startFolder();
        S.expanded = new Set([ROOT, ...ancestors(S.path), S.path]);
        drawTree();
        if (!(await load())) return;

        // The current picture may sit further down its folder than one page.
        const current = S.sel.paths()[S.sel.paths().length - 1];
        if (current) {
            while (!S.files.some((f) => f.path === current) && (await more()));
        }
        const at = S.files.findIndex((f) => f.path === current);
        if (at >= 0) S.focus = at;
        syncTabStops();
        drawFoot();

        if (!modal) return;
        if (isPhone()) {
            els.title.focus();
        } else if (at >= 0) {
            const tile = tileAt(at);
            tile?.focus({ preventScroll: true });
            tile?.scrollIntoView({ block: 'center' });
        } else {
            els.search.focus();
        }
        scrollTreeToCurrent();
    }

    function destroy() {
        S.closed = true;
        S.token += 1;
        clearTimeout(searchTimer);
        closeMenu(false);
        observer?.disconnect();
        media?.removeEventListener?.('change', onMedia);
        S.uploads.forEach((u) => { if (u.src) URL.revokeObjectURL(u.src); });
        if (root.open) root.close();
        root.remove();
    }

    const view = {
        root,
        els,
        can,
        api,
        config,
        rootPath: ROOT,
        hooks: {},
        start,
        destroy,
        go: (path) => goFolder(path),
        /** Reloads the tree and the pictures; with a path, opens that folder. */
        refresh: async (path = null) => {
            await loadTree().catch(() => {});
            if (path && S.tree.has(path)) return goFolder(path);
            if (!S.tree.has(S.path)) return goFolder(ROOT);
            drawTree();
            return load();
        },
        /** True while the folder tree is on screen (not on a phone). */
        treeShown: () => els.side.offsetParent !== null,
        /** True while the details panel is on screen (wide screens, page only). */
        panelShown: () => Boolean(els.body.querySelector('.mlib-panel')?.offsetParent),
        announce,
        state: () => ({ path: S.path, q: S.q, files: [...S.files], picked: S.sel.paths(), tree: S.tree }),
        selection: () => S.sel,
        /** The picture last clicked or moved to with the keyboard, or null. */
        focused: () => (S.focused ? S.known.get(S.focused) || null : null),
        /** What browse said about a picture this view has shown. */
        file: (path) => S.known.get(path) || null,
        /** Forgets what browse said, so the next draw reads it again. */
        forgetFile: (path) => S.known.delete(path),
        menu: (anchor, items) => openMenu(anchor, items),
        closeMenu: () => closeMenu(),
        newFolder: (parent) => startNewFolder(parent),
        pickFiles: () => els.file?.click(),
        redraw: () => {
            syncMarks();
            drawFoot();
        },
        tileFor: (path) => tiles().find((t) => t.dataset.path === path) || null,
        /** Puts focus on a picture's tile, else on the grid's tab stop, else on search. */
        focusTile: (path) => {
            const t = tiles().find((x) => x.dataset.path === path) || els.grid.querySelector('[tabindex="0"]');
            (t || els.search).focus();
        },
        /** Puts focus on a folder's tree row when the tree shows, else on the toolbar's Folder button, else on search. */
        focusFolder: (path) => {
            if (view.treeShown() && !treeItem(path) && S.tree.has(path)) {
                ancestors(path).forEach((a) => S.expanded.add(a));
                drawTree();
            }
            const row = view.treeShown() ? (treeItem(path) || treeItem(S.path)) : null;
            (row || els.tools.querySelector('.mlib-folder-btn') || els.search).focus();
        },
        applyHooks() {
            els.tools.querySelector('.mlib-hook-tools')?.remove();
            if (view.hooks.toolbar) {
                const extra = h('div', { class: 'mlib-hook-tools' }, ...[view.hooks.toolbar(view)].flat().filter(Boolean));
                if (els.upload) els.upload.before(extra);
                else els.tools.append(extra);
            }
            syncUploadButton();
            els.body.querySelector('.mlib-panel')?.remove();
            els.body.classList.toggle('has-panel', Boolean(view.hooks.sidePanel));
            if (view.hooks.sidePanel) {
                els.body.append(h('aside', { class: 'mlib-panel', 'aria-label': 'Details' }, ...[view.hooks.sidePanel(view)].flat().filter(Boolean)));
            }
            if (S.tree.size) drawTree();
            drawFoot();
        },
    };

    /** Upload is a menu when there is more than uploading to offer. */
    function syncUploadButton() {
        if (!els.upload) return;
        const menu = uploadMore().length > 0 || videoMaxBytes > 0;
        els.upload.classList.toggle('has-menu', menu);
        if (menu) {
            els.upload.setAttribute('aria-haspopup', 'menu');
            els.upload.setAttribute('aria-expanded', 'false');
        } else {
            els.upload.removeAttribute('aria-haspopup');
            els.upload.removeAttribute('aria-expanded');
        }
    }

    syncUploadButton();
    drawFoot();
    return view;
}
