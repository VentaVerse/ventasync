/**
 * The library's small dialogs (move, delete, import, folders, details): a native <dialog> in
 * the library's look, with its error line, and focus put back where it was on close.
 */

import { h, hostClass } from './dom.js';
import { icon } from './icons.js';

let dialogs = 0;

/**
 * A small dialog in the library's look. Returns its parts; `close()` removes it and puts focus
 * back where it was.
 */
export function dialog({ title, where = null, refocus = null, opener = document.activeElement }) {
    const n = (dialogs += 1);
    const titleEl = h('h2', { class: 'mlib-title', id: `mlib-dialog-${n}-title`, tabindex: '-1', text: title });
    const close = h('button', { type: 'button', class: 'btn btn--ghost btn--icon mlib-close', 'aria-label': 'Close' }, icon('close'));
    const body = h('div', { class: 'mlib-dialog__body' });
    const errorText = h('span');
    const error = h('p', { class: 'field__error mlib-dialog__error', id: `mlib-dialog-${n}-error`, role: 'alert', hidden: true }, icon('alert'), errorText);
    const actions = h('footer', { class: 'mlib-foot mlib-foot--end' });
    const root = h('dialog', { class: `mlib mlib--modal mlib--small mlib-dialog${hostClass()}`, 'aria-labelledby': titleEl.id },
        h('div', { class: 'mlib-frame' },
            h('header', { class: 'mlib-head' }, h('div', { class: 'mlib-heading' }, titleEl,
                where ? h('p', { class: 'mlib-where', text: where }) : null), close),
            h('div', { class: 'mlib-dialog__main' }, body, error),
            actions));

    let done = false;
    const api = {
        root,
        body,
        actions,
        title: titleEl,
        errorId: error.id,
        setError(text, field = null) {
            errorText.textContent = text || '';
            error.hidden = !text;
            if (field) {
                if (text) {
                    field.setAttribute('aria-invalid', 'true');
                    field.setAttribute('aria-describedby', error.id);
                } else {
                    field.removeAttribute('aria-invalid');
                    field.removeAttribute('aria-describedby');
                }
            }
        },
        close() {
            if (done) return;
            done = true;
            if (root.open) root.close();
            root.remove();
            // A dialog opened from a menu item or a redrawn row has no opener left to go back to.
            const usable = opener && opener !== document.body && opener.isConnected && typeof opener.focus === 'function';
            if (usable) opener.focus();
            else refocus?.();
        },
    };

    close.addEventListener('click', () => api.close());
    root.addEventListener('cancel', (e) => {
        e.preventDefault();
        api.close();
    });
    root.addEventListener('close', () => api.close());
    document.body.append(root);
    root.showModal();
    return api;
}

export const button = (cls, label, onclick, ...kids) => h('button', { type: 'button', class: cls, onclick }, ...kids, label);
