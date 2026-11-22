<?php

namespace Extensions\Magento\Models;

use Illuminate\Database\Eloquent\Model;

class MagentoSyncLog extends Model
{
    use Concerns\BelongsToMagentoStore;

    protected $table = 'ch_magento_sync_logs';

    protected $guarded = ['id'];

    protected $casts = ['details' => 'array', 'started_at' => 'datetime', 'completed_at' => 'datetime'];
}
