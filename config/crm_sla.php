<?php

return [
    // Opt in by project. No retroactive timers are created.
    'enabled' => env('CRM_SLA_ENABLED', false),
    'projects' => [
        3 => [
            'timezone' => 'Asia/Karachi',
            'days' => [1, 2, 3, 4, 5, 6, 7],
            'opens' => '00:00',
            'closes' => '23:59',
            'response_minutes' => 5,
            'warning_minutes' => 2,
            'holidays' => [],
            'leave' => [],
        ],
    ],
];
