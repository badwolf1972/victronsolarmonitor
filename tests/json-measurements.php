<?php

declare(strict_types=1);

require_once __DIR__ . '/../lib/Service/MeasurementIdentity.php';
require_once __DIR__ . '/../lib/Service/MeasurementConverter.php';

use OCA\VictronSolarMonitor\Service\MeasurementIdentity;
use OCA\VictronSolarMonitor\Service\MeasurementConverter;

$converter = new MeasurementConverter();

$payload = json_encode([
    'voltage' => 13.05,
    'current' => -1.235,
    'power' => -16,
    'soc' => 59.4,
    'consumed_ah' => -12.499,
    'time_remaining' => 8.4,
    'time_remaining_minutes' => 506,
    'battery' => [
        'voltage' => 13.05
    ],
    'cells' => [3.25, 3.26],
    'status' => 'Discharging',
    'available' => true,
    'missing_value' => null,
    'invalid_soc' => 120,
    'zero' => 0,
    'a/b' => 42,
    'a~b' => 43
], JSON_THROW_ON_ERROR);

$tests = [
    ['Battery voltage', '/voltage', 'V', 13.05],
    ['Battery current', '/current', 'A', -1.235],
    ['Battery power', '/power', 'W', -16.0],
    ['State of charge', '/soc', '%', 59.4],
    ['Consumed capacity', '/consumed_ah', 'Ah', -12.499],
    ['Remaining hours', '/time_remaining', 'h', 8.4],
    ['Remaining minutes', '/time_remaining_minutes', 'min', 506.0],
    ['Nested voltage', '/battery/voltage', 'V', 13.05],
    ['Array element', '/cells/1', 'V', 3.26],
    ['Missing field', '/missing', 'V', null],
    ['Null field', '/missing_value', 'V', null],
    ['Object rejected', '/battery', 'V', null],
    ['Array rejected', '/cells', 'V', null],
    ['Boolean numeric rejected', '/available', 'V', null],
    ['Valid zero', '/zero', 'W', 0.0],
    ['Escaped slash', '/a~1b', '', 42.0],
    ['Escaped tilde', '/a~0b', '', 43.0],
    ['Invalid pointer', 'voltage', 'V', null],
    ['Invalid escape', '/a~2b', '', null],
    ['Invalid array index', '/cells/01', 'V', null]
];

$passed = 0;
$failed = 0;

function check(
    string $name,
    bool $success
): void {
    global $passed, $failed;

    if ($success) {
        $passed++;
        echo "[PASS] $name\n";
    } else {
        $failed++;
        echo "[FAIL] $name\n";
    }
}

foreach ($tests as [$name, $path, $unit, $expected]) {

    $result = $converter->convert($payload, [
        'topic' => 'home/battery/lights_shunt/state',
        'jsonPath' => $path,
        'format' => 'json_value',
        'unit' => $unit,
        'scale' => 1
    ]);

    $success = $expected === null
        ? !$result['valid']
        : $result['valid'] &&
            abs($result['value'] - $expected) < 0.000001;

    check($name, $success);
}

$result = $converter->convert($payload, [
    'topic' => 'home/battery/lights_shunt/state',
    'jsonPath' => '/status',
    'format' => 'json_text'
]);

check(
    'JSON text extraction',
    $result['valid'] &&
    $result['value'] === 'Discharging'
);

$result = $converter->convert('{"soc":120}', [
    'topic' => 'home/battery/lights_shunt/state',
    'jsonPath' => '/soc',
    'format' => 'json_value',
    'unit' => '%'
]);

check('Invalid JSON SOC rejected', !$result['valid']);

$result = $converter->convert($payload, [
    'topic' => 'home/battery/lights_shunt/state',
    'jsonPath' => '/voltage',
    'format' => 'json_value',
    'unit' => 'mV',
    'scale' => 1000
]);

check(
    'Independent JSON scaling',
    $result['valid'] &&
    abs($result['value'] - 13050) < 0.000001
);

$result = $converter->convert('{"value":26.18}', [
    'topic' => 'N/device/battery/0/Dc/0/Voltage',
    'format' => 'json_value',
    'unit' => 'V'
], 'venus');

check(
    'Legacy Venus compatibility',
    $result['valid'] &&
    abs($result['value'] - 26.18) < 0.000001
);

$keys = [];

foreach ([
    '/voltage',
    '/current',
    '/power',
    '/soc',
    '/consumed_ah',
    '/time_remaining',
    '/time_remaining_minutes'
] as $path) {
    $keys[] = MeasurementIdentity::key(
        'home/battery/lights_shunt',
        'home/battery/lights_shunt/state',
        $path
    );
}

check(
    'Seven independent measurement identities',
    count(array_unique($keys)) === 7
);

check(
    'Legacy plain topic identity',
    MeasurementIdentity::key('device', 'device/voltage') ===
    hash('sha256', "device\0device/voltage")
);

echo "\n$passed passed, $failed failed.\n";

exit($failed === 0 ? 0 : 1);
