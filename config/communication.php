<?php

return [
    'whatsapp' => [
        'enabled' => env('WHATSAPP_ENABLED', false),
        'mode' => env('WHATSAPP_MODE', 'free'),
        'api_enabled' => env('WHATSAPP_API_ENABLED', false),
        'default_country_code' => env('WHATSAPP_DEFAULT_COUNTRY_CODE', '+92'),
        // Only non-secret, allowlisted options may appear in these project overrides.
        'project_overrides' => env('WHATSAPP_PROJECT_OVERRIDES', '{}'),
        // Explicit one-time schedules for already issued notices. No automatic financial issuance.
        'scheduler_enabled' => env('WHATSAPP_SCHEDULER_ENABLED', false),
        'schedules' => env('WHATSAPP_SCHEDULES', '[]'),
        'api_delivery_enabled' => env('WHATSAPP_API_DELIVERY_ENABLED', false),
        'webhook_enabled' => env('WHATSAPP_WEBHOOK_ENABLED', false),
        'crm_media_enabled' => env('CRM_WHATSAPP_MEDIA_ENABLED', false),
        'crm_off_hours_enabled' => env('CRM_WHATSAPP_OFF_HOURS_ENABLED', false),
        'crm_off_hours_template_approved' => env('CRM_WHATSAPP_OFF_HOURS_TEMPLATE_APPROVED', false),
        'crm_inbox_enabled' => env('CRM_WHATSAPP_INBOX_ENABLED', false),
        'crm_inbox_project' => env('CRM_WHATSAPP_INBOX_PROJECT'),
        'crm_inbox_actor' => env('CRM_WHATSAPP_INBOX_ACTOR'),
        'crm_sandbox_enabled' => env('CRM_WHATSAPP_SANDBOX_ENABLED', false),
        'crm_template_approved' => env('CRM_WHATSAPP_TEMPLATE_APPROVED', false),
        'api_document_template_approved' => env('WHATSAPP_API_DOCUMENT_TEMPLATE_APPROVED', false),
        'sandbox_recipients' => env('WHATSAPP_SANDBOX_RECIPIENTS', '[]'),
        'api' => [
            'business_account_id' => env('WHATSAPP_BUSINESS_ACCOUNT_ID'),
            'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
            'graph_version' => env('WHATSAPP_GRAPH_VERSION'),
            'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
            'app_secret' => env('WHATSAPP_APP_SECRET'),
            'webhook_verify_token' => env('WHATSAPP_WEBHOOK_VERIFY_TOKEN'),
        ],
    ],
];
