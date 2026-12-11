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

foreach (['readings', 'hourly', 'daily'] as $table) {

    check(
        (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM oc_vsm_' . $table
        ) === 0,
        "Historical $table table initially empty"
    );
}

$metric = $connection->fetchAssociative(
    'SELECT * FROM oc_vsm_metrics
     WHERE topic = ?',
    ['integration/rollup/energy_discharged_kwh']
);

check(
    $metric !== false,
    'Original energy counter metadata located'
);

$metricId = (int) $metric['id'];

$checkpoint = $rollup->getCheckpoint($metricId);

check(
    $checkpoint !== null &&
    near($checkpoint['numeric_value'], 112.0),
    'Original counter checkpoint survived retention'
);

$cursor = $rollup->getState(
    HistoricalProgress::HOURLY_CURSOR
);

check(
    $cursor !== null,
    'Persistent aggregation cursor located'
);

// Simulate the device returning after 400 days.

$returnDay = $cursor + 400 * 86400;

$samples = [];

foreach ([
    [60, 142.0],
    [120, 143.0],
    [180, 144.0],
] as [$offset, $value]) {

    $timestamp = $returnDay + $offset;

    $samples[] = [
        'identity' => $metric['identity'],
        'source_id' => $metric['source_id'],
        'device' => $metric['device'],
        'topic' => $metric['topic'],
        'json_path' => $metric['json_path'],
        'label' => $metric['label'],
        'unit' => $metric['unit'],
        'profile' => $metric['profile'],
        'format' => $metric['format'],
        'scale' => (float) $metric['scale'],
        'metric_kind' => $metric['metric_kind'],
        'bucket_start' => $timestamp,
        'recorded_at' => $timestamp,
        'numeric_value' => $value,
    ];
}

$result = $repository->store($samples);

check(
    $result['inserted'] === 3,
    'Returning device readings accepted'
);

check(
    (int) $connection->fetchOne(
        'SELECT COUNT(*) FROM oc_vsm_metrics'
    ) === 8,
    'Original metric reused without duplication'
);

check(
    $rollup->getCheckpoint($metricId) === $checkpoint,
    'Raw collection does not overwrite aggregation checkpoint'
);

$statistics = $worker->run(
    $returnDay + 86400 + 600,
    100,
    5.0
);

echo 'Aggregation statistics: '
    . json_encode($statistics)
    . PHP_EOL;

check(
    $statistics['operations'] > 0 &&
    $statistics['operations'] <= 10,
    'Extended empty periods skipped efficiently'
);

$hourly = $rollup->readings(
    'hourly',
    $metricId,
    $returnDay,
    $returnDay + 86400
);

check(
    count($hourly) === 1,
    'Returning device hourly summary created'
);

$summary = $hourly[0];

check(
    (int) $summary['sample_count'] === 3,
    'All returning device readings included'
);

check(
    near((float) $summary['unallocated_delta'], 30.0),
    'Energy increase during extended outage preserved'
);

check(
    near((float) $summary['counter_delta'], 2.0),
    'Only confirmed post-outage energy allocated'
);

check(
    (int) $summary['gap_count'] === 1,
    'Extended outage recorded as one gap'
);

check(
    (int) $summary['reset_count'] === 0,
    'Extended outage not mistaken for a reset'
);

check(
    (int) $summary['transition_count'] === 2,
    'Two confirmed transitions recorded'
);

check(
    (int) $summary['covered_seconds'] === 120,
    'Confirmed transition duration correct'
);

$daily = $rollup->readings(
    'daily',
    $metricId,
    $returnDay,
    $returnDay + 86400
);

check(
    count($daily) === 1,
    'Returning device daily summary created'
);

check(
    near((float) $daily[0]['counter_delta'], 2.0) &&
    near((float) $daily[0]['unallocated_delta'], 30.0),
    'Daily aggregation preserves outage distinction'
);

check(
    near(
        (float) $daily[0]['counter_delta'] +
        (float) $daily[0]['unallocated_delta'],
        32.0
    ),
    'Entire observed counter increase accounted for'
);

$checkpoint = $rollup->getCheckpoint($metricId);

check(
    $checkpoint !== null &&
    near($checkpoint['numeric_value'], 144.0),
    'Persistent checkpoint advances correctly'
);

check(
    $checkpoint['recorded_at'] === $returnDay + 180,
    'New checkpoint timestamp correct'
);

$statistics = $worker->run(
    $returnDay + 86400 + 600,
    100,
    5.0
);

check(
    $statistics['operations'] === 0,
    'Repeated aggregation does not duplicate energy'
);

check(
    !$db->inTransaction(),
    'No historical transaction left open'
);

echo "\n$passed counter continuity integration tests passed.\n";

$connection->close();
