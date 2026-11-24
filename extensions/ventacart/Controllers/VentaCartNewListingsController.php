<?php

namespace Extensions\VentaCart\Controllers;

use App\Http\Controllers\Channels\NewListingDefaultsController;
use Extensions\VentaCart\Models\VentaCartStore;

class VentaCartNewListingsController extends NewListingDefaultsController
{
    protected function channel(): string
    {
        return 'ventacart';
    }

    protected function storeModel(): string
    {
        return VentaCartStore::class;
    }

    protected function settingsRoute(): string
    {
        return 'ext.ventacart.settings.show';
    }
}
