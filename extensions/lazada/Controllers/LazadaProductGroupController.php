<?php

namespace Extensions\Lazada\Controllers;

class LazadaProductGroupController extends \App\Http\Controllers\Channels\ProductGroupController
{
    protected function channel(): string
    {
        return 'lazada';
    }

    protected function groupModel(): string
    {
        return \Extensions\Lazada\Models\LazadaProductGroup::class;
    }

    protected function membership(): array
    {
        return ['ch_lazada_product_group_products', 'lazada_product_group_id'];
    }
}
