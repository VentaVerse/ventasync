<?php

namespace App\Support\Customers;

use App\Support\Customers\Contracts\CustomerAppFields;
use App\Support\Customers\Contracts\CustomerOrders;
use App\Support\Customers\Contracts\CustomerRecordTabs;
use Illuminate\Support\ServiceProvider;

/**
 * The customers module's bindings, views and routes. The app's own provider registers what is
 * particular to it: the Gate abilities customers.view, customers.edit, customer-groups.view
 * and customer-groups.edit, the usage sources on CustomerGroupUsage, and, when it has them,
 * its own CustomerAppFields and CustomerOrders.
 */
class CustomersServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // An app binds its own fields, orders and tabs before this runs, or after with bind().
        $this->app->bindIf(CustomerAppFields::class, NoAppFields::class);
        $this->app->bindIf(CustomerOrders::class, NoCustomerOrders::class);
        $this->app->bindIf(CustomerRecordTabs::class, NoRecordTabs::class);
        // One registry for the whole app: the app registers its sources on it.
        $this->app->singleton(CustomerGroupUsage::class);
    }

    public function boot(): void
    {
        // The pages' views, read as customers::customers.index and customers::customer-groups.edit.
        $this->loadViewsFrom(resource_path('views/admin/customers'), 'customers');

        // After every provider has booted, so an app that settles its admin prefix while
        // booting can set routes.prefix first.
        $this->app->booted(function (): void {
            $routes = __DIR__.'/Http/routes.php';
            if (config('customers.routes.enabled') && is_file($routes)) {
                $this->loadRoutesFrom($routes);
            }
        });
    }
}
