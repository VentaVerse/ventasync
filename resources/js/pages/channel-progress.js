import { initChannelListings } from './channel-listings';

document.addEventListener('DOMContentLoaded', function () {
    [
        ['#shopee-page-progress', 'Shopee'],
        ['#lazada-page-progress', 'Lazada'],
    ].forEach(function (channel) {
        initChannelListings({
            overlaySelector: channel[0],
            bulkField: 'ids[]',
            slowTitle: 'Talking to ' + channel[1],
            bulkTitle: (count) => 'Working on ' + count + (count === 1 ? ' product' : ' products'),
            emptyMessage: 'Select at least one product first.',
        });
    });
});
