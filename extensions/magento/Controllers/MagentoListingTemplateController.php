<?php

namespace Extensions\Magento\Controllers;

use Extensions\Magento\Models\MagentoListingTemplate;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MagentoListingTemplateController extends \App\Http\Controllers\Channels\ListingTemplateController
{
    protected function listingLists(): \App\Channels\Contracts\ListingLists
    {
        return app(\Extensions\Magento\Services\Magento\MagentoListingLists::class);
    }

    protected function channel(): string
    {
        return 'magento';
    }

    protected function model(): string
    {
        return MagentoListingTemplate::class;
    }

    protected function fieldRules(): array
    {
        return ['magento_category_id' => ['nullable', 'integer', Rule::exists('ch_magento_categories', 'magento_category_id')->where('store_id', $this->storeId())]];
    }

    protected function fieldValues(Request $request, array $data): array
    {
        return ['magento_category_id' => $data['magento_category_id'] ?? null];
    }

    protected function applier(): \App\Channels\Listings\Templates\TemplateFields
    {
        return new \Extensions\Magento\Services\Magento\MagentoTemplateFields($this->storeId());
    }

}
