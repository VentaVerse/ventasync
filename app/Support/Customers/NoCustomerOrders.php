<?php

namespace App\Support\Customers;

use App\Support\Customers\Contracts\CustomerOrders;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;

/** The default for an app that has no orders to show on a customer. */
class NoCustomerOrders implements CustomerOrders
{
    public function visibleTo(?Authenticatable $user): bool
    {
        return false;
    }

    public function forCustomer(Model $customer, int $perPage, int $page = 1): LengthAwarePaginator
    {
        return new Paginator([], 0, max(1, $perPage), max(1, $page));
    }
}
