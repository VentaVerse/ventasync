<?php

namespace Extensions\Magento\Controllers;

use Extensions\Magento\Models\MagentoProductGroup;

class MagentoProductGroupController extends \App\Http\Controllers\Channels\ProductGroupController
{
    protected function channel(): string
    {
        return 'magento';
    }

    protected function groupModel(): string
    {
        return \Extensions\Magento\Models\MagentoProductGroup::class;
    }

    protected function membership(): array
    {
        return ['ch_magento_product_group_products', 'magento_product_group_id'];
    }
}
