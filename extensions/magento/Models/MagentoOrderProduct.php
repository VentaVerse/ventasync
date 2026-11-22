<?php

namespace Extensions\Magento\Models;

use Illuminate\Database\Eloquent\Model;

class MagentoOrderProduct extends Model
{
    protected $table = 'ch_magento_order_products';

    protected $guarded = ['id'];

    protected $casts = ['meta' => 'array'];
}
