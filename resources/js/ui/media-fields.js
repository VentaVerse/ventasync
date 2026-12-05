/*
 * The admin's ways into the shared media library (its hook window.MediaLibrary, its settings
 * printed by the media-library component): withMedia() and openMedia() for any script, and openers
 * held (aria-disabled) until the library's script has arrived.
 */

var pending = null;
var waiting = [];

function ready() { return !!window.MediaLibrary; }

/** Whether the library's script has set its hook. */
export function mediaReady() { return ready(); }

/** Whether this page printed the library's settings, so an opener can work. */
export function mediaOnPage() {
    return !!document.getElementById('media-library-config');
}

/**
 * Runs use(hook) once the library's script has set its hook. Until then only the last request
 * waits, so clicks made before the script arrives open one library, not several.
 */
export function withMedia(use) {
    if (ready()) return use(window.MediaLibrary);
    pending = use;
    return null;
}

/**
 * Marks an opener unusable until the library's script has arrived. A page whose built script
 * is missing keeps its openers grayed out instead of drawing buttons that do nothing. An opener
 * marked data-media-own-state is left alone: its page script owns its grayed state and grays
 * it the same way until the script arrives (it reads mediaReady() and media:ready).
 */
export function holdUntilReady(opener) {
    if (!opener || ready() || opener.hasAttribute('data-media-own-state')) return;
    opener.setAttribute('aria-disabled', 'true');
    waiting.push(opener);
}

/** Whether an opener is waiting for the script. */
export function held(opener) {
    return !!opener && opener.getAttribute('aria-disabled') === 'true';
}

document.addEventListener('media:ready', function (ev) {
    waiting.forEach(function (opener) { opener.removeAttribute('aria-disabled'); });
    waiting = [];
    if (pending) {
        var use = pending;
        pending = null;
        use(ev.detail);
    }
});

/** The folder a kind of field opens in when nothing is remembered: root/kind, if it exists. */
function folderFor(kind) {
    try {
        var config = JSON.parse(document.getElementById('media-library-config').textContent || '{}');
        return config.root && kind ? config.root + '/' + kind : undefined;
    } catch (e) {
        return undefined;
    }
}

/**
 * Opens the library with these options, once it is ready. options.when, if given, is asked
 * again at that moment, so a click that waited for the script opens nothing once it no
 * longer applies.
 */
export function openMedia(options) {
    if (!mediaOnPage() || held(options.opener)) return;
    withMedia(function (media) {
        if (options.when && !options.when()) return;
        media.open(Object.assign({ folder: folderFor(options.kind) }, options));
    });
}

document.addEventListener('DOMContentLoaded', function () {
    if (mediaOnPage()) Array.prototype.slice.call(document.querySelectorAll('[data-media-pick]')).forEach(holdUntilReady);
});
