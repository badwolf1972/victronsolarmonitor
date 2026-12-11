<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

use OCA\VictronSolarMonitor\Db\HistoricalRepository;
use OCA\VictronSolarMonitor\Db\HistoricalRollupRepository;
use OCA\VictronSolarMonitor\Db\HistoricalTransactionGuard;
use OCA\VictronSolarMonitor\Service\HistoricalSample;

$connection = integrationConnection();

$db = new OC\DB\ConnectionAdapter($connection);

$guard = new HistoricalTransactionGuard($db);

$rollup = new HistoricalRollupRepository(
    $db,
    $guard
);

$repository = new HistoricalRepository(
    $db,
    $guard,
    $rollup
);

$passed = 0;

function check(bool $condition, string $message): void {

    global $passed;

    if (!$condition) {
        throw new RuntimeException("[FAIL] $message");
    }

    $passed++;

    echo "[PASS] $message\n";
}

$source = hash('sha256', 'integration-test-source');

$settings = [
    'enabled' => true,
    'interval' => 60,
    'includeRetained' => false,
];

$base = 1796918400;

function sample(
    string $topic,
    float $value,
    int $timestamp,
    array $overrides = []
): array {

    global $source, $settings;

    $reading = array_replace([
        'device' => 'integration-battery',
        'topic' => $topic,
        'label' => 'Battery voltage',
        'unit' => 'V',
        'profile' => 'generic',
        'format' => 'numeric',
        'scale' => 1.0,
        'valid' => true,
        'type' => 'numeric',
        'retained' => false,
        'value' => $value,
        'receivedAt' => $timestamp,
    ], $overrides);

    $prepared = HistoricalSample::prepare(
        $reading,
        $source,
        $settings
    );

    if ($prepared === null) {
        throw new RuntimeException(
            'Test sample preparation failed.'
        );
    }

    return $prepared;
}

check(
    (int) $connection->fetchOne(
        'SELECT COUNT(*) FROM oc_vsm_metrics'
    ) === 0,
    'Metric table initially empty'
);

check(
    (int) $connection->fetchOne(
        'SELECT COUNT(*) FROM oc_vsm_readings'
    ) === 0,
    'Reading table initially empty'
);

$result = $repository->store([]);

check(
    $result === [
        'received' => 0,
        'inserted' => 0,
        'duplicates' => 0,
        'late' => 0,
    ],
    'Empty collection handled correctly'
);

$first = sample(
    'integration/battery/voltage',
    26.8123456789,
    $base + 5
);

$result = $repository->store([$first]);

check(
    $result['inserted'] === 1,
    'First historical sample inserted'
);

check(
    (int) $connection->fetchOne(
        'SELECT COUNT(*) FROM oc_vsm_metrics'
    ) === 1,
    'Metric identity created'
);

check(
    (int) $connection->fetchOne(
        'SELECT COUNT(*) FROM oc_vsm_readings'
    ) === 1,
    'Raw reading persisted'
);

$stored = (float) $connection->fetchOne(
    'SELECT numeric_value FROM oc_vsm_readings'
);

check(
    abs($stored - 26.8123456789) < 0.000000001,
    'Double-precision numeric round trip'
);

$result = $repository->store([$first]);

check(
    $result['duplicates'] === 1 &&
    $result['inserted'] === 0,
    'Identical sample rejected'
);

$sameBucket = sample(
    'integration/battery/voltage',
    27.1,
    $base + 20
);

$result = $repository->store([$sameBucket]);

check(
    $result['duplicates'] === 1,
    'Second reading in same bucket rejected'
);

$next = sample(
    'integration/battery/voltage',
    27.123456789,
    $base + 65
);

$result = $repository->store([$next]);

check(
    $result['inserted'] === 1,
    'Reading in next bucket accepted'
);

check(
    (int) $connection->fetchOne(
        'SELECT COUNT(*) FROM oc_vsm_metrics'
    ) === 1,
    'Existing metric identity reused'
);

check(
    (int) $connection->fetchOne(
        'SELECT MAX(last_seen) FROM oc_vsm_metrics'
    ) === $base + 65,
    'Metric last-seen timestamp updated'
);

$current = sample(
    'integration/battery/current',
    -12.3456789,
    $base + 65,
    [
        'label' => 'Battery current',
        'unit' => 'A',
    ]
);

$result = $repository->store([$current]);

check(
    $result['inserted'] === 1,
    'Independent metric accepted in same bucket'
);

check(
    (int) $connection->fetchOne(
        'SELECT COUNT(*) FROM oc_vsm_metrics'
    ) === 2,
    'Independent metric identity created'
);

$storedCurrent = (float) $connection->fetchOne(
    'SELECT MIN(numeric_value) FROM oc_vsm_readings'
);

check(
    abs($storedCurrent - (-12.3456789)) < 0.000000001,
    'Negative current preserved accurately'
);

$counter = sample(
    'integration/battery/energy_discharged_kwh',
    2037.123456789,
    $base + 65,
    [
        'label' => 'Lifetime discharged energy',
        'unit' => 'kWh',
    ]
);

$result = $repository->store([$counter]);

check(
    $result['inserted'] === 1,
    'Lifetime energy counter recorded'
);

check(
    $connection->fetchOne(
        'SELECT metric_kind
         FROM oc_vsm_metrics
         WHERE identity = ?',
        [$counter['identity']]
    ) === 'counter',
    'Counter classification persisted'
);

check(
    (int) $connection->fetchOne(
        'SELECT COUNT(*) FROM oc_vsm_readings'
    ) === 4,
    'Exactly four unique raw readings stored'
);

check(
    !$db->inTransaction(),
    'No transaction left open'
);

echo "\n$passed repository integration tests passed.\n";

$connection->close();
