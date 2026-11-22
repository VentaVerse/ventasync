<?php

namespace Extensions\Magento\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MagentoProductGroup extends Model
{
    use Concerns\BelongsToMagentoStore;

    protected $table = 'ch_magento_product_groups';

    protected $fillable = ['store_id', 'name'];

    public function products(): HasMany
    {
        return $this->hasMany(MagentoProductGroupProduct::class, 'magento_product_group_id');
    }
}
