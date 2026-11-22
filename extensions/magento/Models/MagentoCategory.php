<?php

namespace Extensions\Magento\Models;

use Illuminate\Database\Eloquent\Model;

class MagentoCategory extends Model
{
    use Concerns\BelongsToMagentoStore;

    protected $table = 'ch_magento_categories';

    protected $fillable = ['store_id', 'magento_category_id', 'parent_id', 'name', 'slug', 'count', 'synced_at'];

    protected $casts = ['synced_at' => 'datetime'];
}
