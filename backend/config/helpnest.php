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

];
