<?php
return [
    'enabled'=>env('CRM_EMAIL_ENABLED',false),
    'project'=>env('CRM_EMAIL_PROJECT'),
    'actor'=>env('CRM_EMAIL_ACTOR'),
    'mailbox'=>env('CRM_EMAIL_MAILBOX'),
    'transport'=>env('CRM_EMAIL_TRANSPORT','array'),
    'live_enabled'=>env('CRM_EMAIL_LIVE_ENABLED',false),
    'test_only'=>env('CRM_EMAIL_TEST_ONLY',true),
    'test_recipients'=>env('CRM_EMAIL_TEST_RECIPIENTS','[]'),
    'inbound_secret'=>env('CRM_EMAIL_INBOUND_SECRET'),
];
