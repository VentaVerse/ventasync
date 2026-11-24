<?php

namespace Extensions\OpenCart\Models;

use Illuminate\Database\Eloquent\Model;

class OpenCartCategory extends Model
{
    protected $table = 'ch_opencart_categories';

    protected $fillable = [
        'store_id',
        'opencart_category_id',
        'name',
        'parent_id',
        'enabled',
    ];

    protected $casts = [
        'enabled' => 'boolean',
    ];
}
