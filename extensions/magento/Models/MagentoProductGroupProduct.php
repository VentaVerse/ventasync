<?php

namespace Extensions\Magento\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MagentoProductGroupProduct extends Model
{
    protected $table = 'ch_magento_product_group_products';

    protected $fillable = ['magento_product_group_id', 'product_id', 'magento_product_id', 'sync_status', 'last_pushed_at', 'last_confirmed_at', 'push_error'];

    protected $casts = ['last_pushed_at' => 'datetime', 'last_confirmed_at' => 'datetime'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(MagentoProductGroup::class, 'magento_product_group_id');
    }
}
