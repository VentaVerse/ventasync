<?php

namespace Extensions\Magento\Controllers;

class MagentoCategoryController extends \App\Http\Controllers\Channels\CategoryController
{
    protected function channel(): string
    {
        return 'magento';
    }

    protected function categoryModel(): string
    {
        return \Extensions\Magento\Models\MagentoCategory::class;
    }

    protected function idColumn(): string
    {
        return 'magento_category_id';
    }

    protected function listingLists(): \App\Channels\Contracts\ListingLists
    {
        return app(\Extensions\Magento\Services\Magento\MagentoListingLists::class);
    }
}
