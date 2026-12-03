{
const { initChannelListings } = window.VentaSync;

document.addEventListener('DOMContentLoaded', function () {
    var root = document.querySelector('[data-magento-listings]');
    if (!root) return;
    var store = root.getAttribute('data-store-name') || 'the store';
    initChannelListings({
        overlaySelector: '#magento-listings-progress',
        bulkField: root.id === 'magento-group-page' ? 'ids[]' : 'product_ids[]',
        slowTitle: 'Talking to ' + store,
        bulkTitle: (count) => 'Working on ' + count + (count === 1 ? ' product' : ' products'),
        emptyMessage: 'Select at least one product first.',
    });
});

document.addEventListener('change', function (e) {
    var select = e.target.closest ? e.target.closest('[data-magento-status-target]') : null;
    if (!select || !select.form) return;
    var option = select.options[select.selectedIndex];
    var text = option ? option.getAttribute('data-confirm-text') : null;
    var submit = select.form.querySelector('[data-magento-status-submit]');
    if (text && submit) submit.setAttribute('data-confirm', text);
});
}
