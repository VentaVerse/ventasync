<?php

namespace Extensions\Magento\Controllers;

use App\Http\Controllers\Channels\NewListingDefaultsController;
use Extensions\Magento\Models\MagentoStore;

class MagentoNewListingsController extends NewListingDefaultsController
{
    protected function channel(): string
    {
        return 'magento';
    }

    protected function storeModel(): string
    {
        return MagentoStore::class;
    }

    protected function settingsRoute(): string
    {
        return 'ext.magento.settings.show';
    }
}
