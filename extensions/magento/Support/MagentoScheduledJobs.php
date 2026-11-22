<?php

namespace Extensions\Magento\Support;

use App\Channels\Support\StoreScheduledJobs;

class MagentoScheduledJobs
{
    public const JOBS = [
        ['magento:sync orders', 'Sync Orders', 5, 'minute'],
        ['magento:push-stock', 'Push Stock', 15, 'minute'],
        ['magento:push-price', 'Push Price', 30, 'minute'],
        ['magento:refresh-listing-status', 'Refresh Listing Status', 30, 'minute'],
    ];

    public static function ensureFor(int $storeId): int
    {
        return StoreScheduledJobs::ensure('magento', $storeId, self::JOBS);
    }
}
