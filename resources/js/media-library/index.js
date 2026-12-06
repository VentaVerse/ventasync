/**
 * The media library's public hook, window.MediaLibrary (version 1). Image fields, the
 * description editor and the Media library page open the library through it, so none of them
 * needs to know how it is built.
 *
 *   MediaLibrary.open({ mode, limit, value, inUse, kind, start, folder, accept,
 *                          title, where, opener, onChoose, onClose })
 *     opens the library in a dialog and returns { close() }. It opens in the folder of `value`,
 *     else `start`, else the last folder used for `kind`, else `folder`. The folder menu and
 *     moving by drag are there for someone who may use them. onChoose receives an array of
 *     { path, url, thumb, name, folder, width, height, size, usedBy, type, mime, durationMs }
 *     (a video has a null thumb; accept with video extensions lets one be picked); onClose runs whenever
 *     the dialog closes.
 *
 *   MediaLibrary.mount(element, options)
 *     shows the library inside a page and returns { go(path), refresh(), destroy() }.
 *
 * The settings (endpoints, limits, abilities) come from the #media-library-config block that
 * <x-media-library /> prints. `media:ready` on document says the hook is
 * in place, for code that runs before this file.
 */

import { createApi } from './api.js';
import { ensureIcons } from './icons.js';
import { createView, createRefusal, extend, manageHooksFor, pickerHooksFor } from './view.js';
import './manage.js';

const CONFIG_ID = 'media-library-config';

/** Read on every open, so a page that replaces the settings is obeyed. */
function readConfig() {
    const node = document.getElementById(CONFIG_ID);
    if (!node) {
        throw new Error('The media library has no settings on this page. Add <x-media-library /> to the view.');
    }
    return JSON.parse(node.textContent || '{}');
}

/** Locks the page behind the dialog, unless something else already did. */
function lockPage() {
    const body = document.body;
    if (body.classList.contains('is-overlay-open')) return () => {};
    body.classList.add('is-overlay-open');
    return () => body.classList.remove('is-overlay-open');
}

function open(options = {}) {
    const config = readConfig();
    ensureIcons(document);

    const opener = options.opener || document.activeElement;
    let closed = false;
    let dialog = null;
    let teardown = () => {};
    const unlock = lockPage();

    function close(chosen = null) {
        if (closed) return;
        closed = true;
        if (dialog.open) dialog.close();
        teardown();
        unlock();
        if (opener?.isConnected && typeof opener.focus === 'function') opener.focus();
        if (chosen && options.onChoose) options.onChoose(chosen);
        options.onClose?.();
    }

    if (!config.can?.view) {
        const refusal = createRefusal({ modal: true, onClose: () => close() });
        dialog = refusal.root;
        teardown = () => dialog.remove();
        document.body.append(dialog);
        dialog.showModal();
        refusal.focus();
        return { close: () => close() };
    }

    const view = createView({ api: createApi(config), config, options, modal: true, onDone: (chosen) => close(chosen) });
    const hooks = pickerHooksFor(view);
    if (hooks) extend(view, hooks);
    dialog = view.root;
    teardown = () => view.destroy();
    document.body.append(dialog);
    dialog.showModal();
    view.start();

    return { close: () => close() };
}

function mount(element, options = {}) {
    const config = readConfig();
    ensureIcons(document);

    if (!config.can?.view) {
        const refusal = createRefusal({ modal: false });
        element.append(refusal.root);
        return { go() {}, refresh() {}, destroy: () => refusal.root.remove() };
    }

    const settings = { mode: 'multi', limit: null, ...options };
    const view = createView({
        api: createApi(config),
        config,
        options: settings,
        modal: false,
        onDone: (chosen) => {
            if (chosen) options.onChoose?.(chosen);
        },
    });
    element.append(view.root);

    if (options.manage === true) {
        const hooks = manageHooksFor(view);
        if (hooks) extend(view, hooks);
    }
    view.start();

    return {
        go: (path) => view.go(path),
        refresh: () => view.refresh(),
        destroy: () => view.destroy(),
    };
}

/**
 * A page host: an element with data-media-mount, in manage mode with data-media-manage, where
 * videos may be uploaded too. A button with data-media-go="folder" elsewhere on the page opens
 * that folder in the first host.
 */
function boot() {
    let first = null;
    document.querySelectorAll('[data-media-mount]').forEach((element) => {
        if (element.dataset.mediaMounted) return;
        element.dataset.mediaMounted = 'true';
        element.querySelector('[data-media-status]')?.remove();
        const manage = element.hasAttribute('data-media-manage');
        // The page that manages the library takes videos as well as pictures; a picker takes
        // only what its own field asks for.
        const limits = readConfig().limits || {};
        const accept = manage ? [...(limits.accept || []), ...(limits.videoAccept || [])] : undefined;
        const library = window.MediaLibrary.mount(element, { manage, title: 'Media library', ...(accept ? { accept } : {}) });
        first ??= { element, library };
    });
    if (!first) return;
    document.querySelectorAll('[data-media-go]').forEach((button) => {
        button.addEventListener('click', () => {
            first.library.go(button.getAttribute('data-media-go'));
            first.element.scrollIntoView({ block: 'start' });
        });
    });
}

window.MediaLibrary = { version: 1, open, mount };
document.dispatchEvent(new CustomEvent('media:ready', { detail: window.MediaLibrary }));

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot, { once: true });
else boot();
