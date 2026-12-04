(function () {
    function reveal(row) {
        var open = row.querySelector('[aria-current="page"]');
        if (!open || row.scrollWidth <= row.clientWidth) return;
        var r = row.getBoundingClientRect();
        var o = open.getBoundingClientRect();
        row.scrollLeft += (o.left - r.left) - (row.clientWidth - o.width) / 2;
    }

    function run() {
        document.querySelectorAll('.fq-chans, .fq-storetabs').forEach(reveal);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', run, { once: true });
    } else {
        run();
    }
})();
