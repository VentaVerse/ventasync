/*
 * Mounts the description editor on every textarea[data-rich-text]. The editor is its own chunk,
 * loaded only on a page that has such a field. If it cannot load or start, the textarea stays as
 * it is and still posts the description as HTML.
 */
function mountAll() {
    var fields = Array.prototype.slice.call(document.querySelectorAll('textarea[data-rich-text]'));
    if (!fields.length) return;
    import('./rich-text/editor.js')
        .then(function (module) {
            fields.forEach(function (field) {
                try {
                    module.mount(field);
                } catch (e) {
                    var frame = field.previousElementSibling;
                    if (frame && frame.classList.contains('rte')) frame.remove();
                    field.hidden = false;
                }
            });
        })
        .catch(function () { /* the plain textarea keeps working */ });
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mountAll);
else mountAll();
