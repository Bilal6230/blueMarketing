<?php

// Server-only configuration. Secrets must not be committed or exposed to browsers.
return [
    'enabled' => env('CRM_CAPTURE_ENABLED', false),
    'connectors' => json_decode((string) env('CRM_CAPTURE_CONNECTORS', '{}'), true) ?: [],
    'meta_app_secret' => env('CRM_META_APP_SECRET'),
    'meta_verify_token' => env('CRM_META_VERIFY_TOKEN'),
    'meta_graph_version' => env('CRM_META_GRAPH_VERSION'),
];
