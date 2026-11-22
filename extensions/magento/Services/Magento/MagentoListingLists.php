<?php

namespace Extensions\Magento\Services\Magento;

use App\Channels\Contracts\ListingLists;

final class MagentoListingLists implements ListingLists
{
    public function names(): array
    {
        return ['categories'];
    }

    public function refresh(string $list): array
    {
        $store = app('magento.route-store');
        if (! $store->isConnected()) {
            return ['ok' => false, 'count' => 0, 'message' => 'This store is not connected to Magento.'];
        }

        return app(MagentoStoreSetup::class)->categories($store);
    }
}
