<?php

return [
    'view' => [
        'label' => 'buyback-manager::permissions.view',
        'description' => 'Appraise items, see your own buybacks in My Buybacks, and read the Help. Named a viewer of a programme under Programme Access, also see that programme\'s contracts, Statistics and Analytics',
    ],
    'settings' => [
        'label' => 'buyback-manager::permissions.settings',
        'description' => 'Run the buyback programmes an admin names you a manager of under Programme Access: their settings, pricing rules, locations, webhooks, contracts and figures. Grants nothing on any other programme',
    ],
    'admin' => [
        'label' => 'buyback-manager::permissions.admin',
        'description' => 'Everything: every corporation\'s buyback programme and contracts, the global webhooks, Programme Access and Diagnostics',
    ],
];
