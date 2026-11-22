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
}
