<?php

namespace Extensions\Magento\Models;

use Illuminate\Database\Eloquent\Model;

class MagentoOrderStatusMap extends Model
{
    use Concerns\BelongsToMagentoStore;

    protected $table = 'ch_magento_order_status_map';

    protected $fillable = ['store_id', 'magento_status', 'order_status_id'];

    public const STATUSES = ['pending', 'pending_payment', 'processing', 'holded', 'complete', 'closed', 'canceled', 'fraud', 'payment_review'];
}
