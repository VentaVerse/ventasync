<?php

namespace Extensions\TikTok\Controllers;

class TikTokProductGroupController extends \App\Http\Controllers\Channels\ProductGroupController
{
    protected function channel(): string
    {
        return 'tiktok';
    }

    protected function groupModel(): string
    {
        return \Extensions\TikTok\Models\TikTokProductGroup::class;
    }

    protected function membership(): array
    {
        return ['ch_tiktok_product_group_products', 'tiktok_product_group_id'];
    }
}
