<?php

namespace App\Models;

use App\Models\Catalog\Order;
use App\Support\Customers\Models\Customer as SharedCustomer;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends SharedCustomer
{
    // VentaSync orders carry no customer yet (VENT2-256), so a customer has none.
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'order_id')->whereRaw('1 = 0');
    }
}
