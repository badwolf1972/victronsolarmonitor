<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

use OCA\VictronSolarMonitor\Db\HistoricalRepository;
use OCA\VictronSolarMonitor\Db\HistoricalRollupRepository;
use OCA\VictronSolarMonitor\Db\HistoricalTransactionGuard;
use OCA\VictronSolarMonitor\Service\HistoricalRollup;
use OCA\VictronSolarMonitor\Service\HistoricalProgress;

$connection = integrationConnection();
$db = new OC\DB\ConnectionAdapter($connection);
$guard = new HistoricalTransactionGuard($db);
$rollup = new HistoricalRollupRepository($db, $guard);
$repository = new HistoricalRepository($db, $guard, $rollup);
$worker = new HistoricalRollup($rollup);

$passed = 0;

function check(bool $condition, string $message): void {

    global $passed;

    if (!$condition) {
        throw new RuntimeException("[FAIL] $message");
    }

    $passed++;

    echo "[PASS] $message\n";
}

function near(float $actual, float $expected): bool {

    return abs($actual - $expected) < 0.000001;
}

$base = $rollup->getState(
    HistoricalProgress::HOURLY_CURSOR
);

check(
    $base !== null && $base % 3600 === 0,
    'Existing hourly cursor is valid'
);

$identity = hash('sha256', 'integration-reset-counter');

check(
    (int) $connection->fetchOne(
        'SELECT COUNT(*) FROM oc_vsm_metrics
         WHERE identity = ?',
        [$identity]
    ) === 0,
    'Reset test metric does not already exist'
);

$samples = [];

foreach ([
    [60, 500.0],
    [120, 501.0],
    [180, 2.0],
    [240, 3.0],
    [300, 4.0],
] as [$offset, $value]) {

    $timestamp = $base + $offset;

    $samples[] = [
        'identity' => $identity,
        'source_id' => hash('sha256', 'reset-test-source'),
        'device' => 'integration-reset',
        'topic' => 'integration/reset/energy_discharged_kwh',
        'json_path' => '',
        'label' => 'Reset test energy counter',
        'unit' => 'kWh',
        'profile' => 'generic',
        'format' => 'numeric',
        'scale' => 1.0,
        'metric_kind' => 'counter',
        'bucket_start' => $timestamp,
        'recorded_at' => $timestamp,
        'numeric_value' => $value,
    ];
}

$result = $repository->store($samples);

check(
    $result['inserted'] === 5,
    'Five counter reset readings inserted'
);

$metricId = (int) $connection->fetchOne(
    'SELECT id FROM oc_vsm_metrics WHERE identity = ?',
    [$identity]
);

check(
    $metricId > 0,
    'Reset test metric created'
);

$statistics = $worker->run(
    $base + 3600 + 600,
    100,
    5.0
);

echo 'Aggregation statistics: '
    . json_encode($statistics)
    . PHP_EOL;

$rows = $rollup->readings(
    'hourly',
    $metricId,
    $base,
    $base + 3600
);

check(
    count($rows) === 1,
    'Counter reset hourly summary created'
);

$summary = $rows[0];

check(
    (int) $summary['sample_count'] === 5,
    'All five counter readings included'
);

check(
    (int) $summary['reset_count'] === 1,
    'Counter reset detected'
);

check(
    near((float) $summary['counter_delta'], 3.0),
    'Only confirmed positive increases counted'
);

check(
    near((float) $summary['unallocated_delta'], 0.0),
    'Counter reset does not invent unallocated energy'
);

check(
    (int) $summary['transition_count'] === 3,
    'Three valid counter transitions recorded'
);

check(
    (int) $summary['covered_seconds'] === 180,
    'Accepted transition duration correct'
);

check(
    (int) $summary['gap_count'] === 0,
    'Counter reset not mistaken for an outage'
);

$checkpoint = $rollup->getCheckpoint($metricId);

check(
    $checkpoint !== null &&
    near($checkpoint['numeric_value'], 4.0),
    'Checkpoint follows reset counter value'
);

check(
    $checkpoint['recorded_at'] === $base + 300,
    'Checkpoint timestamp correct'
);

check(
    !$db->inTransaction(),
    'Counter reset aggregation leaves no open transaction'
);

echo "\n$passed counter reset integration tests passed.\n";

$connection->close();
