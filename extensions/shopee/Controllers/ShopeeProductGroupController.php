<?php

namespace Extensions\Shopee\Controllers;

class ShopeeProductGroupController extends \App\Http\Controllers\Channels\ProductGroupController
{
    protected function channel(): string
    {
        return 'shopee';
    }

    protected function groupModel(): string
    {
        return \Extensions\Shopee\Models\ShopeeProductGroup::class;
    }

    protected function membership(): array
    {
        return ['ch_shopee_product_group_products', 'shopee_product_group_id'];
    }

    public function __construct(
        private readonly \Extensions\Shopee\Services\Shopee\ShopeeLinkCheck $linkCheck,
    ) {
    }
}
