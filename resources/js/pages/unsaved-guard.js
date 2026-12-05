(function () {
    var STALE = 'This sends the last saved version. The changes on this page are not saved yet, so they are not included.';

    function snapshot(form) {
        try {
            var out = [];
            new FormData(form).forEach(function (value, key) {
                out.push(key + '=' + value);
            });
            return out.join('&');
        } catch (e) {
            return null;
        }
    }

    function init() {
        var form = document.querySelector('form[data-guard-unsaved]');
        if (!form) return;

        var stale = Array.prototype.slice.call(document.querySelectorAll('[data-guard-stale]'));
        if (!stale.length) return;

        var saved = snapshot(form);
        if (saved === null) return;

        stale.forEach(function (el) {
            el.setAttribute('data-guard-said', el.getAttribute('data-confirm') || '');
        });

        function refresh() {
            var isDirty = snapshot(form) !== saved;
            stale.forEach(function (el) {
                var own = el.getAttribute('data-guard-said') || '';
                el.setAttribute('data-confirm', isDirty ? STALE + (own !== '' ? ' ' + own : '') : own);
            });
        }

        ['input', 'change', 'click'].forEach(function (name) {
            document.addEventListener(name, function (e) {
                var t = e.target;
                if (form.contains(t) || (t && t.form === form)) window.setTimeout(refresh, 0);
            });
        });

        refresh();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
