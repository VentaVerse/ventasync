<?php

namespace Extensions\OpenCart\Services\OpenCart;

use App\Channels\Contracts\ListingLists;
use App\Channels\Listings\ListingStore;
use Extensions\OpenCart\Models\OpenCartStore;

final class OpenCartListingLists implements ListingLists
{
    public function names(): array
    {
        return ['categories'];
    }

    public function refresh(string $list): array
    {
        $store = OpenCartStore::query()->find(ListingStore::id('opencart'));
        if (! $store) {
            return ['ok' => false, 'count' => 0, 'message' => 'This store is not connected to OpenCart.'];
        }

        return app(OpenCartStoreSetup::class)->categories($store);
    }
}
