<?php

return [

    'products' => [
        'label'       => 'Products',
        'actions'     => ['read', 'write'],
        'mcp_write' => true,
    ],

    'orders' => [
        'label'       => 'Orders',
        'actions'     => ['read', 'write'],
        'mcp_write' => true,
        'write_label' => 'Customer payments',
    ],

    'inventory' => [
        'label'       => 'Stock',
        'actions'     => ['read', 'write'],
        'mcp_write' => true,
    ],

];
