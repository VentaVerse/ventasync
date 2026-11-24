<?php

namespace App\Channels\Listings;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

abstract class LinkTableProductsSource extends ProductsSource
{
    abstract protected function linkTable(): string;

    protected function linkedRows(Builder $links): Builder
    {
        return $links;
    }

    protected function titleColumn(): string
    {
        return 'name';
    }

    protected function links(): Builder
    {
        return DB::table($this->linkTable())->where('store_id', $this->storeId);
    }

    protected function scope(Builder $query): Builder
    {
        return $query->whereIn('p.product_id', $this->listings()->select('product_id')->union($this->links()->select('product_id')));
    }

    public function linked(Builder $query): Builder
    {
        return $query->whereIn('p.product_id', $this->linkedRows($this->links())->select('product_id'));
    }

    public function notLinked(Builder $query): Builder
    {
        return $query->whereNotIn('p.product_id', $this->linkedRows($this->links())->select('product_id'));
    }
}
