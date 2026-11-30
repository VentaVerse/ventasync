/**
 * The Media library page's tools. The page mounts the library with `manage: true`; this file
 * fills its hook points:
 *
 * - the selection bar: Details (narrow screens), Rename (one picture, in place), Move to... and Delete;
 * - the side panel: the focused picture's details and what uses it;
 * - a menu on every folder: New folder, Rename, Move, Delete.
 *
 * A tool is drawn only for someone who may use it; the server checks every request anyway. The
 * helpers at the top hold the rules the page shares with the server and need no browser.
 */

import { h, provideManage, formatSize, firstMessage, fmt, plural, basename, dirname } from './view.js';
import { dialog, button } from './dialogs.js';
import { folderLabel } from './tree.js';
import { kindCount, usesText, isVideo, pictureOf } from './files.js';
import { icon } from './icons.js';
import { folderNameError, nameTaken, phpTrim } from './names.js';

/* ------------------------------------------------------------ the rules */

/**
 * Every folder in tree order, each with whether these paths may move into it and, when not,
 * why. A folder never goes into itself or a folder inside it, and the folder every path already
 * sits in is offered as "Already here". Paths are compared exactly: "Demo-2" is not inside "Demo".
 *
 * @param {Map} tree        from buildTree()
 * @param {string[]} paths  pictures and folders
 * @return {{ path: string, reason: ?string }[]}
 */
export function moveTargets(tree, paths) {
    const list = [...new Set(paths.map(String))];
    const folders = list.filter((p) => tree.has(p));
    const homes = new Set(list.map((p) => tree.get(p)?.parent ?? dirname(p)));

    return [...tree.keys()].map((dest) => {
        if (folders.includes(dest)) return { path: dest, reason: folders.length === 1 && list.length === 1 ? 'The folder being moved' : 'Being moved' };
        if (folders.some((f) => dest.startsWith(`${f}/`))) return { path: dest, reason: 'Inside a folder being moved' };
        if (homes.size === 1 && homes.has(dest)) return { path: dest, reason: 'Already here' };
        return { path: dest, reason: null };
    });
}

/**
 * Which pictures a delete would remove and which it keeps because something uses them. `inUse`
 * maps a path to its users, [{ label, count }], as usage and a refused delete both give them.
 */
export function deleteSummary(files, inUse = {}) {
    const usesOf = (path) => (inUse instanceof Map ? inUse.get(path) : inUse[path]) || [];
    const deletable = [];
    const blocked = [];

    [...new Set(files.map(String))].forEach((path) => {
        const uses = usesOf(path).filter((u) => u && Number(u.count) > 0);
        if (uses.length) blocked.push({ path, uses });
        else deletable.push(path);
    });

    return { deletable, blocked };
}

/** A refused delete's `usage` as path => uses. */
export function usesFromRefusal(usage = {}) {
    const map = {};
    Object.entries(usage || {}).forEach(([path, u]) => {
        map[path] = Array.isArray(u?.uses) && u.uses.length ? u.uses : u?.total ? [{ label: u.label || 'places', count: u.total }] : [];
    });
    return map;
}

/**
 * The message the server would give for a new name, or null. A folder keeps the name as typed,
 * so the folder name rule applies and a sibling with that name in any case is taken. A
 * picture's name is cleaned by the server, which also says when the result is taken, so only
 * an empty name is refused here.
 */
export function renameError(name, siblings = [], { folder = true, max = 60 } = {}) {
    if (!folder) return String(name ?? '').trim() === '' ? 'Give the picture a name.' : null;

    const problem = folderNameError(name, max);
    if (problem) return problem;

    const typed = phpTrim(name);
    return nameTaken(typed, siblings) ? `${typed} already exists in that folder.` : null;
}

/* ------------------------------------------------------------ the tools */

export function createManageHooks(view) {
    const { can, api } = view;
    const ROOT = view.rootPath;
    const limits = view.config.limits || {};
    const maxPaths = limits.maxPaths || 200;
    const folderMax = limits.folderNameMax || 60;
    const M = {
        renaming: null,
        renameRow: null,
        panel: h('div', { class: 'mlib-details' }),
        shown: undefined,
        usage: new Map(),
    };

    const folderTools = can.folder || can.rename || can.move || can.delete;
    const tree = () => view.state().tree;
    const tileFocus = (path) => () => view.focusTile(path);
    const folderFocus = (path) => () => view.focusFolder(path);

    /** Reloads the tree and the pictures, forgetting what was said about use. */
    function reload(path = null) {
        M.usage.clear();
        M.shown = undefined;
        return view.refresh(path);
    }

    function forget(paths) {
        const sel = view.selection();
        paths.forEach((p) => sel.remove(p));
    }

    /* ---------------------------------------------------- selection bar */

    function selectionBar() {
        if (M.renaming) return M.renameRow;

        const picked = view.selection().paths();
        const n = picked.length;

        // Shown where the side panel does not fit (CSS hides it beside the panel).
        const details = n === 1
            ? button('btn btn--secondary btn--row mlib-details-btn', 'Details', () => detailsDialog(picked[0]), icon('image'))
            : null;

        const mayChange = can.rename || can.move || can.delete;

        // Nothing selected: the bar stays out of the way (the view hides an empty footer).
        if (!n) return [];

        const clear = button('link mlib-clear', 'Clear', () => {
            forget(picked);
            view.redraw();
        });

        // Someone who may only look can see details and clear; the panel shows one picture.
        if (!mayChange) {
            return [
                h('div', { class: 'mlib-sum' }, h('span', { class: 'mlib-sum__count', text: `${fmt(n)} selected` })),
                clear,
                details ? h('div', { class: 'mlib-acts' }, details) : null,
            ].filter(Boolean);
        }

        const tooMany = n > maxPaths;
        const tools = [
            details,
            can.rename && n === 1 ? button('btn btn--secondary btn--row', 'Rename', () => startRename(picked[0]), icon('pencil')) : null,
            can.move ? button('btn btn--secondary btn--row', 'Move to...', () => moveDialog(picked), icon('move')) : null,
            can.delete ? button('btn btn--danger btn--row', 'Delete', () => deleteDialog(picked), icon('trash')) : null,
        ].filter(Boolean);
        if (tooMany) tools.forEach((b) => { if (!b.classList.contains('mlib-details-btn')) b.disabled = true; });

        return [
            h('div', { class: 'mlib-sum' },
                h('span', { class: 'mlib-sum__count', text: `${fmt(n)} selected` }),
                tooMany ? h('span', { class: 'mlib-sum__room is-full', text: `Move or delete at most ${fmt(maxPaths)} at a time` }) : null),
            clear,
            h('div', { class: 'mlib-acts' }, tools),
        ];
    }

    /* ----------------------------------------------------------- rename */

    function startRename(path) {
        const file = view.file(path);
        const name = file?.name ?? basename(path);
        const dot = name.lastIndexOf('.');
        const stem = dot > 0 ? name.slice(0, dot) : name;
        const ext = dot > 0 ? name.slice(dot) : '';

        const fieldId = `mlib-rename-${Date.now()}`;
        const input = h('input', {
            class: 'input input--row mlib-rename__input', id: fieldId, type: 'text', autocomplete: 'off',
            maxlength: String(limits.fileNameMax || 120),
        });
        input.value = stem;
        const errorText = h('span');
        const error = h('p', { class: 'field__error mlib-rename__error', id: `${fieldId}-error`, role: 'alert', hidden: true }, icon('alert'), errorText);
        const save = button('btn btn--primary btn--row', 'Save', () => submit());
        const cancel = button('btn btn--ghost btn--row', 'Cancel', () => stop());

        const fail = (text) => {
            errorText.textContent = text;
            error.hidden = false;
            input.setAttribute('aria-invalid', 'true');
            input.setAttribute('aria-describedby', error.id);
            input.disabled = false;
            save.disabled = false;
            input.focus();
        };

        async function submit() {
            const problem = renameError(input.value, [], { folder: false });
            if (problem) {
                fail(problem);
                return;
            }
            input.disabled = true;
            save.disabled = true;
            try {
                const data = await api.rename(path, input.value);
                const sel = view.selection();
                sel.remove(path);
                sel.add([data.path || path]);
                stop(false);
                view.announce(`Renamed to ${basename(data.path || path)}.`);
                await reload();
                view.tileFor(data.path || path)?.focus();
            } catch (e) {
                fail(firstMessage(e));
            }
        }

        function stop(refocus = true) {
            M.renaming = null;
            M.renameRow = null;
            view.redraw();
            if (refocus) view.tileFor(path)?.focus();
        }

        input.addEventListener('keydown', (e) => {
            e.stopPropagation();
            if (e.key === 'Enter') {
                e.preventDefault();
                submit();
            } else if (e.key === 'Escape') {
                e.preventDefault();
                stop();
            }
        });

        M.renaming = path;
        M.renameRow = h('div', { class: 'mlib-rename' },
            h('label', { class: 'mlib-rename__label', for: fieldId, text: `Rename ${name}` }),
            h('div', { class: 'mlib-rename__field' }, input, ext ? h('span', { class: 'mlib-rename__ext mono', text: ext }) : null),
            h('div', { class: 'mlib-rename__acts' }, cancel, save), error);
        view.redraw();
        input.focus();
        input.select?.();
    }

    /* ------------------------------------------------------------- move */

    function moveDialog(paths, { folder = false } = {}) {
        const rows = moveTargets(tree(), paths);
        const what = folder ? `folder ${tree().get(paths[0])?.name ?? basename(paths[0])}` : plural(paths.length, 'picture');
        const d = dialog({ title: `Move ${what} to...`, refocus: folder ? folderFocus(paths[0]) : tileFocus(paths[0]) });
        let chosen = null;

        const filter = h('input', { class: 'input', type: 'search', placeholder: 'Filter folders', 'aria-label': 'Filter folders', autocomplete: 'off' });
        const list = h('div', { class: 'mlib-targets', role: 'radiogroup', 'aria-label': 'Folders' });
        const go = button('btn btn--primary', 'Move here', () => submit());
        go.disabled = true;

        function draw() {
            const term = filter.value.trim().toLowerCase();
            const shown = rows.filter(({ path }) => !term || folderLabel(path).toLowerCase().includes(term));
            list.replaceChildren(...shown.map(({ path, reason }) => {
                const node = tree().get(path);
                const depth = path.split('/').length - 1;
                const radio = h('input', { type: 'radio', name: 'mlib-move-to', value: path, checked: path === chosen, disabled: Boolean(reason) });
                radio.addEventListener('change', () => {
                    chosen = path;
                    go.disabled = false;
                });
                return h('label', { class: `mlib-target${reason ? ' is-off' : ''}`, style: term ? null : `--level: ${Math.min(depth, 6)}`, title: folderLabel(path) },
                    radio, icon(path === ROOT ? 'image' : 'folder'),
                    h('span', { class: 'mlib-target__name' }, h('span', { text: node?.name ?? basename(path) }),
                        term && path !== ROOT ? h('span', { class: 'mlib-target__where', text: folderLabel(dirname(path)) }) : null),
                    reason ? h('span', { class: 'mlib-target__why', text: reason }) : h('span', { class: 'mlib-target__count', text: fmt(node?.count ?? 0) }));
            }));
            if (!shown.length) list.append(h('p', { class: 'mlib-none', text: 'No folder matches.' }));
            else if (!rows.some((r) => !r.reason)) list.prepend(h('p', { class: 'mlib-none', text: 'There is no other folder to move to.' }));
        }

        async function submit() {
            if (!chosen) return;
            go.disabled = true;
            go.setAttribute('aria-busy', 'true');
            d.setError('');
            try {
                const data = await api.move(paths, chosen);
                d.close();
                if (!folder) forget(paths);
                view.announce(`Moved ${what} to ${tree().get(chosen)?.name ?? basename(chosen)}.`);
                const here = view.state().path;
                const moved = Object.entries(data.moved || {}).find(([from]) => here === from || here.startsWith(`${from}/`));
                await reload(moved ? moved[1] + here.slice(moved[0].length) : null);
                if (folder) view.focusFolder((data.moved || {})[paths[0]] || chosen);
                else view.focusTile(null);
            } catch (e) {
                d.setError(firstMessage(e));
                go.disabled = false;
                go.removeAttribute('aria-busy');
            }
        }

        filter.addEventListener('input', draw);
        draw();
        d.body.append(h('div', { class: 'mlib-dialog__filter' }, icon('filter'), filter), list);
        d.actions.append(button('btn btn--ghost', 'Cancel', () => d.close()), go);
        filter.focus();
    }

    /* ----------------------------------------------------------- delete */

    async function deleteDialog(paths) {
        const n = paths.length;
        const d = dialog({ title: `Delete ${plural(n, 'picture')}?`, refocus: tileFocus(paths[0]) });
        d.body.append(h('p', { class: 'mlib-text mlib-text--quiet', text: 'Checking where they are used...' }));
        d.actions.append(button('btn btn--ghost', 'Cancel', () => d.close()));

        const inUse = {};
        try {
            // Only pictures browse marked as used, or not seen yet, are looked up: in one request
            // per `maxPaths`, not one per picture.
            const ask = paths.filter((path) => {
                const known = view.file(path);
                return !known || known.usedBy?.total > 0;
            });
            if (ask.length) {
                const found = await api.usageMany(ask, maxPaths);
                ask.forEach((path) => { inUse[path] = found[path]?.uses || []; });
            }
        } catch (e) {
            d.body.replaceChildren(h('p', { class: 'mlib-text', text: 'Where they are used could not be checked, so nothing was deleted.' }));
            d.setError(firstMessage(e));
            return;
        }
        drawDelete(d, deleteSummary(paths, inUse));
    }

    /**
     * The delete dialog's content. Its title always says what will happen (or what did). After
     * the server held pictures back (`refused`), the dialog says how many were deleted and shows
     * the server's own message as the held picture's reason, once.
     */
    function drawDelete(d, { deletable, blocked }, refused = null) {
        const lines = [];
        if (refused) {
            d.title.textContent = `${plural(blocked.length, 'picture')} kept`;
            lines.push(h('p', { class: 'mlib-text', text: refused.deleted
                ? `${plural(refused.deleted, 'picture')} ${refused.deleted === 1 ? 'was' : 'were'} deleted.`
                : 'Nothing was deleted.' }));
        } else if (deletable.length) {
            d.title.textContent = `Delete ${plural(deletable.length, 'picture')}?`;
            lines.push(h('p', { class: 'mlib-text', text: `${plural(deletable.length, 'picture')} will be deleted. This cannot be undone.` }));
        } else {
            d.title.textContent = `${plural(blocked.length, 'picture')} in use`;
        }
        if (blocked.length) {
            if (!refused) {
                lines.push(h('p', { class: 'mlib-text mlib-text--strong', text: deletable.length
                    ? `${plural(blocked.length, 'picture')} ${blocked.length === 1 ? 'is' : 'are'} in use and will be kept:`
                    : `${blocked.length === 1 ? 'This picture is' : 'These pictures are'} in use. Change what uses ${blocked.length === 1 ? 'it' : 'them'} first.` }));
            }
            lines.push(h('ul', { class: 'mlib-blocked' }, blocked.map(({ path, uses }) => h('li', null,
                thumbOf(view.file(path)),
                h('span', { class: 'mlib-blocked__text' },
                    h('span', { class: 'mlib-blocked__name', text: basename(path) }),
                    h('span', { class: 'mlib-blocked__uses', text: refused && path === refused.first ? refused.message : `Used by ${usesText(uses)}` }))))));
        }
        d.body.replaceChildren(...lines);
        d.setError('');
        d.actions.replaceChildren(button('btn btn--ghost', deletable.length ? 'Cancel' : 'Close', () => d.close()));

        if (!deletable.length) {
            d.actions.lastChild.focus();
            return;
        }

        const go = button('btn btn--danger-confirm', `Delete ${plural(deletable.length, 'picture')}`, async () => {
            go.disabled = true;
            go.setAttribute('aria-busy', 'true');
            try {
                const data = await api.remove(deletable);
                forget(data.deleted || deletable);
                d.close();
                view.announce(`Deleted ${plural((data.deleted || deletable).length, 'picture')}.`);
                await reload();
                view.focusTile(null);
            } catch (e) {
                if (e.kind === 'in-use' && e.data?.usage) {
                    // Something started using a picture after the check: keep it, give the
                    // server's words for it, and say the rest went.
                    const deleted = e.data.deleted || [];
                    forget(deleted);
                    reload();
                    const held = usesFromRefusal(e.data.usage);
                    const keys = Object.keys(held);
                    drawDelete(d, { deletable: [], blocked: deleteSummary(keys, held).blocked },
                        { deleted: deleted.length, first: keys[0], message: e.message });
                    view.announce(`${e.message}. ${plural(deleted.length, 'picture')} deleted.`);
                    return;
                }
                d.setError(firstMessage(e));
                go.disabled = false;
                go.removeAttribute('aria-busy');
            }
        }, icon('trash'));
        d.actions.append(go);
        go.focus();
    }

    function thumbOf(file) {
        const src = pictureOf(file);
        return src ? h('img', { class: 'mlib-blocked__thumb', src, alt: '' }) : h('span', { class: 'mlib-blocked__thumb mlib-blank' }, icon(isVideo(file) ? 'video' : 'image'));
    }

    /* ------------------------------------------------------------ usage */

    async function usageOf(path) {
        if (!M.usage.has(path)) {
            M.usage.set(path, api.usage(path).catch((e) => {
                M.usage.delete(path);
                throw e;
            }));
        }
        return M.usage.get(path);
    }

    /* ------------------------------------------------------- side panel */

    /** The one selected picture when there is exactly one, else the focused picture. */
    function panelFile() {
        const picked = view.selection().paths();
        return (picked.length === 1 ? view.file(picked[0]) : null) || view.focused();
    }

    function drawPanel() {
        const file = panelFile();
        const key = file ? `${file.path}:${file.usedBy?.total ?? 0}` : null;
        if (key === M.shown) return;
        M.shown = key;

        if (!file) {
            M.panel.replaceChildren(
                h('h3', { class: 'mlib-details__title', text: 'Details' }),
                h('p', { class: 'mlib-details__empty', text: 'No picture selected' }));
            return;
        }

        M.panel.replaceChildren(h('h3', { class: 'mlib-details__title', text: 'Details' }), ...details(file, () => M.shown === key));
    }

    /**
     * One picture's preview, facts and "Used by" list, for the side panel and the Details
     * dialog. `current()` says whether the place they were drawn into still shows this picture
     * when its users arrive.
     */
    function details(file, current) {
        const facts = [
            ['Size', formatSize(file.size)],
            file.width && file.height ? ['Dimensions', `${file.width} × ${file.height}`] : null,
            ['Folder', folderLabel(file.folder || dirname(file.path))],
        ].filter(Boolean);

        const used = h('div', { class: 'mlib-used', 'aria-live': 'polite' });
        const parts = [
            file.url && !isVideo(file)
                ? h('a', { class: 'mlib-details__img', href: file.url, target: '_blank', rel: 'noopener', 'aria-label': `Open ${file.name} full size, in a new tab` },
                    h('img', { src: pictureOf(file), alt: '' }))
                : h('span', { class: 'mlib-details__img mlib-blank' }, icon(isVideo(file) ? 'video' : 'image')),
            h('p', { class: 'mlib-details__name', text: file.name }),
            h('dl', { class: 'mlib-facts' }, facts.map(([term, value]) => h('div', null, h('dt', { text: term }), h('dd', { text: value })))),
            file.url ? h('a', { class: 'link mlib-details__open', href: file.url, target: '_blank', rel: 'noopener' }, icon('open'), 'Open full size') : null,
            h('h3', { class: 'mlib-details__title mlib-details__title--gap', text: 'Used by' }),
            used,
        ].filter(Boolean);

        if (!(file.usedBy?.total > 0)) {
            used.append(h('p', { class: 'mlib-text mlib-text--quiet', text: 'Not used by anything.' }));
            return parts;
        }

        used.append(h('p', { class: 'mlib-text mlib-text--quiet', text: 'Checking...' }));
        usageOf(file.path).then((data) => {
            if (!current()) return;
            const uses = (data.uses || []).filter((u) => u.count > 0);
            used.replaceChildren(uses.length
                ? h('ul', { class: 'mlib-uses' }, uses.map((u) => h('li', { text: kindCount(u) })))
                : h('p', { class: 'mlib-text mlib-text--quiet', text: 'Not used by anything.' }));
        }).catch((e) => {
            if (!current()) return;
            used.replaceChildren(h('p', { class: 'field__error' }, icon('alert'), firstMessage(e)));
        });
        return parts;
    }

    /** Where the side panel does not fit, the same details open in a small dialog. */
    function detailsDialog(path) {
        const file = view.file(path) || { path, name: basename(path), size: 0, usedBy: { total: 1 } };
        let open = true;
        const d = dialog({ title: 'Details', refocus: tileFocus(path) });
        d.root.classList.add('mlib-dialog--details');
        d.body.append(...details(file, () => open));
        const done = button('btn btn--secondary', 'Close', () => d.close());
        d.actions.append(done);
        d.root.addEventListener('close', () => { open = false; });
        done.focus();
    }

    /* ----------------------------------------------------- folder menu */

    function folderMenu({ path, anchor }) {
        const node = tree().get(path);
        if (!node || !folderTools) return;
        const atRoot = path === ROOT;
        const fixed = node.fixed && !atRoot;
        const full = node.count > 0 || node.children.length > 0;
        view.menu(anchor, [
            can.folder ? {
                label: 'New folder', icon: 'folder-plus',
                // In the tree when it is on screen; a phone has no tree to type in.
                run: () => (view.treeShown() ? view.newFolder(path) : newFolderDialog(path)),
            } : null,
            can.rename && !atRoot ? {
                label: 'Rename', icon: 'pencil', disabled: fixed, hint: fixed ? 'A fixed folder keeps its name' : null,
                run: () => renameFolderDialog(path),
            } : null,
            can.move && !atRoot ? {
                label: 'Move', icon: 'move', disabled: fixed, hint: fixed ? 'A fixed folder stays where it is' : null,
                run: () => moveDialog([path], { folder: true }),
            } : null,
            can.delete && !atRoot ? {
                label: 'Delete', icon: 'trash', danger: !fixed && !full, disabled: fixed || full,
                hint: fixed ? 'A fixed folder cannot be deleted' : full ? 'Only an empty folder can be deleted' : null,
                run: () => deleteFolderDialog(path),
            } : null,
        ]);
    }

    function newFolderDialog(parent) {
        const siblings = (tree().get(parent)?.children || []).map((p) => tree().get(p)?.name);
        const d = dialog({ title: 'New folder', where: `In ${tree().get(parent)?.name ?? basename(parent)}`, refocus: folderFocus(parent) });
        const input = h('input', { class: 'input', type: 'text', maxlength: String(folderMax), autocomplete: 'off', id: 'mlib-new-folder' });
        const go = button('btn btn--primary', 'Make folder', () => submit());

        async function submit() {
            const name = phpTrim(input.value);
            const problem = folderNameError(input.value, folderMax) || (nameTaken(name, siblings) ? `A folder named ${name} already exists here.` : null);
            if (problem) {
                d.setError(problem, input);
                input.focus();
                return;
            }
            go.disabled = true;
            d.setError('', input);
            try {
                const data = await api.makeFolder(parent, name);
                d.close();
                view.announce(`Folder ${name} made.`);
                await reload(data.path || `${parent}/${name}`);
                view.focusFolder(data.path || `${parent}/${name}`);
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
        d.body.append(h('div', { class: 'field' }, h('label', { class: 'label', for: 'mlib-new-folder', text: 'Folder name' }), input));
        d.actions.append(button('btn btn--ghost', 'Cancel', () => d.close()), go);
        input.focus();
    }

    function renameFolderDialog(path) {
        const node = tree().get(path);
        const siblings = (tree().get(node.parent)?.children || []).filter((p) => p !== path).map((p) => tree().get(p)?.name);
        const d = dialog({ title: `Rename folder ${node.name}`, refocus: folderFocus(path) });
        const input = h('input', { class: 'input', type: 'text', maxlength: String(folderMax), autocomplete: 'off', id: 'mlib-folder-name' });
        input.value = node.name;
        const go = button('btn btn--primary', 'Rename', () => submit());

        async function submit() {
            const problem = renameError(input.value, siblings, { folder: true, max: folderMax });
            if (problem) {
                d.setError(problem, input);
                input.focus();
                return;
            }
            go.disabled = true;
            d.setError('', input);
            try {
                const data = await api.rename(path, input.value);
                d.close();
                view.announce(`Folder renamed to ${basename(data.path || path)}.`);
                const here = view.state().path;
                const to = data.path || path;
                await reload(here === path || here.startsWith(`${path}/`) ? to + here.slice(path.length) : null);
                view.focusFolder(to);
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
        d.body.append(h('div', { class: 'field' }, h('label', { class: 'label', for: 'mlib-folder-name', text: 'Folder name' }), input));
        d.actions.append(button('btn btn--ghost', 'Cancel', () => d.close()), go);
        input.focus();
        input.select?.();
    }

    function deleteFolderDialog(path) {
        const node = tree().get(path);
        const d = dialog({ title: `Delete folder ${node.name}?`, refocus: folderFocus(node.parent || ROOT) });
        d.body.append(h('p', { class: 'mlib-text', text: `${folderLabel(path)} is empty and will be removed.` }));
        const go = button('btn btn--danger-confirm', 'Delete folder', async () => {
            go.disabled = true;
            try {
                await api.remove([path]);
                d.close();
                view.announce(`Folder ${node.name} deleted.`);
                const here = view.state().path;
                await reload(here === path || here.startsWith(`${path}/`) ? node.parent || ROOT : null);
                view.focusFolder(node.parent || ROOT);
            } catch (e) {
                d.setError(firstMessage(e));
                go.disabled = false;
            }
        }, icon('trash'));
        d.actions.append(button('btn btn--ghost', 'Cancel', () => d.close()), go);
        go.focus();
    }

    /* ----------------------------------------------------------- hooks */

    const hooks = {
        selectionBar,
        sidePanel: () => M.panel,
        change: () => drawPanel(),
    };

    if (folderTools) {
        hooks.toolbar = () => {
            const b = h('button', {
                type: 'button', class: 'btn btn--ghost mlib-folder-btn', 'aria-haspopup': 'menu', 'aria-expanded': 'false',
            }, icon('folder'), h('span', { class: 'mlib-folder-btn__label', text: 'Folder' }), icon('chevron-down', 'mlib-upload__caret'));
            b.addEventListener('click', () => folderMenu({ path: view.state().path, anchor: b }));
            return b;
        };
        hooks.treeMenu = folderMenu;
    }

    return hooks;
}

provideManage(createManageHooks);
