<?php

namespace App\Channels\Listings;

use App\Channels\Listings\Bulk\ListingFields;

interface ProvidesListingFields
{
    public static function listingFields(int $storeId): ListingFields;

    public static function storeModel(): string;
}
