<?php

namespace Extensions\Lazada\Controllers;

use App\Http\Controllers\Channels\NewListingDefaultsController;
use Extensions\Lazada\Models\LazadaStore;

class LazadaNewListingsController extends NewListingDefaultsController
{
    protected function channel(): string
    {
        return 'lazada';
    }

    protected function storeModel(): string
    {
        return LazadaStore::class;
    }

    protected function settingsRoute(): string
    {
        return 'ext.lazada.index';
    }
}
