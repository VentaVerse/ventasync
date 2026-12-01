<?php

namespace App\Support\Customers;

use App\Support\Customers\Contracts\CustomerAppFields;
use Illuminate\Database\Eloquent\Model;

/** The default for an app with no customer or address fields of its own. */
class NoAppFields implements CustomerAppFields
{
    public function customerRules(?Model $customer): array
    {
        return [];
    }

    public function fillCustomer(Model $customer, array $values, bool $creating): void {}

    public function addressRules(?Model $address): array
    {
        return [];
    }

    public function fillAddress(Model $address, array $values): void {}
}
