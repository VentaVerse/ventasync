(function () {
    function overlay() {
        return document.querySelector('[data-busy-overlay]');
    }

    function show(title) {
        var el = overlay();
        if (!el) return;

        var titleEl = el.querySelector('[data-busy-title]');
        if (titleEl) {
            if (!titleEl.hasAttribute('data-busy-default')) titleEl.setAttribute('data-busy-default', titleEl.textContent);
            titleEl.textContent = title || titleEl.getAttribute('data-busy-default');
        }

        el.hidden = false;
    }

    function hide() {
        var el = overlay();
        if (el) el.hidden = true;
    }

    function slowAction(form, submitter) {
        if (!form.hasAttribute || !form.hasAttribute('data-slow-action')) return false;
        var only = form.getAttribute('data-slow-action');
        return !only || (submitter !== null && submitter.name === only);
    }

    document.addEventListener('submit', function (e) {
        if (e.defaultPrevented) return;

        var form = e.target;
        var submitter = e.submitter || null;
        var title = (submitter && submitter.getAttribute('data-busy'))
            || (form.getAttribute && form.getAttribute('data-busy'));
        if (!title && !slowAction(form, submitter)) return;

        var target = (submitter && submitter.getAttribute('formtarget')) || form.target;
        if (target === '_blank') return;

        show(title);
    });

    document.addEventListener('busy:show', function (e) {
        show((e.detail && e.detail.title) || '');
    });

    document.addEventListener('busy:hide', hide);

    window.addEventListener('pageshow', hide);
})();
