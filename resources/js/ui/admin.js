/*
 * The admin screens' behavior: theme switch, nav, mobile nav, menus, tabs, modals and drawers,
 * confirms, toasts, the save pattern with its leave guard, bulk select, charts and sortable
 * lists. Plain JavaScript driven by data attributes, so a page needs no script of its own. An
 * ES module that sets no global: scripts talk to it through events on document.
 */
import './media-fields.js';
import './rich-text.js';
import './settings.js';
import './thumb-zoom.js';
import { mountCharts } from './chart.js';
import { mountSortables } from './sortable.js';
import { fieldEntries, samePicture, retakeName, retakePart, whenDrawn } from './save-state.js';

(function () {
    'use strict';

    var doc = document;
    var body = doc.body;
    var FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

    function all(selector, scope) {
        return Array.prototype.slice.call((scope || doc).querySelectorAll(selector));
    }

    function visible(el) {
        return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
    }

    function focusables(scope) {
        return all(FOCUSABLE, scope).filter(visible);
    }

    /* Keeps Tab inside a container while it is open. */
    function trap(container, ev) {
        if (ev.key !== 'Tab') return;
        var items = focusables(container);
        if (!items.length) { ev.preventDefault(); return; }
        var first = items[0];
        var last = items[items.length - 1];
        if (ev.shiftKey && doc.activeElement === first) { ev.preventDefault(); last.focus(); }
        else if (!ev.shiftKey && doc.activeElement === last) { ev.preventDefault(); first.focus(); }
    }

    /* ---------------------------------------------------------------- theme */
    // The theme boot in <head> keeps the mode on <html> as data-theme-mode, takes a new one from
    // a ui:theme-set event, and dispatches ui:theme on every change.
    function syncTheme() {
        var mode = doc.documentElement.getAttribute('data-theme-mode') || 'light';
        all('[data-theme-set]').forEach(function (b) {
            b.setAttribute('aria-pressed', b.getAttribute('data-theme-set') === mode ? 'true' : 'false');
        });
    }

    doc.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-theme-set]');
        if (b) doc.dispatchEvent(new CustomEvent('ui:theme-set', { detail: { mode: b.getAttribute('data-theme-set') } }));
    });
    doc.addEventListener('ui:theme', syncTheme);
    syncTheme();

    /* ---------------------------------------------------------------- search: the app opens its own on ui:search */
    doc.addEventListener('click', function (ev) {
        if (ev.target.closest('[data-search]')) doc.dispatchEvent(new CustomEvent('ui:search'));
    });

    /* ---------------------------------------------------------------- nav: one area open at a time */
    all('[data-nav-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var open = btn.getAttribute('aria-expanded') === 'true';
            var list = btn.closest('ul');
            all('[data-nav-toggle]', list).forEach(function (other) {
                if (other.closest('ul') !== list) return;
                other.setAttribute('aria-expanded', 'false');
                var sub = doc.getElementById(other.getAttribute('aria-controls'));
                if (sub) sub.inert = true;
            });
            if (!open) {
                btn.setAttribute('aria-expanded', 'true');
                var sub = doc.getElementById(btn.getAttribute('aria-controls'));
                if (sub) sub.inert = false;
            }
        });
    });
    all('.nav').forEach(function (n) {
        requestAnimationFrame(function () { requestAnimationFrame(function () { n.classList.add('is-ready'); }); });
    });

    /* ---------------------------------------------------------------- mobile nav drawer */
    var navOpener = doc.querySelector('[data-nav-open]');
    var nav = doc.getElementById('admin-nav');

    function navOpen() { return body.classList.contains('is-nav-open'); }

    function closeNav(returnFocus) {
        if (!navOpen()) return;
        body.classList.remove('is-nav-open');
        if (navOpener) {
            navOpener.setAttribute('aria-expanded', 'false');
            if (returnFocus !== false) navOpener.focus();
        }
    }

    if (navOpener && nav) {
        navOpener.addEventListener('click', function () {
            body.classList.add('is-nav-open');
            navOpener.setAttribute('aria-expanded', 'true');
            var target = nav.querySelector('.is-active') || focusables(nav)[0];
            if (target) target.focus();
        });
        nav.addEventListener('keydown', function (ev) { if (navOpen()) trap(nav, ev); });
        nav.addEventListener('click', function (ev) {
            if (navOpen() && ev.target.closest('a[href]')) closeNav(false);
        });
        all('[data-nav-close]').forEach(function (s) { s.addEventListener('click', function () { closeNav(); }); });
        window.matchMedia('(min-width: 1024px)').addEventListener('change', function (q) { if (q.matches) closeNav(false); });
    }

    /* ---------------------------------------------------------------- menus */
    function menuOf(button) { return doc.getElementById(button.getAttribute('aria-controls')) || button.nextElementSibling; }

    var MENU_GAP = 6;
    var MENU_EDGE = 8;

    // Puts the menu out of its table's way: fixed, measured from its button, aligned to the
    // button's end, kept inside the viewport, and turned upward when the room below is short and
    // the room above is larger.
    function placeMenu(button, menu) {
        var at = button.getBoundingClientRect();
        var vw = doc.documentElement.clientWidth;
        var vh = doc.documentElement.clientHeight;
        menu.style.position = 'fixed';
        menu.style.right = 'auto';
        menu.style.bottom = 'auto';
        menu.style.maxHeight = '';
        var width = menu.offsetWidth;
        var height = menu.offsetHeight;
        var below = vh - at.bottom - MENU_GAP - MENU_EDGE;
        var above = at.top - MENU_GAP - MENU_EDGE;
        var up = height > below && above > below;
        var room = up ? above : below;
        if (height > room) { menu.style.maxHeight = Math.max(room, 0) + 'px'; menu.style.overflowY = 'auto'; height = menu.offsetHeight; }
        var left = Math.min(Math.max(at.right - width, MENU_EDGE), Math.max(vw - width - MENU_EDGE, MENU_EDGE));
        var top = up ? at.top - MENU_GAP - height : at.bottom + MENU_GAP;
        menu.style.left = Math.round(left) + 'px';
        menu.style.top = Math.round(top) + 'px';
        menu.classList.toggle('menu--up', up);
    }

    function clearMenu(menu) {
        ['position', 'top', 'left', 'right', 'bottom', 'maxHeight', 'overflowY'].forEach(function (p) { menu.style[p] = ''; });
        menu.classList.remove('menu--up');
    }

    function closeMenu(b) {
        b.setAttribute('aria-expanded', 'false');
        var m = menuOf(b);
        if (m) { m.hidden = true; clearMenu(m); }
    }

    function closeMenus(except) {
        all('[data-menu][aria-expanded="true"]').forEach(function (b) {
            if (b !== except) closeMenu(b);
        });
    }

    doc.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-menu]');
        if (b) {
            var open = b.getAttribute('aria-expanded') === 'true';
            closeMenus(b);
            if (open) { closeMenu(b); return; }
            b.setAttribute('aria-expanded', 'true');
            var m = menuOf(b);
            if (m) {
                m.hidden = false;
                placeMenu(b, m);
                var f = m.querySelector('.menu__item:not([aria-disabled="true"]):not([disabled])') || m.querySelector('.menu__item');
                if (f) f.focus({ preventScroll: true });
            }
            return;
        }
        var item = ev.target.closest('.menu__item');
        if (item || !ev.target.closest('.menu')) closeMenus(null);
    });

    // A fixed menu would drift from its button, so it closes on resize and on any scroll outside it.
    window.addEventListener('resize', function () { closeMenus(null); });
    window.addEventListener('scroll', function (ev) {
        if (ev.target && ev.target.nodeType === 1 && ev.target.closest && ev.target.closest('.menu')) return;
        closeMenus(null);
    }, true);

    doc.addEventListener('keydown', function (ev) {
        var menu = ev.target.closest && ev.target.closest('.menu');
        if (menu && (ev.key === 'ArrowDown' || ev.key === 'ArrowUp' || ev.key === 'Home' || ev.key === 'End')) {
            ev.preventDefault();
            var items = all('.menu__item', menu).filter(function (el) { return visible(el) && !el.disabled; });
            var i = items.indexOf(ev.target);
            var next = ev.key === 'Home' ? 0 : ev.key === 'End' ? items.length - 1
                : (i + (ev.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
            if (items[next]) items[next].focus();
        }
    });

    /* ---------------------------------------------------------------- the ? help */
    // Its tip stays inside the screen (shifted from centered when the ? sits near an edge), and
    // Esc puts it away until the ? is hovered or focused again.
    function placeTip(help) {
        var at = help.getBoundingClientRect();
        var room = doc.documentElement.clientWidth;
        var width = Math.min(240, room - 32);
        var left = at.left + at.width / 2 - width / 2;
        var shift = Math.max(16 - left, 0) - Math.max(left + width - (room - 16), 0);
        help.style.setProperty('--tip-shift', Math.round(shift) + 'px');
        help.classList.remove('is-quiet');
    }
    ['mouseover', 'focusin'].forEach(function (type) {
        doc.addEventListener(type, function (ev) {
            var help = ev.target.closest && ev.target.closest('.help');
            if (help && !(ev.relatedTarget && help.contains(ev.relatedTarget))) placeTip(help);
        });
    });
    doc.addEventListener('keydown', function (ev) {
        if (ev.key !== 'Escape') return;
        all('.help:hover, .help:focus').forEach(function (help) { help.classList.add('is-quiet'); });
    });

    /* ---------------------------------------------------------------- tabs, the open one in the URL */
    all('[role="tablist"][data-tabs]').forEach(function (list) {
        var tabs = all('[role="tab"]', list);
        var param = list.getAttribute('data-tabs') || 'tab';

        function pick(tab, focus, remember) {
            tabs.forEach(function (t) {
                var on = t === tab;
                t.setAttribute('aria-selected', on ? 'true' : 'false');
                t.tabIndex = on ? 0 : -1;
                var panel = doc.getElementById(t.getAttribute('aria-controls'));
                if (panel) panel.hidden = !on;
            });
            if (focus) tab.focus();
            // A strip that scrolls keeps the open tab in view (a came-back page may open a late tab).
            var strip = list.getBoundingClientRect(), at = tab.getBoundingClientRect();
            if (at.left < strip.left || at.right > strip.right) list.scrollLeft += at.left - strip.left - (strip.width - at.width) / 2;
            // A page whose layout changes per tab (the product page's side panel on a phone) reads it here.
            var host = doc.querySelector('[data-tab-host]');
            if (host) host.setAttribute('data-active-tab', tab.getAttribute('data-tab'));
            if (remember) {
                try {
                    var u = new URL(window.location.href);
                    u.searchParams.set(param, tab.getAttribute('data-tab'));
                    history.replaceState(history.state, '', u);
                } catch (err) { /* an opaque URL keeps its tab in memory only */ }
            }
        }

        // A form that came back with errors opens the tab of its first error, whatever the URL says.
        var wanted = new URLSearchParams(window.location.search).get(param);
        var start = tabs.filter(function (t) { return t.hasAttribute('data-tab-start'); })[0]
            || tabs.filter(function (t) { return t.getAttribute('data-tab') === wanted; })[0]
            || tabs.filter(function (t) { return t.getAttribute('aria-selected') === 'true'; })[0] || tabs[0];
        if (start) pick(start, false, false);

        tabs.forEach(function (t, i) {
            t.addEventListener('click', function () { pick(t, false, true); });
            t.addEventListener('keydown', function (ev) {
                var j = null;
                if (ev.key === 'ArrowRight') j = (i + 1) % tabs.length;
                if (ev.key === 'ArrowLeft') j = (i - 1 + tabs.length) % tabs.length;
                if (ev.key === 'Home') j = 0;
                if (ev.key === 'End') j = tabs.length - 1;
                if (j !== null) { ev.preventDefault(); pick(tabs[j], true, true); }
            });
        });
    });

    /* ---------------------------------------------------------------- modals and drawers */
    var stack = [];

    function openOverlay(overlay, opener) {
        if (!overlay || !overlay.hidden) return;
        overlay.hidden = false;
        stack.push({ overlay: overlay, opener: opener || doc.activeElement });
        body.classList.add('is-overlay-open');
        var target = overlay.querySelector('[data-autofocus], [autofocus]') || focusables(overlay.querySelector('.modal__body, .drawer__body') || overlay)[0] || focusables(overlay)[0];
        if (target) target.focus();
    }

    function closeOverlay(overlay) {
        var at = -1;
        stack.forEach(function (entry, i) { if (entry.overlay === overlay) at = i; });
        if (at < 0) return;
        var entry = stack.splice(at, 1)[0];
        overlay.hidden = true;
        if (!stack.length) body.classList.remove('is-overlay-open');
        if (entry.opener && entry.opener.focus) entry.opener.focus();
    }

    doc.addEventListener('click', function (ev) {
        var opener = ev.target.closest('[data-open]');
        if (opener) {
            ev.preventDefault();
            closeMenus(null);
            openOverlay(doc.getElementById(opener.getAttribute('data-open')), opener);
            return;
        }
        var closer = ev.target.closest('[data-close]');
        if (closer) { closeOverlay(closer.closest('.overlay')); return; }
        if (ev.target.classList && ev.target.classList.contains('overlay')) closeOverlay(ev.target);
    });

    doc.addEventListener('keydown', function (ev) {
        var top = stack[stack.length - 1];
        if (top) {
            if (ev.key === 'Escape') { ev.preventDefault(); closeOverlay(top.overlay); return; }
            trap(top.overlay, ev);
            return;
        }
        if (ev.key === 'Escape') {
            var openMenu = doc.querySelector('[data-menu][aria-expanded="true"]');
            if (openMenu) { closeMenus(null); openMenu.focus(); return; }
            closeNav();
        }
    });

    /* ---------------------------------------------------------------- confirms, in place of confirm() */
    var confirmBox = doc.getElementById('admin-confirm');
    var pending = null;

    doc.addEventListener('click', function (ev) {
        var asker = ev.target.closest('[data-confirm]');
        if (!asker || !confirmBox || asker.hasAttribute('data-confirmed') || asker.closest('[data-confirm-own]')) return;
        ev.preventDefault();
        ev.stopImmediatePropagation();
        pending = asker;
        confirmBox.querySelector('[data-confirm-title]').textContent = asker.getAttribute('data-confirm');
        var text = confirmBox.querySelector('[data-confirm-text]');
        text.textContent = asker.getAttribute('data-confirm-text') || '';
        text.hidden = !text.textContent;
        // An action known to be refused offers no confirm button, only Close.
        var refused = asker.hasAttribute('data-confirm-refused');
        var go = confirmBox.querySelector('[data-confirm-go]');
        go.textContent = asker.getAttribute('data-confirm-label') || 'Confirm';
        go.hidden = refused;
        confirmBox.querySelector('.modal__foot [data-close]').textContent = refused ? 'Close' : 'Cancel';
        closeMenus(null);
        openOverlay(confirmBox, asker);
    }, true);

    if (confirmBox) {
        confirmBox.querySelector('[data-confirm-go]').addEventListener('click', function () {
            var asker = pending;
            pending = null;
            closeOverlay(confirmBox);
            if (!asker) return;
            // The click runs the element's own handlers once, then its form submit or link.
            asker.setAttribute('data-confirmed', '');
            if (asker.tagName === 'FORM') asker.requestSubmit();
            else asker.click();
            asker.removeAttribute('data-confirmed');
        });
    }

    /* ---------------------------------------------------------------- toasts and banners */
    function dismiss(el) {
        el.classList.add('is-leaving');
        window.setTimeout(function () { el.remove(); }, 160);
    }

    // On wider screens the toasts sit just below the page header row, clear of its buttons.
    function placeToasts() {
        var region = doc.getElementById('admin-toasts');
        var head = doc.querySelector('.phead');
        if (!region || !head || doc.body.classList.contains('is-framed')) return;
        if (window.innerWidth < 720) { region.style.removeProperty('top'); return; }
        var bar = doc.querySelector('.header');
        var floor = (bar ? bar.getBoundingClientRect().bottom : 0) + 16;
        region.style.top = Math.max(Math.round(head.getBoundingClientRect().bottom) + 8, floor) + 'px';
    }

    function arm(toast) {
        placeToasts();
        if (toast.getAttribute('data-state') !== 'bad') {
            window.setTimeout(function () { if (toast.isConnected) dismiss(toast); }, 5000);
        }
    }

    all('.toasts .toast').forEach(arm);
    doc.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-dismiss]');
        if (b) dismiss(b.closest('.toast, .banner'));
    });

    // A toast from script: a ui:toast event on document, detail { state, text }, where state is
    // good, warn, bad or info. A button with data-toast-show="<state>" shows data-toast-text.
    function toast(state, text) {
        var region = doc.getElementById('admin-toasts');
        var template = doc.getElementById('admin-toast-' + state);
        if (!region || !template || typeof text !== 'string' || text === '') return;
        var made = template.content.firstElementChild.cloneNode(true);
        made.querySelector('.toast__text').textContent = text;
        region.appendChild(made);
        arm(made);
    }
    doc.addEventListener('ui:toast', function (ev) {
        if (ev.detail) toast(ev.detail.state, ev.detail.text);
    });
    doc.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-toast-show]');
        if (b) toast(b.getAttribute('data-toast-show'), b.getAttribute('data-toast-text') || '');
    });

    /* ---------------------------------------------------------------- the save pattern and its leave guard */
    var forms = all('form[data-save-mode]');
    // Set just before this page leaves on purpose (a submit, a Discard that reloads, Cancel), so the
    // leave warning does not fire for it; cleared again when the page turns out to stay.
    var released = false;

    function guarded(form) { return form.getAttribute('data-save-mode') !== 'unguarded'; }

    /** Whether a guarded form other than the one given still holds unsaved edits. */
    function otherDirty(except) {
        return forms.some(function (f) { return f !== except && guarded(f) && f.classList.contains('is-dirty'); });
    }

    /** Releases the leave guard for a leave caused by this form, unless another form would lose edits. */
    function release(form) {
        released = !otherDirty(form);
    }

    function unbusy(form) {
        all('[aria-busy="true"]', form).concat(form.id ? all('[form="' + form.id + '"][aria-busy="true"]') : [])
            .forEach(function (b) { b.removeAttribute('aria-busy'); });
    }

    var pictures = new Map();

    forms.forEach(function (form) {
        var loaded = fieldEntries(form);
        var forced = form.hasAttribute('data-start-dirty');
        // Whether the admin has changed a field yet. Until then the picture of the loaded form is
        // taken again once the page has drawn its own rows and fields.
        var touched = false;

        function check() {
            var dirty = forced || !samePicture(fieldEntries(form), loaded);
            form.classList.toggle('is-dirty', dirty);
            if (form.id) all('[form="' + form.id + '"][data-when-dirty]').forEach(function (el) { el.hidden = !dirty; });
        }

        function note(ev) {
            var t = ev.target;
            if (ev.isTrusted && t && t.name && !(t.closest && t.closest('[data-dirty-ignore]'))) touched = true;
        }

        function edited(ev) {
            note(ev);
            released = false;
            check();
        }

        function retake() {
            loaded = fieldEntries(form);
            check();
        }

        form.addEventListener('input', edited);
        form.addEventListener('change', function (ev) { note(ev); check(); });
        // A field that rewrites its own value once it has loaded (the description editor) asks
        // for that value to count as loaded. Only that field's entries change.
        form.addEventListener('ui:rebase', function (ev) {
            var name = ev.detail && ev.detail.name;
            if (!name) return;
            loaded = retakeName(loaded, fieldEntries(form), name);
            check();
        });
        pictures.set(form, { retake: function (target) {
            var holder = target && target !== form && target.closest ? target.closest('[data-dirty-part]') : null;
            if (holder) {
                loaded = retakePart(loaded, fieldEntries(form), String(holder.getAttribute('data-dirty-part') || ''));
                check();
            } else {
                retake();
            }
        }, settle: function () { if (!touched) retake(); } });
        // A control placed outside the form element (a table cell) and joined with form="id"
        // does not bubble to the form, so it is listened to directly.
        if (form.id) all('[form="' + form.id + '"]').forEach(function (el) {
            el.addEventListener('input', edited);
            el.addEventListener('change', function (ev) { note(ev); check(); });
        });
        form.addEventListener('reset', function () { forced = false; window.setTimeout(check, 0); });
        // A control that fails the browser's own check stops the submit before it is sent.
        form.addEventListener('invalid', function () { released = false; unbusy(form); form.removeAttribute('data-submitting'); }, true);
        form.addEventListener('submit', function (ev) {
            if (ev.defaultPrevented) return;
            // One save at a time: while a post is on its way, a second one (Enter pressed again,
            // the other Save button, a double click) is dropped, so nothing is sent twice. The
            // mark clears when the submit is canceled, or when the page comes back from the cache.
            if (form.method.toLowerCase() === 'post') {
                if (form.hasAttribute('data-submitting')) { ev.preventDefault(); return; }
                form.setAttribute('data-submitting', '');
            }
            // Saving this form leaves the page; another form's edits still warn first.
            release(form);
            var by = ev.submitter;
            if (by && by.classList.contains('btn')) by.setAttribute('aria-busy', 'true');
            // A later handler may still cancel the submit; then the page stays and stays guarded.
            window.setTimeout(function () {
                if (ev.defaultPrevented) { released = false; unbusy(form); form.removeAttribute('data-submitting'); }
            }, 0);
        });
        check();
    });

    // The picture of each form is taken again once the page has drawn (its scripts' load work,
    // Alpine's start), unless the admin has already changed a field. A page that draws fields
    // later (rows fetched after load, a list refreshed) dispatches ui:form-ready when done: on
    // the form, for the whole form; on an element inside a data-dirty-part, for that part.
    function settleAll() { pictures.forEach(function (p) { p.settle(); }); }
    whenDrawn(doc, window, settleAll);
    doc.addEventListener('alpine:initialized', function () { whenDrawn(doc, window, settleAll); });
    doc.addEventListener('ui:form-ready', function (ev) {
        var t = ev.target;
        var form = t && (t.matches && t.matches('form[data-save-mode]') ? t : (t.form || (t.closest && t.closest('form[data-save-mode]'))));
        if (form && pictures.has(form)) pictures.get(form).retake(t);
    }, true);

    /** The save form a Discard or Cancel belongs to: the one around it, or the one its form="" names. */
    function boundForm(el) {
        var own = el.closest('form[data-save-mode]');
        if (own) return own;
        var id = el.getAttribute('form');
        var named = id ? doc.getElementById(id) : null;
        return named && named.matches('form[data-save-mode]') ? named : null;
    }

    doc.addEventListener('click', function (ev) {
        var discard = ev.target.closest('[data-discard]');
        if (discard) {
            ev.preventDefault();
            var own = discard.closest('form[data-save-mode]');
            var target = boundForm(discard);
            // A form that came back after a failed save was drawn with the posted values, so a
            // reset would only put those back. The page is opened again instead, as a fresh load
            // rather than a reload, which a browser may refill: the posted values are kept for
            // one page only, so it shows the stored record.
            if (target && target.hasAttribute('data-start-dirty')) {
                release(target);
                window.location.replace(window.location.href.split('#')[0]);
                return;
            }
            if (own) {
                // Beside the fields, or only when dirty: put back this form's loaded values only.
                own.reset();
                return;
            }
            // Bound with form="": reload the saved record, still warning if another form has edits.
            release(target);
            window.location.reload();
            return;
        }
        var cancel = ev.target.closest('[data-cancel]');
        if (cancel) {
            release(boundForm(cancel));
            // A Cancel that stays on the page (a modal's, or one a handler stops) keeps the guard.
            // A leave it starts has already passed the guard by the time this runs.
            var at = window.location.href;
            window.setTimeout(function () {
                if (ev.defaultPrevented || window.location.href === at) released = false;
            }, 0);
        }
    });

    window.addEventListener('beforeunload', function (ev) {
        if (released) return;
        var dirty = forms.some(function (f) { return guarded(f) && f.classList.contains('is-dirty'); });
        if (dirty) { ev.preventDefault(); ev.returnValue = ''; }
    });
    // Back from the bfcache: the page is live again, so its guard is too.
    window.addEventListener('pageshow', function (ev) {
        if (!ev.persisted) return;
        released = false;
        forms.forEach(function (form) { unbusy(form); form.removeAttribute('data-submitting'); });
    });

    /* ---------------------------------------------------------------- bulk select */
    all('[data-bulk-scope]').forEach(function (scope) {
        var bar = scope.querySelector('[data-bulk]');
        var head = scope.querySelector('[data-all-check]');
        var rows = all('[data-row-check]', scope);

        function sync() {
            var n = rows.filter(function (r) { return r.checked; }).length;
            rows.forEach(function (r) { var tr = r.closest('.tgroup') || r.closest('tr'); if (tr) tr.classList.toggle('is-selected', r.checked); });
            if (bar) {
                bar.hidden = n === 0;
                var count = bar.querySelector('[data-bulk-n]');
                if (count) count.textContent = n.toLocaleString();
            }
            if (head) { head.checked = n > 0 && n === rows.length; head.indeterminate = n > 0 && n < rows.length; }
        }

        rows.forEach(function (r) { r.addEventListener('change', sync); });
        if (head) head.addEventListener('change', function () { rows.forEach(function (r) { r.checked = head.checked; }); sync(); });
        var clear = scope.querySelector('[data-bulk-clear]');
        if (clear) clear.addEventListener('click', function () { rows.forEach(function (r) { r.checked = false; }); sync(); if (head) head.focus(); });
        sync();
    });

    /* ---------------------------------------------------------------- the permission matrix's counts */
    all('[data-matrix]').forEach(function (matrix) {
        var sheet = matrix.closest('.sheet') || matrix.parentNode;
        var total = sheet.querySelector('[data-matrix-count]');
        function tally(scope) {
            var boxes = all('input[type="checkbox"]', scope);
            return boxes.filter(function (b) { return b.checked; }).length + ' of ' + boxes.length;
        }
        function sync() {
            all('.matrix__section', matrix).forEach(function (section) {
                var count = section.querySelector('[data-section-count]');
                if (count) count.textContent = tally(section);
            });
            if (total) total.textContent = tally(matrix);
        }
        matrix.addEventListener('change', sync);
        // Discard puts the saved ticks back without a change event.
        var form = matrix.closest('form');
        if (form) {
            form.addEventListener('reset', function () { setTimeout(sync, 0); });
            form.addEventListener('click', function (ev) { if (ev.target.closest('[data-discard]')) setTimeout(sync, 0); });
        }
    });

    /* ---------------------------------------------------------------- drag to reorder a flat list */
    // A flat list (order statuses): its form carries data-reorder-form and data-flat, its rows
    // data-sort-id, and a grip ([data-grip]) drags a row before or after another. Each drop posts
    // the whole order as ids[].
    (function () {
        var form = doc.querySelector('[data-reorder-form][data-flat]');
        if (!form) return;
        var rows = function () { return all('tr[data-sort-id]'); };
        var dragged = null;
        var target = null;
        var mode = '';

        function finish() {
            if (dragged) {
                dragged.removeAttribute('draggable');
                dragged.classList.remove('is-dragging');
            }
            rows().forEach(function (r) { r.classList.remove('is-drop-before', 'is-drop-after'); });
            dragged = null;
            target = null;
        }

        doc.addEventListener('pointerdown', function (ev) {
            var grip = ev.target.closest('[data-grip]');
            if (!grip || ev.button > 0) return;
            var tr = grip.closest('tr[data-sort-id]');
            if (tr) tr.setAttribute('draggable', 'true');
        });
        doc.addEventListener('pointerup', function () {
            if (!dragged) rows().forEach(function (r) { r.removeAttribute('draggable'); });
        });
        doc.addEventListener('dragstart', function (ev) {
            var tr = ev.target.closest && ev.target.closest('tr[data-sort-id][draggable="true"]');
            if (!tr) return;
            dragged = tr;
            tr.classList.add('is-dragging');
            ev.dataTransfer.effectAllowed = 'move';
            ev.dataTransfer.setData('text/plain', tr.getAttribute('data-sort-id') || '');
        });
        doc.addEventListener('dragover', function (ev) {
            if (!dragged) return;
            var tr = ev.target.closest && ev.target.closest('tr[data-sort-id]');
            rows().forEach(function (r) { r.classList.remove('is-drop-before', 'is-drop-after'); });
            target = null;
            if (!tr || tr === dragged) return;
            var box = tr.getBoundingClientRect();
            mode = ev.clientY - box.top < box.height / 2 ? 'before' : 'after';
            target = tr;
            ev.preventDefault();
            ev.dataTransfer.dropEffect = 'move';
            tr.classList.add(mode === 'after' ? 'is-drop-after' : 'is-drop-before');
        });
        doc.addEventListener('drop', function (ev) {
            if (!dragged || !target) return;
            ev.preventDefault();
            var moving = dragged.getAttribute('data-sort-id');
            var targetId = target.getAttribute('data-sort-id');
            var current = rows().map(function (r) { return r.getAttribute('data-sort-id'); });
            var ids = current.filter(function (id) { return id !== moving; });
            ids.splice(ids.indexOf(targetId) + (mode === 'after' ? 1 : 0), 0, moving);
            finish();
            if (ids.join(',') === current.join(',')) return;
            all('input[name="ids[]"]', form).forEach(function (i) { i.remove(); });
            ids.forEach(function (id) {
                var input = doc.createElement('input');
                input.type = 'hidden';
                input.name = 'ids[]';
                input.value = id;
                form.appendChild(input);
            });
            form.submit();
        });
        doc.addEventListener('dragend', finish);
    })();

    /* ---------------------------------------------------------------- arranging a tree */
    // A tree list ([data-tree], naming the id of its order field) has rows tr[data-tree-id]
    // with data-depth, in tree order: a row's branch is the rows right below it that sit deeper,
    // and a branch always moves whole. A row's handle ([data-tree-handle]) drags its branch
    // anywhere in the tree: where it is dropped sets its place, how far left or right its level,
    // from the top level down to one level under the row above. On the focused handle, Up and
    // Down move it among its siblings, Right puts it under the sibling above, Left takes it one
    // level out. [data-tree-move="up|down"] in a row (its row menu) does the same as Up and Down.
    // Nothing is posted as it moves: every move writes the order field, every row in display
    // order with its level as JSON ([[id, level], ...]), and tells its form, so the save pattern
    // marks it dirty and guards the page until Save. Optional parts of a row:
    // [data-tree-name] (its name), [data-tree-path] (the full path, filled for rows below the
    // top level) and [data-tree-children] (its subcategory count), kept current as it moves.
    all('[data-tree]').forEach(function (root) {
        var field = doc.getElementById(root.getAttribute('data-tree'));
        var host = root.querySelector('tr[data-tree-id]');
        if (!field || !host) return;
        host = host.parentNode;
        var status = doc.createElement('p');
        status.className = 'sr-only';
        status.setAttribute('role', 'status');
        status.setAttribute('aria-live', 'polite');
        root.appendChild(status);
        var line = doc.createElement('div');
        line.className = 'tree-drop';
        line.hidden = true;
        root.appendChild(line);
        var drag = null;

        function rows() { return all('tr[data-tree-id]', host); }
        function depthOf(tr) { return parseInt(tr.getAttribute('data-depth'), 10) || 0; }
        function nameOf(tr) {
            var el = tr.querySelector('[data-tree-name]');
            return el ? el.textContent.trim() : 'Item';
        }
        function step() {
            var cell = root.querySelector('.tree-name');
            var px = cell ? parseFloat(getComputedStyle(cell).getPropertyValue('--tree-step')) : NaN;
            return px > 0 ? px : 24;
        }
        function say(text) {
            status.textContent = '';
            window.setTimeout(function () { status.textContent = text; }, 30);
        }

        function branch(tr) {
            var list = rows();
            var at = list.indexOf(tr);
            var out = [tr];
            for (var i = at + 1; i < list.length && depthOf(list[i]) > depthOf(tr); i++) out.push(list[i]);
            return out;
        }
        function siblingBefore(tr) {
            var list = rows();
            var d = depthOf(tr);
            for (var i = list.indexOf(tr) - 1; i >= 0; i--) {
                var dd = depthOf(list[i]);
                if (dd === d) return list[i];
                if (dd < d) return null;
            }
            return null;
        }
        function siblingAfter(tr) {
            var b = branch(tr);
            var next = b[b.length - 1].nextElementSibling;
            return next && next.hasAttribute('data-tree-id') && depthOf(next) === depthOf(tr) ? next : null;
        }
        function after(list) {
            var next = list[list.length - 1].nextElementSibling;
            return next && next.hasAttribute('data-tree-id') ? next : null;
        }

        function sync() {
            var paths = [];
            var parents = [];
            var counts = {};
            var order = [];
            rows().forEach(function (tr) {
                var d = depthOf(tr);
                var id = tr.getAttribute('data-tree-id');
                parents.length = d;
                paths.length = d;
                var parent = d > 0 ? parents[d - 1] : null;
                if (parent !== null) counts[parent] = (counts[parent] || 0) + 1;
                paths[d] = d > 0 ? paths[d - 1] + ' > ' + nameOf(tr) : nameOf(tr);
                parents[d] = id;
                order.push([parseInt(id, 10), d]);
                var path = tr.querySelector('[data-tree-path]');
                if (path) {
                    path.textContent = d > 0 ? paths[d] : '';
                    path.hidden = d === 0;
                }
            });
            rows().forEach(function (tr) {
                var children = tr.querySelector('[data-tree-children]');
                if (children) children.textContent = String(counts[tr.getAttribute('data-tree-id')] || 0);
                var up = tr.querySelector('[data-tree-move="up"]');
                var down = tr.querySelector('[data-tree-move="down"]');
                if (up) up.disabled = !siblingBefore(tr);
                if (down) down.disabled = !siblingAfter(tr);
            });
            return order;
        }

        function place(list, before, depth) {
            var shift = depth - depthOf(list[0]);
            list.forEach(function (tr) {
                host.insertBefore(tr, before);
                tr.setAttribute('data-depth', String(depthOf(tr) + shift));
            });
            field.value = JSON.stringify(sync());
            field.dispatchEvent(new Event('input', { bubbles: true }));
        }

        var moves = {
            up: function (tr) {
                var sib = siblingBefore(tr);
                if (!sib) return null;
                place(branch(tr), sib, depthOf(tr));
                return nameOf(tr) + ' moved up.';
            },
            down: function (tr) {
                var sib = siblingAfter(tr);
                if (!sib) return null;
                place(branch(tr), after(branch(sib)), depthOf(tr));
                return nameOf(tr) + ' moved down.';
            },
            in: function (tr) {
                var sib = siblingBefore(tr);
                if (!sib) return null;
                var b = branch(tr);
                place(b, after(b), depthOf(tr) + 1);
                return nameOf(tr) + ' is now under ' + nameOf(sib) + '.';
            },
            out: function (tr) {
                var d = depthOf(tr);
                if (d === 0) return null;
                var list = rows();
                var parent = null;
                for (var i = list.indexOf(tr) - 1; i >= 0; i--) {
                    if (depthOf(list[i]) === d - 1) { parent = list[i]; break; }
                }
                if (!parent) return null;
                var b = branch(tr);
                var rest = branch(parent).filter(function (r) { return b.indexOf(r) === -1; });
                var last = rest[rest.length - 1];
                var before = last.nextElementSibling;
                while (before && b.indexOf(before) !== -1) before = before.nextElementSibling;
                place(b, before && before.hasAttribute('data-tree-id') ? before : null, d - 1);
                return nameOf(tr) + ' moved out a level.';
            },
        };

        root.addEventListener('keydown', function (ev) {
            var handle = ev.target.closest('[data-tree-handle]');
            if (!handle) return;
            var how = { ArrowUp: 'up', ArrowDown: 'down', ArrowRight: 'in', ArrowLeft: 'out' }[ev.key];
            if (!how) return;
            ev.preventDefault();
            var tr = handle.closest('tr[data-tree-id]');
            var said = moves[how](tr);
            if (said) {
                handle.focus();
                say(said + ' Save to keep the new order.');
            }
        });

        root.addEventListener('click', function (ev) {
            var button = ev.target.closest('[data-tree-move]');
            if (!button || button.disabled) return;
            var tr = button.closest('tr[data-tree-id]');
            var how = button.getAttribute('data-tree-move');
            if (!tr || !moves[how]) return;
            var said = moves[how](tr);
            if (said) say(said + ' Save to keep the new order.');
        });

        function marker(prev, next, depth) {
            var anchor = next || prev;
            if (!anchor) { line.hidden = true; return; }
            var rootBox = root.getBoundingClientRect();
            var box = anchor.getBoundingClientRect();
            var cell = anchor.querySelector('.tree-name');
            var left = (cell ? cell.getBoundingClientRect().left - rootBox.left : 0)
                + (depth - depthOf(anchor)) * step();
            line.hidden = false;
            line.style.top = ((next ? box.top : box.bottom) - rootBox.top - 1) + 'px';
            line.style.left = Math.max(0, left) + 'px';
        }

        root.addEventListener('pointerdown', function (ev) {
            var handle = ev.target.closest('[data-tree-handle]');
            if (!handle || (ev.button !== undefined && ev.button > 0)) return;
            ev.preventDefault();
            if (handle.setPointerCapture) handle.setPointerCapture(ev.pointerId);
            var tr = handle.closest('tr[data-tree-id]');
            var b = branch(tr);
            drag = { branch: b, x: ev.clientX, base: depthOf(tr), target: null };
            b.forEach(function (r) { r.classList.add('is-dragging'); });
            root.classList.add('is-arranging');
        });

        root.addEventListener('pointermove', function (ev) {
            if (!drag) return;
            var others = rows().filter(function (r) { return drag.branch.indexOf(r) === -1; });
            var index = others.length;
            for (var i = 0; i < others.length; i++) {
                var box = others[i].getBoundingClientRect();
                if (ev.clientY < box.top + box.height / 2) { index = i; break; }
            }
            var prev = others[index - 1] || null;
            var next = others[index] || null;
            var max = prev ? depthOf(prev) + 1 : 0;
            var min = next ? Math.min(depthOf(next), max) : 0;
            var wanted = drag.base + Math.round((ev.clientX - drag.x) / step());
            var depth = Math.max(min, Math.min(max, wanted));
            drag.target = { before: next, depth: depth };
            marker(prev, next, depth);
            if (ev.clientY < 70) window.scrollBy(0, -14);
            else if (ev.clientY > window.innerHeight - 70) window.scrollBy(0, 14);
        });

        function end() {
            if (!drag) return;
            var d = drag;
            drag = null;
            d.branch.forEach(function (r) { r.classList.remove('is-dragging'); });
            root.classList.remove('is-arranging');
            line.hidden = true;
            if (!d.target) return;
            var first = d.branch[0];
            var same = (after(d.branch) === d.target.before) && depthOf(first) === d.target.depth;
            if (same) return;
            place(d.branch, d.target.before, d.target.depth);
            say(nameOf(first) + ' moved. Save to keep the new order.');
        }

        root.addEventListener('pointerup', end);
        root.addEventListener('pointercancel', end);
        root.addEventListener('lostpointercapture', end);

        sync();
    });

    /* ---------------------------------------------------------------- fields shown for one value of a select */
    // data-reveal-for names the select (by id) and data-reveal-value the value that shows the
    // element. Without this script the element carries no hidden mark of its own, so every field shows.
    all('[data-reveal-for]').forEach(function (el) {
        var select = doc.getElementById(el.getAttribute('data-reveal-for'));
        if (!select) return;
        function sync() { el.hidden = select.value !== el.getAttribute('data-reveal-value'); }
        select.addEventListener('change', sync);
        sync();
    });

    /* ---------------------------------------------------------------- copy a field's value */
    // data-copy names an element by id: an input or textarea gives its value, any other element
    // (a pre, a span) its text. The button then reads "Copied" and carries is-copied for two
    // seconds, told to screen readers through a polite live region. Where the clipboard is
    // refused, the value is selected so it can be copied by hand.
    var copyNote = null;
    function copied(b) {
        if (!copyNote) {
            copyNote = doc.createElement('span');
            copyNote.className = 'sr-only';
            copyNote.setAttribute('aria-live', 'polite');
            body.appendChild(copyNote);
        }
        copyNote.textContent = '';
        setTimeout(function () { copyNote.textContent = 'Copied'; }, 50);
        var label = Array.prototype.filter.call(b.childNodes, function (n) { return n.nodeType === 3 && n.textContent.trim(); })[0];
        b.classList.add('is-copied');
        if (label && !b.hasAttribute('data-copy-label')) b.setAttribute('data-copy-label', label.textContent);
        if (label) label.textContent = 'Copied';
        clearTimeout(b._copyTimer);
        b._copyTimer = setTimeout(function () {
            b.classList.remove('is-copied');
            if (label) label.textContent = b.getAttribute('data-copy-label');
        }, 2000);
    }
    doc.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-copy]');
        if (!b) return;
        var field = doc.getElementById(b.getAttribute('data-copy'));
        if (!field) return;
        var isField = field.matches('input, textarea');
        var text = isField ? field.value : field.textContent;
        function byHand() {
            if (isField) { field.focus(); field.select(); return; }
            var range = doc.createRange();
            range.selectNodeContents(field);
            var sel = window.getSelection();
            sel.removeAllRanges();
            sel.addRange(range);
        }
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(function () { copied(b); }, byHand);
        } else {
            byHand();
            try { if (doc.execCommand('copy')) copied(b); } catch (e) { /* selected for a manual copy */ }
        }
    });

    /* ---------------------------------------------------------------- select a whole value on focus or click */
    doc.addEventListener('focusin', function (ev) { if (ev.target.matches && ev.target.matches('[data-select-all]')) ev.target.select(); });
    doc.addEventListener('click', function (ev) { if (ev.target.matches && ev.target.matches('[data-select-all]')) ev.target.select(); });

    /* ---------------------------------------------------------------- API key access */
    // [data-access] holds the presets (radios named preset) and the rows ([data-row], each a
    // group of None / Read / Read and write radios). A preset fills every row: Read only at Read,
    // Full access at the highest level, using only levels marked data-grant. Under a preset the
    // field rows stay in view under Advanced; one changed by hand turns the preset to Custom,
    // unless the rows still match a preset. With data-keep-levels (a key's own page), picking
    // Custom again puts back the levels the page loaded with. [data-when] shows
    // what belongs to the preset; [data-sum] lists the rows at each level; [data-adv-count]
    // counts the field rows that are on. The server turns the same choice into scopes.
    all('[data-access]').forEach(function (box) {
        var rows = all('[data-row]', box);
        var loaded = rows.map(function (row) { return level(row); });
        function radios(row) { return all('input[type="radio"]', row); }
        function level(row) {
            var on = radios(row).filter(function (r) { return r.checked; })[0];
            return on ? on.value : 'none';
        }
        function target(row, preset) {
            var order = preset === 'full' ? ['rw', 'r'] : ['r'];
            for (var i = 0; i < order.length; i++) {
                var hit = radios(row).filter(function (r) { return r.value === order[i] && r.hasAttribute('data-grant'); })[0];
                if (hit) return order[i];
            }
            return 'none';
        }
        function outside(row) { return target(row, 'full') === 'none'; }
        function matches(preset) { return rows.every(function (row) { return level(row) === target(row, preset); }); }
        function show(preset) {
            box.setAttribute('data-preset-now', preset);
            all('[data-when]', box).forEach(function (el) { el.hidden = el.getAttribute('data-when').split(' ').indexOf(preset) < 0; });
        }
        function choose(preset) {
            var radio = box.querySelector('input[name="preset"][value="' + preset + '"]');
            if (radio) radio.checked = true;
            show(preset);
        }
        function summarize() {
            var names = { rw: [], r: [] };
            rows.forEach(function (row) {
                var at = level(row);
                if (names[at] && !outside(row)) names[at].push(row.getAttribute('data-label'));
            });
            all('[data-sum]', box).forEach(function (out) {
                var list = names[out.getAttribute('data-sum')] || [];
                out.textContent = list.join(', ');
                var line = out.closest('li');
                if (line) line.classList.toggle('is-none', list.length === 0);
            });
            var count = box.querySelector('[data-adv-count]');
            if (count) {
                var on = rows.filter(function (row) { return row.hasAttribute('data-field') && level(row) !== 'none'; }).length;
                count.textContent = on ? '(' + on + ' on)' : '';
            }
        }
        box.addEventListener('change', function (ev) {
            var input = ev.target;
            if (input.name === 'preset') {
                if (input.value !== 'custom' || box.hasAttribute('data-keep-levels')) {
                    rows.forEach(function (row, i) {
                        var want = input.value === 'custom' ? loaded[i] : target(row, input.value);
                        radios(row).forEach(function (r) { r.checked = r.value === want; });
                    });
                }
                show(input.value);
            } else if (input.closest('[data-row]')) {
                var now = box.getAttribute('data-preset-now');
                if (now !== 'custom') choose(matches('read') ? 'read' : (matches('full') ? 'full' : 'custom'));
            }
            summarize();
        });
    });

    /* ---------------------------------------------------------------- extensions */
    // Upload opens the file picker; the zip chosen is posted at once and the page comes back
    // with the answer as a toast.
    doc.addEventListener('click', function (ev) {
        var pick = ev.target.closest('[data-ext-pick]');
        if (!pick) return;
        var form = pick.closest('[data-ext-upload]');
        var input = form && form.querySelector('[data-ext-zip]');
        if (input && pick.getAttribute('aria-busy') !== 'true') input.click();
    });
    doc.addEventListener('change', function (ev) {
        var input = ev.target.closest('[data-ext-zip]');
        if (!input || !input.files || !input.files.length) return;
        var form = input.closest('[data-ext-upload]');
        var pick = form.querySelector('[data-ext-pick]');
        if (pick) pick.setAttribute('aria-busy', 'true');
        form.submit();
    });
    // A saved secret: Change opens an empty input for a new value; Keep saved closes it again,
    // so nothing is sent and the saved value stays.
    doc.addEventListener('click', function (ev) {
        var change = ev.target.closest('[data-secret-change]');
        var keep = ev.target.closest('[data-secret-keep]');
        var box = (change || keep) && (change || keep).closest('[data-secret]');
        if (!box) return;
        var input = box.querySelector('[data-secret-new] input');
        box.querySelector('[data-secret-saved]').hidden = !!change;
        box.querySelector('[data-secret-new]').hidden = !change;
        input.disabled = !change;
        input.value = '';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        (change ? input : box.querySelector('[data-secret-change]')).focus({ preventScroll: true });
    });

    /* ---------------------------------------------------------------- charts and sortable lists */
    mountCharts(doc);
    mountSortables(doc);

    /* ---------------------------------------------------------------- opened on load (a form that came back with errors) */
    all('.overlay[data-open-on-load]').forEach(function (o) { openOverlay(o, null); });
})();
