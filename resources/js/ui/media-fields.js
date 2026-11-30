/*
 * The admin's ways into the shared media library (its hook window.VentaCart.media, its settings
 * printed by the media-library component): withMedia() and openMedia() for any script, openers held
 * (aria-disabled) until the library's script has arrived, and the one-picture image field
 * (a brand's or a category's picture), whose Choose button opens the library for one file.
 * Each field keeps storing the library path in its hidden input, as before.
 */

var pending = null;
var waiting = [];

function ready() { return !!(window.VentaCart && window.VentaCart.media); }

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
    if (ready()) return use(window.VentaCart.media);
    pending = use;
    return null;
}

/**
 * Marks an opener unusable until the library's script has arrived. A page whose built script
 * is missing keeps its openers grayed out instead of drawing buttons that do nothing. An opener
 * marked data-media-own-state is left alone: its page script owns its grayed state and grays
 * it the same way until the script arrives (it reads mediaReady() and ventacart:media-ready).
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

document.addEventListener('ventacart:media-ready', function (ev) {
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

function setUpImageField(field) {
    var input = field.querySelector('[data-image-path]');
    var img = field.querySelector('[data-image-img]');
    var name = field.querySelector('[data-image-name]');
    var none = field.querySelector('[data-image-none]');
    var remove = field.querySelector('[data-image-remove]');
    var choose = field.querySelector('[data-media-pick="field"]');
    var chooseLabel = field.querySelector('[data-image-choose-label]');

    function show(item) {
        input.value = item ? item.path : '';
        if (img) {
            if (item && item.thumb) { img.src = item.thumb; img.hidden = false; } else { img.removeAttribute('src'); img.hidden = true; }
        }
        if (name) name.textContent = item ? item.name : '';
        if (none) none.hidden = !!(item && item.thumb);
        if (remove) remove.hidden = !item;
        if (chooseLabel) chooseLabel.textContent = item ? 'Change' : 'Choose a photo';
        var form = input.form;
        if (form) form.dispatchEvent(new Event('change', { bubbles: true }));
    }

    if (choose) {
        choose.addEventListener('click', function () {
            openMedia({
                mode: 'single',
                kind: choose.getAttribute('data-media-kind') || 'default',
                value: input.value || null,
                title: choose.getAttribute('data-media-title') || undefined,
                opener: choose,
                onChoose: function (items) { show(items[0] || null); },
            });
        });
    }
    if (remove) remove.addEventListener('click', function () { show(null); if (choose) choose.focus(); });
}

document.addEventListener('DOMContentLoaded', function () {
    Array.prototype.slice.call(document.querySelectorAll('[data-image-field]')).forEach(setUpImageField);
    if (mediaOnPage()) Array.prototype.slice.call(document.querySelectorAll('[data-media-pick]')).forEach(holdUntilReady);
});
