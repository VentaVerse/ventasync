<?php

namespace Extensions\OpenCart\Controllers;

use App\Http\Controllers\Channels\NewListingDefaultsController;
use Extensions\OpenCart\Models\OpenCartStore;

class OpenCartNewListingsController extends NewListingDefaultsController
{
    protected function channel(): string
    {
        return 'opencart';
    }

    protected function storeModel(): string
    {
        return OpenCartStore::class;
    }

    protected function settingsRoute(): string
    {
        return 'ext.opencart.settings.show';
    }
}
