<?php

return [
    'enabled' => env('MOBILE_PUSH_ENABLED', false),
    // Absolute private file path outside the web root, never credentials in config/cache.
    'service_account_file' => env('MOBILE_PUSH_SERVICE_ACCOUNT_FILE'),
];
