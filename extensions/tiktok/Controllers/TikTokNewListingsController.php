<?php

namespace Extensions\TikTok\Controllers;

use App\Http\Controllers\Channels\NewListingDefaultsController;
use Extensions\TikTok\Models\TikTokStore;

class TikTokNewListingsController extends NewListingDefaultsController
{
    protected function channel(): string
    {
        return 'tiktok';
    }

    protected function storeModel(): string
    {
        return TikTokStore::class;
    }

    protected function settingsRoute(): string
    {
        return 'ext.tiktok.index';
    }
}
