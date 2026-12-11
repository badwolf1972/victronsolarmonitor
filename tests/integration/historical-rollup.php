<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

use OCA\VictronSolarMonitor\Db\HistoricalRepository;
use OCA\VictronSolarMonitor\Db\HistoricalRollupRepository;
use OCA\VictronSolarMonitor\Db\HistoricalTransactionGuard;
use OCA\VictronSolarMonitor\Service\HistoricalRollup;
use OCA\VictronSolarMonitor\Service\HistoricalProgress;
use OCA\VictronSolarMonitor\Service\HistoricalTime;
use OCA\VictronSolarMonitor\Service\HistoricalSample;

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

function countRows(
    OC\DB\Connection $connection,
    string $table
): int {

    return (int) $connection->fetchOne(
        'SELECT COUNT(*) FROM oc_' . $table
    );
}

check(
    countRows($connection, 'vsm_metrics') === 5 &&
    countRows($connection, 'vsm_readings') === 6,
    'Expected initial repository data present'
);

check(
    countRows($connection, 'vsm_hourly') === 0 &&
    countRows($connection, 'vsm_daily') === 0,
    'Aggregate tables initially empty'
);

check(
    $rollup->getState(
        HistoricalProgress::HOURLY_CURSOR
    ) === null,
    'No previous aggregation progress'
);

$earliest = (int) $connection->fetchOne(
    'SELECT MIN(bucket_start) FROM oc_vsm_readings'
);

$day = HistoricalTime::day($earliest) - 86400;

$source = hash('sha256', 'rollup-integration-source');

$settings = [
    'enabled' => true,
    'interval' => 60,
    'includeRetained' => false,
];

function makeSample(
    string $kind,
    int $timestamp,
    float $value
): array {

    global $source, $settings;

    $counter = $kind === 'counter';

    $reading = [
        'device' => 'integration-rollup',
        'topic' => $counter
            ? 'integration/rollup/energy_discharged_kwh'
            : 'integration/rollup/voltage',
        'label' => $counter
            ? 'Rollup energy counter'
            : 'Rollup voltage',
        'unit' => $counter ? 'kWh' : 'V',
        'profile' => 'generic',
        'format' => 'numeric',
        'scale' => 1.0,
        'valid' => true,
        'type' => 'numeric',
        'retained' => false,
        'value' => $value,
        'receivedAt' => $timestamp,
    ];

    $sample = HistoricalSample::prepare(
        $reading,
        $source,
        $settings
    );

    if ($sample === null) {
        throw new RuntimeException(
            'Sample preparation failed.'
        );
    }

    return $sample;
}

$samples = [
    makeSample('counter', $day + 3480, 100.0),
    makeSample('counter', $day + 3540, 101.0),
    makeSample('counter', $day + 3600, 102.0),
    makeSample('counter', $day + 3660, 103.0),

    makeSample('counter', $day + 86340, 110.0),
    makeSample('counter', $day + 86400, 111.0),
    makeSample('counter', $day + 86460, 112.0),

    makeSample('gauge', $day + 60, 12.8),
    makeSample('gauge', $day + 120, 13.2),
];

$result = $repository->store($samples);

check(
    $result['inserted'] === 9,
    'Nine controlled historical readings inserted'
);

$counterId = (int) $connection->fetchOne(
    'SELECT id FROM oc_vsm_metrics WHERE identity = ?',
    [$samples[0]['identity']]
);

$gaugeId = (int) $connection->fetchOne(
    'SELECT id FROM oc_vsm_metrics WHERE identity = ?',
    [$samples[7]['identity']]
);

check(
    $counterId > 0 && $gaugeId > 0,
    'Controlled metric identities resolved'
);

check(
    $rollup->getCheckpoint($counterId) === null,
    'Counter checkpoint initially absent'
);

$now = $day + 172800 + 600;

check(
    $worker->processHourly($now),
    'First hourly aggregation succeeds'
);

check(
    countRows($connection, 'vsm_hourly') === 1,
    'One summary committed per operation'
);

check(
    $rollup->getState(
        HistoricalProgress::HOURLY_METRIC_CURSOR
    ) === $counterId,
    'Metric progress persisted'
);

check(
    $rollup->getState(
        HistoricalProgress::HOURLY_SEALED_BEFORE
    ) === $day + 3600,
    'First historical hour sealed'
);

$checkpoint = $rollup->getCheckpoint($counterId);

check(
    $checkpoint !== null &&
    near($checkpoint['numeric_value'], 101.0) &&
    $checkpoint['recorded_at'] === $day + 3540,
    'First counter checkpoint persisted correctly'
);

check(
    !$worker->processDaily($now),
    'Daily aggregation waits for completed hours'
);

$late = makeSample(
    'gauge',
    $day + 180,
    14.0
);

$result = $repository->store([$late]);

check(
    $result['late'] === 1 &&
    $result['inserted'] === 0,
    'Late reading rejected after hour sealed'
);

// Close the database connection and reconstruct
// the complete aggregation worker.

$connection->close();

unset($worker, $repository, $rollup, $guard, $db);

$connection = integrationConnection();
$db = new OC\DB\ConnectionAdapter($connection);
$guard = new HistoricalTransactionGuard($db);
$rollup = new HistoricalRollupRepository($db, $guard);
$worker = new HistoricalRollup($rollup);

check(
    $rollup->getState(
        HistoricalProgress::HOURLY_METRIC_CURSOR
    ) === $counterId,
    'Progress survives database reconnection'
);

check(
    $rollup->getCheckpoint($counterId) === $checkpoint,
    'Checkpoint survives database reconnection'
);

check(
    $worker->processHourly($now),
    'Reconstructed worker resumes aggregation'
);

$gauge = $rollup->readings(
    'hourly',
    $gaugeId,
    $day,
    $day + 3600
)[0];

check(
    (int) $gauge['sample_count'] === 2,
    'Hourly gauge sample count correct'
);

check(
    near((float) $gauge['min_value'], 12.8),
    'Hourly gauge minimum correct'
);

check(
    near((float) $gauge['max_value'], 13.2),
    'Hourly gauge maximum correct'
);

check(
    near((float) $gauge['sum_value'], 26.0),
    'Hourly gauge sum correct'
);

check(
    near(
        (float) $gauge['sum_value'] /
        (int) $gauge['sample_count'],
        13.0
    ),
    'Hourly gauge average correct'
);

check(
    $gauge['counter_delta'] === null,
    'Gauge does not contain counter delta'
);

$statistics = $worker->run($now, 100, 5.0);

echo 'Aggregation statistics: '
    . json_encode($statistics)
    . PHP_EOL;

check(
    $statistics['operations'] <= 100,
    'Aggregation operation limit respected'
);

$hourly = $rollup->readings(
    'hourly',
    $counterId,
    $day,
    $day + 172800
);

check(
    count($hourly) === 4,
    'Four counter hourly summaries created'
);

check(
    near((float) $hourly[0]['counter_delta'], 1.0),
    'First hour counter increase correct'
);

check(
    near((float) $hourly[1]['counter_delta'], 2.0),
    'Counter increase across hour boundary correct'
);

check(
    near((float) $hourly[2]['counter_delta'], 0.0) &&
    near((float) $hourly[2]['unallocated_delta'], 7.0),
    'Extended outage increase kept separate'
);

check(
    (int) $hourly[2]['gap_count'] === 1 &&
    (int) $hourly[2]['transition_count'] === 0,
    'Extended outage coverage recorded correctly'
);

check(
    near((float) $hourly[3]['counter_delta'], 2.0),
    'Counter increase across midnight correct'
);

$daily = $rollup->readings(
    'daily',
    $counterId,
    $day,
    $day + 172800
);

check(
    count($daily) === 2,
    'Two daily counter summaries created'
);

check(
    (int) $daily[0]['sample_count'] === 5,
    'First daily sample count correct'
);

check(
    near((float) $daily[0]['counter_delta'], 3.0),
    'First daily confirmed increase correct'
);

check(
    near((float) $daily[0]['unallocated_delta'], 7.0),
    'Daily summary preserves unallocated energy'
);

check(
    (int) $daily[0]['transition_count'] === 3,
    'Daily confirmed transition count correct'
);

check(
    (int) $daily[1]['sample_count'] === 2 &&
    near((float) $daily[1]['counter_delta'], 2.0),
    'Second daily summary correct'
);

check(
    near(
        (float) $daily[0]['counter_delta'] +
        (float) $daily[0]['unallocated_delta'] +
        (float) $daily[1]['counter_delta'],
        12.0
    ),
    'Total observed counter increase accounted for'
);

$checkpoint = $rollup->getCheckpoint($counterId);

check(
    $checkpoint !== null &&
    near($checkpoint['numeric_value'], 112.0) &&
    $checkpoint['recorded_at'] === $day + 86460,
    'Final persistent counter checkpoint correct'
);

check(
    $rollup->getState(
        HistoricalProgress::HOURLY_CURSOR
    ) === HistoricalTime::hourlyCutoff($now),
    'Hourly progress reaches expected cutoff'
);

check(
    $rollup->getState(
        HistoricalProgress::DAILY_CURSOR
    ) === HistoricalTime::dailyCutoff($now),
    'Daily progress reaches expected cutoff'
);

$beforeHourly = $connection->fetchAllAssociative(
    'SELECT * FROM oc_vsm_hourly ORDER BY id'
);

$beforeDaily = $connection->fetchAllAssociative(
    'SELECT * FROM oc_vsm_daily ORDER BY id'
);

$statistics = $worker->run($now, 100, 5.0);

check(
    $statistics['operations'] === 0,
    'Repeated aggregation finds no remaining work'
);

check(
    $connection->fetchAllAssociative(
        'SELECT * FROM oc_vsm_hourly ORDER BY id'
    ) === $beforeHourly,
    'Repeated aggregation leaves hourly summaries unchanged'
);

check(
    $connection->fetchAllAssociative(
        'SELECT * FROM oc_vsm_daily ORDER BY id'
    ) === $beforeDaily,
    'Repeated aggregation leaves daily summaries unchanged'
);

check(
    $rollup->getCheckpoint($counterId) === $checkpoint,
    'Repeated aggregation leaves checkpoint unchanged'
);

check(
    countRows($connection, 'vsm_readings') === 15,
    'Aggregation preserves original raw readings'
);

check(
    !$db->inTransaction(),
    'No aggregation transaction left open'
);

echo "\n$passed aggregation integration tests passed.\n";

$connection->close();
