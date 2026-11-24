<?php

namespace Extensions\Shopee\Controllers;

use App\Http\Controllers\Channels\NewListingDefaultsController;
use Extensions\Shopee\Models\ShopeeStore;

class ShopeeNewListingsController extends NewListingDefaultsController
{
    protected function channel(): string
    {
        return 'shopee';
    }

    protected function storeModel(): string
    {
        return ShopeeStore::class;
    }

    protected function settingsRoute(): string
    {
        return 'ext.shopee.settings.show';
    }
}
