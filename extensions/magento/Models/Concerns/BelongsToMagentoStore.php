<?php

namespace Extensions\Magento\Models\Concerns;

use Extensions\Magento\Models\MagentoStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToMagentoStore
{
    public static function bootBelongsToMagentoStore(): void
    {
        static::creating(function ($model) {
            $model->store_id ??= MagentoStore::defaultStore()?->id;
        });

        static::addGlobalScope('magentoStore', function (Builder $query) {
            if (app()->bound('magento.route-store')) {
                $query->where($query->qualifyColumn('store_id'), app('magento.route-store')->id);
            }
        });
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(MagentoStore::class, 'store_id');
    }

    public function scopeForStore(Builder $query, MagentoStore|int|null $store): Builder
    {
        $id = $store instanceof MagentoStore ? $store->id : $store;

        return $id === null ? $query : $query->where($query->qualifyColumn('store_id'), $id);
    }
}
