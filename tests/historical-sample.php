<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../lib/Service/HistoricalSettingsProvider.php';


require_once __DIR__ .
    '/../lib/Service/HistoricalIdentity.php';

require_once __DIR__ .
    '/../lib/Service/HistoricalSample.php';

require_once __DIR__ .
    '/../lib/Service/HistoricalConfig.php';

require_once __DIR__ .
    '/../lib/Service/HistoricalMetricKind.php';

use OCA\VictronSolarMonitor\Service\HistoricalSample;
use OCA\VictronSolarMonitor\Service\HistoricalConfig;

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

$settings = HistoricalConfig::validate([
    'enabled' => true,
]);

$reading = [
    'device' => 'test/battery',
    'topic' => 'test/battery/state',
    'jsonPath' => '/power',
    'label' => 'Battery power',
    'unit' => 'W',
    'profile' => 'generic',
    'format' => 'json_value',
    'scale' => 1.0,
    'value' => -16.0,
    'type' => 'numeric',
    'valid' => true,
    'retained' => false,
    'receivedAt' => 1797000025,
];

$source = 'test-source';

$sample = HistoricalSample::prepare(
    $reading,
    $source,
    $settings
);

check(
    'Valid reading accepted',
    $sample !== null
);

check(
    'Negative battery power preserved',
    $sample['numeric_value'] === -16.0
);

check(
    'Correct recording time bucket',
    $sample['bucket_start'] === 1797000000
);

check(
    'Original reception timestamp preserved',
    $sample['recorded_at'] === 1797000025
);

check(
    'JSON extraction path preserved',
    $sample['json_path'] === '/power'
);

check(
    'Historical identity generated',
    strlen($sample['identity']) === 64
);

foreach ([0, 0.0, 12.5, -25.5] as $value) {

    $changed = $reading;
    $changed['value'] = $value;

    $result = HistoricalSample::prepare(
        $changed,
        $source,
        $settings
    );

    check(
        'Accepted numeric value ' . $value,
        $result !== null &&
        $result['numeric_value'] === (float) $value
    );
}

foreach ([
    ['valid' => false],
    ['type' => 'text'],
    ['value' => null],
    ['value' => '13.05'],
    ['value' => true],
    ['value' => INF],
    ['value' => NAN],
    ['retained' => true],
    ['receivedAt' => null],
    ['receivedAt' => 0],
    ['receivedAt' => -1],
] as $index => $changes) {

    $changed = array_replace(
        $reading,
        $changes
    );

    check(
        'Invalid or excluded sample ' . ($index + 1),
        HistoricalSample::prepare(
            $changed,
            $source,
            $settings
        ) === null
    );
}

$changed = $reading;
$changed['retained'] = true;

check(
    'Retained sample accepted when enabled',
    HistoricalSample::prepare(
        $changed,
        $source,
        array_replace($settings, [
            'includeRetained' => true,
        ])
    ) !== null
);

check(
    'Disabled historical recording rejects sample',
    HistoricalSample::prepare(
        $reading,
        $source,
        array_replace($settings, [
            'enabled' => false,
        ])
    ) === null
);

$changed = $reading;
$changed['receivedAt'] = 1797000059;

$second = HistoricalSample::prepare(
    $changed,
    $source,
    $settings
);

check(
    'Readings within same minute share bucket',
    $second['bucket_start'] ===
        $sample['bucket_start']
);

$changed['receivedAt'] = 1797000060;

$second = HistoricalSample::prepare(
    $changed,
    $source,
    $settings
);

check(
    'Next minute creates new bucket',
    $second['bucket_start'] === 1797000060
);

echo "\n$passed passed, $failed failed.\n";

exit($failed === 0 ? 0 : 1);
