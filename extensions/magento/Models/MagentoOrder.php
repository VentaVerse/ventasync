<?php

namespace Extensions\Magento\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MagentoOrder extends Model
{
    use Concerns\BelongsToMagentoStore;

    protected $table = 'ch_magento_orders';

    protected $guarded = ['id'];

    protected $casts = ['billing_address' => 'array', 'shipping_address' => 'array', 'shipping_lines' => 'array', 'raw' => 'array', 'order_created_at' => 'datetime', 'order_updated_at' => 'datetime', 'total' => 'decimal:2'];

    public function products(): HasMany
    {
        return $this->hasMany(MagentoOrderProduct::class, 'magento_order_id');
    }
}
