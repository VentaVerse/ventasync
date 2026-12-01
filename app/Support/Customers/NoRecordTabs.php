<?php

namespace App\Support\Customers;

use App\Support\Customers\Contracts\CustomerRecordTabs;
use Illuminate\Database\Eloquent\Model;

/** An app with no tabs of its own on the customer page. */
class NoRecordTabs implements CustomerRecordTabs
{
    public function tabs(Model $customer, bool $mayEdit): array
    {
        return [];
    }
}
