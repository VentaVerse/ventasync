<?php

return [

    'sections' => [
        'dashboard' => ['label' => 'Dashboard', 'solo' => true, 'priority' => 10],
        'sales' => ['label' => 'Sales', 'priority' => 20],
        'fulfillment' => ['label' => 'Fulfillment', 'solo' => true, 'priority' => 30],
        'channels' => ['label' => 'Channels', 'priority' => 40],
        'catalog' => ['label' => 'Master Catalog', 'priority' => 50],
        'customers' => ['label' => 'Customers', 'priority' => 60],
        'settings' => ['label' => 'Settings', 'priority' => 1000],
    ],

    'pages' => [
        'dashboard' => ['section' => 'dashboard', 'label' => 'Dashboard', 'tiers' => ['view'], 'route' => 'dashboard',
            'controllers' => ['App\Http\Controllers\DashboardController']],

        'sales/order' => ['section' => 'sales', 'label' => 'Orders', 'route' => 'orders.index',
            'controllers' => ['App\Http\Controllers\Sales\OrderController', 'App\Http\Controllers\Sales\OrderInvoiceController']],
        'sales/order_payment' => ['section' => 'sales', 'label' => 'Accounts receivable', 'route' => 'orders.payments_report',
            'controllers' => ['App\Http\Controllers\Sales\OrderPaymentController']],

        'customers/customer' => ['section' => 'customers', 'label' => 'Customers', 'route' => 'customers.index',
            'controllers' => ['App\Support\Customers\Http\CustomerPagesController', 'App\Support\Customers\Http\CustomerController', 'App\Support\Customers\Http\CustomerAddressController']],
        'customers/customer_group' => ['section' => 'customers', 'label' => 'Customer groups', 'route' => 'customer-groups.index',
            'controllers' => ['App\Support\Customers\Http\CustomerGroupPagesController', 'App\Support\Customers\Http\CustomerGroupController']],

        'fulfillment' => ['section' => 'fulfillment', 'label' => 'Fulfillment', 'route' => 'channels.fulfillment',
            'routes' => ['channels.fulfillment'],
            'controllers' => ['App\Http\Controllers\Fulfillment\\']],

        'channels/settings' => ['section' => 'channels', 'label' => 'Channel settings', 'route' => 'channels.settings',
            'controllers' => ['App\Http\Controllers\Channels\ChannelSettingsController']],

        'catalog/product' => ['section' => 'catalog', 'label' => 'Products', 'route' => 'products.index',
            'controllers' => [
                'App\Http\Controllers\Catalog\ProductController',
                'App\Http\Controllers\Catalog\ProductVariationController',
                'App\Http\Controllers\Catalog\ProductVideoController',
                'App\Http\Controllers\Api\CatalogController',
            ]],
        'catalog/category' => ['section' => 'catalog', 'label' => 'Categories', 'route' => 'categories.index',
            'controllers' => ['App\Http\Controllers\Catalog\CategoryController']],
        'catalog/brand' => ['section' => 'catalog', 'label' => 'Brands', 'route' => 'brands.index',
            'controllers' => ['App\Http\Controllers\Catalog\BrandController']],
        'catalog/media' => ['section' => 'catalog', 'label' => 'Media library', 'route' => 'media.index',
            'controllers' => ['App\Support\Media\\']],

        'settings/general' => ['section' => 'settings', 'group' => 'Store', 'label' => 'General', 'route' => 'settings.general',
            'routes' => ['settings.general', 'settings.edit']],
        'settings/branding' => ['section' => 'settings', 'group' => 'Store', 'label' => 'Branding', 'route' => 'settings.website',
            'routes' => ['settings.website']],
        'settings/email' => ['section' => 'settings', 'group' => 'Store', 'label' => 'Email', 'route' => 'settings.mail',
            'routes' => ['settings.mail', 'settings.mail.test']],
        'settings/currency' => ['section' => 'settings', 'group' => 'Store', 'label' => 'Currencies', 'route' => 'currencies.index',
            'controllers' => ['App\Http\Controllers\Settings\CurrencyController']],
        'settings/tax' => ['section' => 'settings', 'group' => 'Store', 'label' => 'Taxes', 'route' => 'taxes.index',
            'controllers' => ['App\Http\Controllers\Settings\TaxController']],
        'settings/order_status' => ['section' => 'settings', 'group' => 'Selling', 'label' => 'Order statuses', 'route' => 'order_statuses.index',
            'controllers' => ['App\Http\Controllers\Settings\OrderStatusController']],
        'settings/fulfillment' => ['section' => 'settings', 'group' => 'Selling', 'label' => 'Fulfillment', 'route' => 'settings.fulfillment',
            'controllers' => ['App\Http\Controllers\Settings\FulfillmentController']],
        'settings/invoice' => ['section' => 'settings', 'group' => 'Selling', 'label' => 'Invoices', 'route' => 'settings.invoices',
            'controllers' => ['App\Http\Controllers\Settings\InvoiceController']],
        'settings/user' => ['section' => 'settings', 'group' => 'Access', 'label' => 'Users', 'route' => 'users.index',
            'controllers' => ['App\Http\Controllers\Settings\UserController']],
        'account/password' => ['section' => 'settings', 'group' => 'Access', 'label' => 'Change own password', 'route' => 'password.update'],
        'settings/user_group' => ['section' => 'settings', 'group' => 'Access', 'label' => 'User groups', 'route' => 'user_groups.index',
            'controllers' => ['App\Http\Controllers\Settings\UserGroupController']],
        'settings/api_client' => ['section' => 'settings', 'group' => 'Access', 'label' => 'API applications', 'route' => 'api_clients.index',
            'controllers' => ['App\Http\Controllers\Settings\ApiClientController']],
        'settings/scheduled_task' => ['section' => 'settings', 'group' => 'System', 'label' => 'Scheduled tasks', 'route' => 'settings.scheduled_tasks',
            'routes' => ['settings.scheduled_tasks', 'settings.scheduled_tasks.old_url']],
        'settings/error_log' => ['section' => 'settings', 'group' => 'System', 'label' => 'Error log', 'route' => 'error_log.index',
            'controllers' => ['App\Http\Controllers\Settings\ErrorLogController']],
        'settings/extension' => ['section' => 'settings', 'group' => 'System', 'label' => 'Extensions', 'route' => 'extensions.index',
            'controllers' => ['App\Http\Controllers\Settings\ExtensionController']],
    ],

    'channels' => [
        'section' => 'channels',
        'order' => ['lazada', 'shopee', 'tiktok', 'ventacart', 'opencart', 'pedallion', 'magento', 'woocommerce', 'shopify'],
    ],

    'settings_fields' => [
        'settings/general' => ['company_name', 'company_email', 'telephone', 'address_line1', 'address_line2', 'city', 'state', 'postal_code', 'country',
            'timezone', 'activity_log_retention_days'],
        'settings/branding' => ['logo', 'favicon', 'remove',
            'image_thumb_size', 'image_preview_size', 'image_push_size', 'logo_nav_h', 'logo_login_h'],
        'settings/email' => ['mail_mailer', 'mail_host', 'mail_port', 'mail_username', 'mail_password', 'mail_encryption',
            'from_email', 'mail_from_address', 'mail_from_name', 'clear_mail_password'],
    ],

    'legacy' => [
        'settings/setting' => 'settings/general',
        'settings/settings_hub' => 'settings/general',
        'catalog/product_image' => 'catalog/media',
        'catalog/product_variation' => 'catalog/product',
        'catalog/product_video' => 'catalog/product',
    ],
];
