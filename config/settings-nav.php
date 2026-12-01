<?php

/*
 * The Settings list: the left side of every settings page, its search, and the trail of a
 * settings page. Each item: key (unique), label (the pane's title, word for word), line (one
 * sentence on what it holds), icon, route (its page; it shows only to someone that route
 * allows) and keywords (further words the search matches).
 */
return [
    [
        'label' => 'Store',
        'items' => [
            ['key' => 'general', 'label' => 'General', 'line' => 'Company name, address, time zone and activity history.', 'icon' => 'building', 'route' => 'settings.general',
                'keywords' => ['company', 'name', 'address', 'contact', 'phone', 'time zone', 'timezone', 'retention', 'activity']],
            ['key' => 'website', 'label' => 'Branding', 'line' => 'Logo, browser icon and picture sizes.', 'icon' => 'palette', 'route' => 'settings.website',
                'keywords' => ['brand', 'logo', 'favicon', 'icon', 'picture', 'image', 'thumbnail', 'size']],
            ['key' => 'mail', 'label' => 'Email', 'line' => 'The mail server and who mail comes from.', 'icon' => 'mail', 'route' => 'settings.mail',
                'keywords' => ['mail', 'smtp', 'sendmail', 'sender', 'from address', 'host', 'port', 'encryption', 'test']],
            ['key' => 'currencies', 'label' => 'Currencies', 'line' => 'The default currency and exchange rates.', 'icon' => 'coins', 'route' => 'currencies.index',
                'keywords' => ['currency', 'exchange rate', 'peso', 'usd', 'forex', 'money']],
            ['key' => 'taxes', 'label' => 'Taxes', 'line' => 'TIN, registration and tax rates.', 'icon' => 'percent', 'route' => 'taxes.index',
                'keywords' => ['tax', 'vat', 'tin', 'bir', 'rate', 'registration']],
        ],
    ],
    [
        'label' => 'Selling',
        'items' => [
            ['key' => 'order_statuses', 'label' => 'Order statuses', 'line' => 'The statuses an order moves through.', 'icon' => 'steps', 'route' => 'order_statuses.index',
                'keywords' => ['status', 'pending', 'shipped', 'canceled', 'workflow']],
            ['key' => 'fulfillment', 'label' => 'Fulfillment', 'line' => 'How orders are packed before booking.', 'icon' => 'box', 'route' => 'settings.fulfillment',
                'keywords' => ['packing', 'pack', 'count', 'booking', 'ship', 'packer']],
            ['key' => 'invoices', 'label' => 'Invoices', 'line' => 'Invoice numbers and the PDF.', 'icon' => 'receipt', 'route' => 'settings.invoices',
                'keywords' => ['invoice', 'pdf', 'number', 'prefix', 'logo']],
        ],
    ],
    [
        'label' => 'Access',
        'items' => [
            ['key' => 'users', 'label' => 'Users', 'line' => 'People who can sign in.', 'icon' => 'users', 'route' => 'users.index',
                'keywords' => ['staff', 'account', 'login', 'password']],
            ['key' => 'user_groups', 'label' => 'User groups', 'line' => 'What each group may see and change.', 'icon' => 'shield', 'route' => 'user_groups.index',
                'keywords' => ['role', 'permission', 'access', 'group']],
            ['key' => 'api_clients', 'label' => 'API applications', 'line' => 'Keys for other software to read or change your data.', 'icon' => 'key', 'route' => 'api_clients.index',
                'keywords' => ['api', 'token', 'mcp', 'assistant', 'claude', 'integration', 'scope']],
        ],
    ],
    [
        'label' => 'System',
        'items' => [
            ['key' => 'extensions', 'label' => 'Extensions', 'line' => 'Install, enable and remove add-ons.', 'icon' => 'puzzle', 'route' => 'extensions.index',
                'keywords' => ['module', 'plugin', 'addon', 'install', 'channel']],
            ['key' => 'scheduled_tasks', 'label' => 'Scheduled tasks', 'line' => 'The cron line and the tasks it starts.', 'icon' => 'clock', 'route' => 'settings.scheduled_tasks',
                'keywords' => ['cron', 'schedule', 'task', 'job', 'automation', 'maintenance']],
            ['key' => 'logs', 'label' => 'Logs', 'line' => 'Errors, activity history and each store\'s API log.', 'icon' => 'history', 'route' => 'error_log.index',
                'keywords' => ['log', 'error', 'exception', 'warning', 'activity', 'audit', 'api log', 'sync log']],
        ],
    ],
];
