<?php

// "public_files" holds website photos and videos. "private_files" holds agreements, KYC and other
// documents, which are only ever served through an authorised controller.
$cloud = env('FILES_DRIVER', 'local') === 's3';

$s3 = [
    'driver' => 's3',
    'key' => env('AWS_ACCESS_KEY_ID'),
    'secret' => env('AWS_SECRET_ACCESS_KEY'),
    'region' => env('AWS_DEFAULT_REGION'),
    'bucket' => env('AWS_BUCKET'),
    'endpoint' => env('AWS_ENDPOINT'),
    'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
    'throw' => true,
];

return [
    'default' => 'private_files',

    'disks' => [
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'throw' => true,
        ],

        'public_files' => $cloud ? $s3 + ['root' => 'public', 'url' => env('AWS_URL')] : [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'throw' => true,
        ],

        'private_files' => $cloud ? $s3 + ['root' => 'private'] : [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'throw' => true,
        ],

        'backups' => [
            'driver' => 'local',
            'root' => storage_path('app/backups'),
            'throw' => true,
        ],
    ],

    'links' => [],
];
