<?php

return [
    'default' => env('FILESYSTEM_DISK', 'local'),
    'disks' => [
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app'),
            'throw' => false,
        ],
        'covers' => [
            'driver' => 'local',
            'root' => storage_path('app/covers'),
            'throw' => true,
        ],
        'exports' => [
            'driver' => 'local',
            'root' => storage_path('app/exports'),
            'throw' => true,
        ],
    ],
    'links' => [],
];
