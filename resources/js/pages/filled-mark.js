(function () {
    function onEdit(e) {
        var target = e.target;
        if (!(target instanceof Element)) return;
        var scope = target.closest('[data-filled-scope]');
        if (!scope) return;
        var only = (scope.getAttribute('data-filled-scope') || '').split(' ').filter(function (name) {
            return name && name !== 'data-filled-scope';
        });
        if (only.length && only.indexOf(target.getAttribute('name') || '') === -1) return;
        scope.querySelectorAll('[data-filled-mark]').forEach(function (mark) { mark.classList.add('is-gone'); });
    }

    document.addEventListener('input', onEdit);
    document.addEventListener('change', onEdit);
})();
