<?php

namespace Extensions\OpenCart\Controllers;

class OpenCartCategoryController extends \App\Http\Controllers\Channels\CategoryController
{
    protected function channel(): string
    {
        return 'opencart';
    }

    protected function categoryModel(): string
    {
        return \Extensions\OpenCart\Models\OpenCartCategory::class;
    }

    protected function idColumn(): string
    {
        return 'opencart_category_id';
    }

    protected function listingLists(): \App\Channels\Contracts\ListingLists
    {
        return app(\Extensions\OpenCart\Services\OpenCart\OpenCartListingLists::class);
    }
}
