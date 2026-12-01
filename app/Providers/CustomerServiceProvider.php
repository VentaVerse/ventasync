<?php

namespace App\Providers;

use App\Models\User;
use App\Support\CustomerAdapters\CustomerActivity;
use App\Support\CustomerAdapters\CustomerTinFields;
use App\Support\Customers\Contracts\CustomerAppFields;
use App\Support\Customers\Contracts\CustomerRecordTabs;
use App\Support\Customers\CustomerGroupUsage;
use App\Support\Customers\Events\CustomerSaved;
use App\Support\Customers\Usage\ColumnUsage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * VentaSync's side of the shared customers module (App\Support\Customers): the TIN field, the
 * Customers and Customer groups pages behind the four abilities, and the four shared kinds of
 * group use. Only customers count today: VentaSync has no group discounts or visibility tables
 * and its orders carry no group, so those sources count nothing until the columns exist. Orders
 * carry no customer yet (VENT2-256), so the shared default shows none on a customer. The
 * customer page adds an Activity tab, and every customer and address save is logged for it.
 */
class CustomerServiceProvider extends ServiceProvider
{
    public const ABILITIES = [
        'customers.view' => 'view_customers/customer',
        'customers.edit' => 'manage_customers/customer',
        'customer-groups.view' => 'view_customers/customer_group',
        'customer-groups.edit' => 'manage_customers/customer_group',
    ];

    public function register(): void
    {
        $this->app->bind(CustomerAppFields::class, CustomerTinFields::class);
        $this->app->bind(CustomerRecordTabs::class, CustomerActivity::class);

        $this->app->extend(CustomerGroupUsage::class, fn (CustomerGroupUsage $usage): CustomerGroupUsage => $usage
            ->register(ColumnUsage::table('discounts', 'discount', 'discounts', 'product_discounts'))
            ->register(ColumnUsage::table('visibility', 'product limited to it', 'products limited to it', 'customer_group_product'))
            ->register(ColumnUsage::model('customers', 'customer', 'customers', 'customer'))
            ->register(ColumnUsage::model('orders', 'order', 'orders', 'order')));
    }

    public function boot(): void
    {
        Event::listen(CustomerSaved::class, [CustomerActivity::class, 'record']);

        foreach (self::ABILITIES as $ability => $key) {
            Gate::define($ability, fn ($user): bool => $user instanceof User && $user->hasPermission($key));
        }
    }
}
