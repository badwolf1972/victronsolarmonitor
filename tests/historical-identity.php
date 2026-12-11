<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../lib/Service/HistoricalMetricKind.php';


require_once __DIR__ .
    '/../lib/Service/HistoricalIdentity.php';

use OCA\VictronSolarMonitor\Service\HistoricalIdentity;

$passed = 0;
$failed = 0;

function check(string $name, bool $result): void {

    global $passed, $failed;

    if ($result) {
        $passed++;
        echo "[PASS] $name\n";
    } else {
        $failed++;
        echo "[FAIL] $name\n";
    }
}

$reading = [
    'device' => 'test/battery',
    'topic' => 'test/battery/state',
    'jsonPath' => '/voltage',
    'label' => 'Battery voltage',
    'profile' => 'generic',
    'format' => 'json_value',
    'scale' => 1.0,
    'unit' => 'V',
    'value' => 13.05,
    'receivedAt' => 1797000000,
];

$source = 'test-source';

$original = HistoricalIdentity::key($reading, $source);

check(
    'Stable historical identity',
    $original === HistoricalIdentity::key($reading, $source)
);

foreach ([
    'label' => 'Renamed battery voltage',
    'value' => 13.25,
    'receivedAt' => 1797000060,
    'scale' => 1,
] as $field => $value) {

    $changed = $reading;
    $changed[$field] = $value;

    check(
        "Changed $field preserves history",
        $original === HistoricalIdentity::key(
            $changed,
            $source
        )
    );
}

foreach ([
    'device' => 'test/second-battery',
    'topic' => 'test/battery/other',
    'jsonPath' => '/current',
    'profile' => 'venus',
    'format' => 'numeric',
    'scale' => 0.001,
    'unit' => 'mV',
] as $field => $value) {

    $changed = $reading;
    $changed[$field] = $value;

    check(
        "Changed $field creates separate history",
        $original !== HistoricalIdentity::key(
            $changed,
            $source
        )
    );
}

check(
    'Different MQTT source creates separate history',
    $original !== HistoricalIdentity::key(
        $reading,
        'second-source'
    )
);

echo "\n$passed passed, $failed failed.\n";

exit($failed === 0 ? 0 : 1);
