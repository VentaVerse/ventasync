function initOrderSelection(scope) {
    var counted = scope.querySelectorAll('[data-confirm-count], [data-busy-count]');

    if (counted.length === 0) return;

    function update() {
        var picked = scope.querySelectorAll('[data-row-check]:checked').length;

        [['data-confirm-count', 'data-confirm'], ['data-busy-count', 'data-busy']].forEach(function (pair) {
            Array.prototype.forEach.call(scope.querySelectorAll('[' + pair[0] + ']'), function (el) {
                el.setAttribute(pair[1], el.getAttribute(pair[0]).replace(':n', picked));
            });
        });
    }

    scope.addEventListener('change', function (e) {
        if (e.target && e.target.matches && e.target.matches('[data-row-check], [data-all-check]')) {
            update();
        }
    });

    scope.addEventListener('click', function (e) {
        if (e.target && e.target.closest && e.target.closest('[data-bulk-clear]')) {
            window.setTimeout(update, 0);
        }
    });

    update();
}

document.addEventListener('DOMContentLoaded', function () {
    Array.prototype.slice
        .call(document.querySelectorAll('[data-order-selection]'))
        .forEach(initOrderSelection);
});
