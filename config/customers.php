<?php

/*
|--------------------------------------------------------------------------
| Customers and customer groups
|--------------------------------------------------------------------------
|
| The shape is shared between the apps that carry the customers module; the
| values are each app's own. The shared code reaches every model through
| models.* and authorizes with the Gate abilities customers.view,
| customers.edit, customer-groups.view and customer-groups.edit, which the
| app defines.
|
*/

return [
    // The class for each kind. Each extends the matching base model in
    // App\Support\Customers\Models (order excepted).
    'models' => [
        'customer' => App\Models\Customer::class,
        'customer_address' => App\Models\CustomerAddress::class,
        'customer_group' => App\Models\CustomerGroup::class,
        'order' => App\Models\Catalog\Order::class,
    ],

    'routes' => [
        'enabled' => true,
        // The pages sit under {prefix}/customers: /customers/customers and /customers/groups,
        // the Customers menu section.
        'prefix' => '',
        'middleware' => ['web', 'auth'],
        // Prefixed to every route name.
        'name' => '',
    ],

    // The guard the signed-in admin is read from; null is the default guard.
    'guard' => null,

    // The component the pages extend.
    'layout' => 'blotter.page',

    // The app's own partials, drawn inside the shared pages. Null draws
    // nothing there.
    'views' => [
        // The address page's fields, every one typed.
        'address_fields' => 'customers.address-fields',
        // The TIN, after the shared details.
        'details_extra' => 'customers.details-extra',
        'record_panels' => null,
        'record_actions' => null,
    ],

    'per_page' => [
        'customers' => 20,
        'groups' => 25,
    ],
];
