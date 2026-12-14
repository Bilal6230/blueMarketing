<?php

return [
    // Opt in by project. No retroactive timers are created.
    'enabled' => env('CRM_SLA_ENABLED', false),
    'projects' => [
        // Example only: replace 123 with a verified staging project ID.
        // 123 => [
        //     'timezone' => 'Asia/Karachi',
        //     'days' => [1,2,3,4,5,6], // ISO weekdays, Monday = 1
        //     'opens' => '09:00', 'closes' => '17:00',
        //     'response_minutes' => 60, 'warning_minutes' => 15,
        //     'holidays' => ['2026-12-25'],
        //     'leave' => [456 => ['2026-12-24']], // employee ID => local full-day exceptions
        // ],
    ],
];
