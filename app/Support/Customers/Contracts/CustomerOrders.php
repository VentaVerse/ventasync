<?php

namespace App\Support\Customers\Contracts;

use App\Support\Customers\CustomerOrderRow;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;

/**
 * The orders of one customer, as the customer pages show them. Each app decides how it finds
 * them and who may see them.
 */
interface CustomerOrders
{
    /** Whether this user may see a customer's orders at all. */
    public function visibleTo(?Authenticatable $user): bool;

    /**
     * One page of the customer's orders, newest first.
     *
     * @return LengthAwarePaginator<int, CustomerOrderRow>
     */
    public function forCustomer(Model $customer, int $perPage, int $page = 1): LengthAwarePaginator;
}
