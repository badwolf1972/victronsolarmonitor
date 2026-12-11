<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../lib/Service/ConfigurationIdentity.php';

use OCA\VictronSolarMonitor\Service\ConfigurationIdentity;

$settings = [
    'host' => 'localhost',
    'port' => 1883,
];

$devices = [
    [
        'prefix' => 'home/battery/test',
        'measurements' => [
            [
                'topic' => 'home/battery/test/state',
                'jsonPath' => '/voltage',
            ],
        ],
    ],
];

$legacy = hash(
    'sha256',
    json_encode(
        [$settings, $devices],
        JSON_THROW_ON_ERROR
    )
);

$current = ConfigurationIdentity::key($settings, $devices);
$repeat = ConfigurationIdentity::key($settings, $devices);

$devices[0]['measurements'][0]['jsonPath'] = '/current';

$changed = ConfigurationIdentity::key($settings, $devices);

$settings['port'] = 8883;

$brokerChanged = ConfigurationIdentity::key($settings, $devices);

$tests = [
    'Old cache fingerprint rejected' =>
        $legacy !== $current,

    'Identical configuration produces identical fingerprint' =>
        $current === $repeat,

    'Changed JSON path produces different fingerprint' =>
        $current !== $changed,

    'Changed broker configuration invalidates cache' =>
        $changed !== $brokerChanged,
];

$failed = 0;

foreach ($tests as $label => $passed) {

    echo ($passed ? '[PASS] ' : '[FAIL] ') .
        $label . PHP_EOL;

    if (!$passed) {
        $failed++;
    }
}

echo PHP_EOL .
    (count($tests) - $failed) .
    " passed, $failed failed." .
    PHP_EOL;

exit($failed ? 1 : 0);
