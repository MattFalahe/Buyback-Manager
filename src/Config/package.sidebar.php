<?php

return [
    // Every page needs one of the three permissions, so the root asks for any
    // of them and the menu stays out of sight for an account with none.
    'buyback-manager' => [
        'name' => 'Buyback Manager',
        'icon' => 'fas fa-exchange-alt',
        'route_segment' => 'buyback-manager',
        'permission' => ['buyback-manager.view', 'buyback-manager.settings', 'buyback-manager.admin'],
        'entries' => [
            [
                'name' => 'Appraisal',
                'icon' => 'fas fa-calculator',
                'route' => 'buyback.appraisal.index',
                'permission' => ['buyback-manager.view', 'buyback-manager.settings', 'buyback-manager.admin'],
            ],
            [
                'name' => 'My Appraisals',
                'icon' => 'fas fa-tag',
                'route' => 'buyback-manager.appraisals.index',
                'permission' => ['buyback-manager.view', 'buyback-manager.settings', 'buyback-manager.admin'],
            ],
            [
                'name' => 'My Buybacks',
                'icon' => 'fas fa-hand-holding-usd',
                'route' => 'buyback-manager.my-buybacks.index',
                'permission' => ['buyback-manager.view', 'buyback-manager.settings', 'buyback-manager.admin'],
            ],
            [
                'name' => 'Contracts',
                'icon' => 'fas fa-file-contract',
                'route' => 'buyback-manager.contracts.index',
                'permission' => ['buyback-manager.view', 'buyback-manager.settings', 'buyback-manager.admin'],
            ],
            [
                'name' => 'Statistics',
                'icon' => 'fas fa-chart-line',
                'route' => 'buyback-manager.statistics.index',
                'permission' => ['buyback-manager.view', 'buyback-manager.settings', 'buyback-manager.admin'],
            ],
            [
                'name' => 'Analytics',
                'icon' => 'fas fa-chart-pie',
                'route' => 'buyback-manager.analytics.index',
                'permission' => ['buyback-manager.view', 'buyback-manager.settings', 'buyback-manager.admin'],
            ],
            [
                'name' => 'Settings',
                'icon' => 'fas fa-cogs',
                'route' => 'buyback-manager.settings.index',
                'permission' => ['buyback-manager.settings', 'buyback-manager.admin'],
            ],
            [
                'name' => 'Help & Documentation',
                'icon' => 'fas fa-question-circle',
                'route' => 'buyback-manager.help',
                'permission' => ['buyback-manager.view', 'buyback-manager.settings', 'buyback-manager.admin'],
            ],
        ],
    ],
];
