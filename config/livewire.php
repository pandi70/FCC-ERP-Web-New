<?php

// Only what differs from Livewire's defaults (merged with the package config).
return [
    'temporary_file_upload' => [
        // BOM master exports can be large; PHP's upload_max_filesize / post_max_size still apply.
        'rules' => ['required', 'file', 'max:51200'],
        'max_upload_time' => 10,
    ],
];
