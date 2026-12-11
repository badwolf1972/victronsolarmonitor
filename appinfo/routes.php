<?php

declare(strict_types=1);

return [
    'routes' => [
        ['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],

        ['name' => 'dashboard#index', 'url' => '/api/dashboard', 'verb' => 'GET'],

        ['name' => 'configuration#save', 'url' => '/api/configuration/save', 'verb' => 'POST'],
        ['name' => 'configuration#test', 'url' => '/api/configuration/test', 'verb' => 'POST'],

        ['name' => 'collection#status', 'url' => '/api/collection/status', 'verb' => 'GET'],
        ['name' => 'collection#save', 'url' => '/api/collection/save', 'verb' => 'POST'],

        ['name' => 'historicalConfiguration#index', 'url' => '/api/history/configuration', 'verb' => 'GET'],
        ['name' => 'historicalConfiguration#save', 'url' => '/api/history/configuration', 'verb' => 'POST'],
        ['name' => 'historicalEstimate#index', 'url' => '/api/history/estimate', 'verb' => 'GET'],
        ['name' => 'historicalRead#metrics', 'url' => '/api/history/metrics', 'verb' => 'GET'],
        ['name' => 'historicalRead#series', 'url' => '/api/history/series', 'verb' => 'GET'],

        ['name' => 'discovery#scan', 'url' => '/api/discovery/scan', 'verb' => 'POST'],

        ['name' => 'device#index', 'url' => '/api/devices', 'verb' => 'GET'],
        ['name' => 'device#save', 'url' => '/api/devices', 'verb' => 'POST'],
    ],
];
