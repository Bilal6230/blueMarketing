<?php
return [
    // Inbound adapter only: an authenticated integration must have explicit routing.
    'project'=>env('CRM_EMAIL_INBOUND_PROJECT'),
    'actor'=>env('CRM_EMAIL_INBOUND_ACTOR'),
    'inbound_secret'=>env('CRM_EMAIL_INBOUND_SECRET'),
];
