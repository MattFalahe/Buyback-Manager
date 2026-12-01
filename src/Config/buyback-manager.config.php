<?php

/**
 * Buyback Manager package config.
 *
 * Almost everything is set per corporation on the Settings page and kept in
 * buyback_manager_settings. Schedules live in ScheduleSeeder, and the plugin
 * version comes from Composer, so neither is repeated here.
 */
return [
    'public' => [
        // Filesystem disk for the public page's uploaded background and
        // logo. They are streamed back through a controller route, not
        // Storage::url(), so they work without `php artisan storage:link`
        // and are served from SeAT's own origin, which keeps the CSP happy.
        // Point this at a shared or S3 disk if you run several app servers.
        'upload_disk' => 'public',
    ],
];
