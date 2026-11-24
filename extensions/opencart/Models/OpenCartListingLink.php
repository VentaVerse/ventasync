<?php

namespace Extensions\OpenCart\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class OpenCartListingLink extends Model
{
    protected $table = 'ch_opencart_listing_links';

    protected $fillable = [
        'store_id',
        'opencart_product_id',
        'product_id',
        'sku',
        'unlinked_at',
    ];

    protected $casts = [
        'unlinked_at' => 'datetime',
    ];

    public function store()
    {
        return $this->belongsTo(OpenCartStore::class, 'store_id');
    }

    public function scopeLinked(Builder $query): Builder
    {
        return $query->whereNull($query->qualifyColumn('unlinked_at'));
    }
}
