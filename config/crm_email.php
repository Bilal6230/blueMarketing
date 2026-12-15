<?php
return [
    'enabled'=>env('CRM_EMAIL_ENABLED',false),
    'project'=>env('CRM_EMAIL_PROJECT'),
    'actor'=>env('CRM_EMAIL_ACTOR'),
    'mailbox'=>env('CRM_EMAIL_MAILBOX'),
    'inbound_secret'=>env('CRM_EMAIL_INBOUND_SECRET'),
];
