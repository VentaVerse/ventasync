<?php

/*
 * The Settings list: the left side of every settings page, its search, and the trail of a
 * settings page. Each item: key (unique), label (the pane's title, word for word), icon, route
 * (its page; it shows only to someone that route allows) and keywords (further words the search
 * matches).
 */
return [
    [
        'label' => 'Store',
        'items' => [
            ['key' => 'general', 'label' => 'General', 'icon' => 'building', 'route' => 'settings.general',
                'keywords' => ['company', 'name', 'address', 'contact', 'phone', 'time zone', 'timezone', 'retention', 'activity']],
            ['key' => 'website', 'label' => 'Branding', 'icon' => 'palette', 'route' => 'settings.website',
                'keywords' => ['brand', 'logo', 'favicon', 'icon', 'picture', 'image', 'thumbnail', 'size']],
            ['key' => 'mail', 'label' => 'Email', 'icon' => 'mail', 'route' => 'settings.mail',
                'keywords' => ['mail', 'smtp', 'sendmail', 'sender', 'from address', 'host', 'port', 'encryption', 'test']],
            ['key' => 'currencies', 'label' => 'Currencies', 'icon' => 'coins', 'route' => 'currencies.index',
                'keywords' => ['currency', 'exchange rate', 'peso', 'usd', 'forex', 'money']],
            ['key' => 'taxes', 'label' => 'Taxes', 'icon' => 'percent', 'route' => 'taxes.index',
                'keywords' => ['tax', 'vat', 'tin', 'bir', 'rate', 'registration']],
        ],
    ],
    [
        'label' => 'Selling',
        'items' => [
            ['key' => 'order_statuses', 'label' => 'Order statuses', 'icon' => 'steps', 'route' => 'order_statuses.index',
                'keywords' => ['status', 'pending', 'shipped', 'canceled', 'workflow']],
            ['key' => 'fulfillment', 'label' => 'Fulfillment', 'icon' => 'box', 'route' => 'settings.fulfillment',
                'keywords' => ['packing', 'pack', 'count', 'booking', 'ship', 'packer']],
            ['key' => 'invoices', 'label' => 'Invoices', 'icon' => 'receipt', 'route' => 'settings.invoices',
                'keywords' => ['invoice', 'pdf', 'number', 'prefix', 'logo']],
        ],
    ],
    [
        'label' => 'Access',
        'items' => [
            ['key' => 'users', 'label' => 'Users', 'icon' => 'users', 'route' => 'users.index',
                'keywords' => ['staff', 'account', 'login', 'password']],
            ['key' => 'user_groups', 'label' => 'User groups', 'icon' => 'shield', 'route' => 'user_groups.index',
                'keywords' => ['role', 'permission', 'access', 'group']],
            ['key' => 'api_clients', 'label' => 'API applications', 'icon' => 'key', 'route' => 'api_clients.index',
                'keywords' => ['api', 'token', 'mcp', 'assistant', 'claude', 'integration', 'scope']],
        ],
    ],
    [
        'label' => 'System',
        'items' => [
            ['key' => 'extensions', 'label' => 'Extensions', 'icon' => 'puzzle', 'route' => 'extensions.index',
                'keywords' => ['module', 'plugin', 'addon', 'install', 'channel']],
            ['key' => 'scheduled_tasks', 'label' => 'Scheduled tasks', 'icon' => 'clock', 'route' => 'settings.scheduled_tasks',
                'keywords' => ['cron', 'schedule', 'task', 'job', 'automation', 'maintenance']],
            ['key' => 'logs', 'label' => 'Error log', 'icon' => 'history', 'route' => 'error_log.index',
                'keywords' => ['log', 'error', 'error log', 'exception', 'warning', 'notice', 'deprecation', 'php']],
        ],
    ],
];
