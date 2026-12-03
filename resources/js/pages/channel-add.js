document.addEventListener('DOMContentLoaded', function () {
    var modal = document.getElementById('add-store-modal');
    if (!modal) return;

    var channelStep = modal.querySelector('[data-add-step="channel"]');
    var forms = Array.prototype.slice.call(modal.querySelectorAll('[data-add-form]'));

    function showChannelStep() {
        channelStep.hidden = false;
        forms.forEach(function (f) { f.hidden = true; });
        var first = channelStep.querySelector('[data-add-pick]');
        if (first) window.setTimeout(function () { first.focus(); }, 0);
    }

    function pick(id) {
        channelStep.hidden = true;
        forms.forEach(function (f) {
            var match = f.getAttribute('data-add-form') === id;
            f.hidden = !match;
            if (match) {
                var input = f.querySelector('input[name="store_name"]');
                if (input) input.focus();
            }
        });
    }

    document.querySelectorAll('[data-add-store-open]').forEach(function (btn) {
        if (!btn.hasAttribute('data-open')) btn.setAttribute('data-open', 'add-store-modal');
        btn.addEventListener('click', showChannelStep);
    });
    modal.querySelectorAll('[data-add-pick]').forEach(function (tile) {
        tile.addEventListener('click', function () { pick(tile.getAttribute('data-add-pick')); });
    });
    modal.querySelectorAll('[data-add-back]').forEach(function (btn) {
        btn.addEventListener('click', showChannelStep);
    });

    modal.querySelectorAll('[data-ch-logo]').forEach(function (img) {
        img.addEventListener('error', function () { img.hidden = true; });
        if (img.complete && img.naturalWidth === 0) img.hidden = true;
    });
});
