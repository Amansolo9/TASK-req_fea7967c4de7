<?php

use Monolog\Handler\StreamHandler;

return [
    'default' => env('LOG_CHANNEL', 'structured'),
    'channels' => [
        'structured' => [
            'driver' => 'monolog',
            'level' => env('LOG_LEVEL', 'info'),
            'handler' => StreamHandler::class,
            'with' => [
                'stream' => storage_path('logs/meridian.log'),
            ],
            'formatter' => App\Support\StructuredJsonFormatter::class,
            'tap' => [App\Support\InjectRequestIdTap::class],
        ],
        'stack' => [
            'driver' => 'stack',
            'channels' => ['structured'],
        ],
        'null' => ['driver' => 'monolog', 'handler' => Monolog\Handler\NullHandler::class],
    ],
];
