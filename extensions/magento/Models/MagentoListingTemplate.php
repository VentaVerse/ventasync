<?php

namespace Extensions\Magento\Models;

use Illuminate\Database\Eloquent\Model;

class MagentoListingTemplate extends Model
{
    use Concerns\BelongsToMagentoStore;

    protected $table = 'ch_magento_listing_templates';

    protected $fillable = ['store_id', 'name', 'magento_category_id', 'markup_percent', 'markup_fixed', 'watermark_template_id'];
}
