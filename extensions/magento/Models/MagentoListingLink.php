<?php

namespace Extensions\Magento\Models;

use Illuminate\Database\Eloquent\Model;

class MagentoListingLink extends Model
{
    use Concerns\BelongsToMagentoStore;

    protected $table = 'ch_magento_listing_links';

    protected $fillable = ['store_id', 'product_id', 'product_variation_value_id', 'magento_product_id', 'magento_variation_id', 'sku'];
}
