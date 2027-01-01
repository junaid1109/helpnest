<?php

return [

    'attachments' => [
        // Any disk from config/filesystems.php. "local" keeps files private on the server.
        'disk' => env('HELPNEST_ATTACHMENTS_DISK', 'local'),

        'max_files' => 5,

        // Per file, in kilobytes.
        'max_size_kb' => (int) env('HELPNEST_ATTACHMENT_MAX_KB', 10240),

        // Extensions checked against the file's real content, not just its name.
        'allowed' => [
            'jpg', 'jpeg', 'png', 'gif', 'webp',
            'pdf', 'txt', 'csv', 'log',
            'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx',
            'zip',
        ],
    ],

    'inbound_email' => [
        // Shared secret the email provider signs each webhook with (HMAC-SHA256 of the raw body).
        // Leave empty to turn the webhook off.
        'secret' => env('HELPNEST_INBOUND_SECRET'),

        // Customers write to {workspace-slug}@this-domain, or any+{workspace-slug}@this-domain.
        'domain' => env('HELPNEST_INBOUND_DOMAIN', 'inbound.helpnest.test'),

        // Longest email body kept, in characters. Anything past it is cut.
        'max_body' => 20000,
    ],

];
