<?php

declare(strict_types=1);

require_once __DIR__ . '/../lib/Service/MeasurementIdentity.php';
require_once __DIR__ . '/../lib/Service/JsonDiscovery.php';

use OCA\VictronSolarMonitor\Service\JsonDiscovery;

$passed = 0;
$failed = 0;

function check(string $label, bool $result): void {
    global $passed, $failed;

    echo ($result ? 'PASS' : 'FAIL') .
        ' - ' . $label . PHP_EOL;

    if ($result) {
        $passed++;
    } else {
        $failed++;
    }
}

$lighting = '{
    "voltage": 13.05,
    "current": -1.235,
    "power": -16,
    "soc": 59.4,
    "consumed_ah": -12.499,
    "time_remaining": 8.4,
    "time_remaining_minutes": 506
}';

$fields = JsonDiscovery::fields($lighting);

check(
    'Lighting SmartShunt exposes seven measurements',
    count($fields) === 7
);

check(
    'Lighting SmartShunt paths are correct',
    array_column($fields, 'jsonPath') === [
        '/voltage',
        '/current',
        '/power',
        '/soc',
        '/consumed_ah',
        '/time_remaining',
        '/time_remaining_minutes',
    ]
);

check(
    'Lighting SmartShunt fields are numeric',
    array_unique(array_column($fields, 'format')) === [
        'json_value'
    ]
);

check(
    'Venus OS numeric wrapper',
    JsonDiscovery::fields('{"value":26.8}') === [
        ['jsonPath' => '/value', 'format' => 'json_value']
    ]
);

check(
    'Venus OS text wrapper',
    JsonDiscovery::fields('{"value":"SmartShunt"}') === [
        ['jsonPath' => '/value', 'format' => 'json_text']
    ]
);

check(
    'Nested JSON fields',
    array_column(
        JsonDiscovery::fields(
            '{"battery":{"voltage":13.2,"soc":80}}'
        ),
        'jsonPath'
    ) === ['/battery/voltage', '/battery/soc']
);

check(
    'JSON array fields',
    array_column(
        JsonDiscovery::fields('{"cells":[3.2,3.3]}'),
        'jsonPath'
    ) === ['/cells/0', '/cells/1']
);

check(
    'Escaped JSON field names',
    array_column(
        JsonDiscovery::fields('{"a/b":1,"a~b":2}'),
        'jsonPath'
    ) === ['/a~1b', '/a~0b']
);

check(
    'Mixed JSON field formats',
    array_column(
        JsonDiscovery::fields(
            '{"voltage":13.2,"status":"online","temperature":null}'
        ),
        'format'
    ) === ['json_value', 'json_text', 'json_value']
);

check(
    'Plain numeric MQTT payload',
    JsonDiscovery::fields('13.2') === []
);

check(
    'Plain text MQTT payload',
    JsonDiscovery::fields('online') === []
);

check(
    'Invalid JSON rejected',
    JsonDiscovery::fields('{"voltage":') === []
);

check(
    'Empty JSON object',
    JsonDiscovery::fields('{}') === []
);

check(
    'Empty JSON array',
    JsonDiscovery::fields('[]') === []
);

check(
    'Oversized payload rejected',
    JsonDiscovery::fields(
        json_encode(['text' => str_repeat('a', 2100)])
    ) === []
);

check(
    'Maximum field count enforced',
    count(
        JsonDiscovery::fields(
            json_encode(range(1, 150))
        )
    ) === 100
);

check(
    'Maximum nesting depth enforced',
    JsonDiscovery::fields(
        str_repeat('{"nested":', 12) .
        '1' .
        str_repeat('}', 12)
    ) === []
);

echo PHP_EOL .
    "Passed: $passed | Failed: $failed" .
    PHP_EOL;

exit($failed ? 1 : 0);
