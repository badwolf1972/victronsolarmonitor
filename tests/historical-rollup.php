<?php

declare(strict_types=1);

require __DIR__ . '/../lib/Db/HistoricalRollupStore.php';
require __DIR__ . '/../lib/Service/HistoricalTime.php';
require __DIR__ . '/../lib/Service/HistoricalProgress.php';
require __DIR__ . '/../lib/Service/HistoricalAggregator.php';
require __DIR__ . '/../lib/Service/HistoricalRollup.php';
require __DIR__ . '/support/InMemoryHistoricalRollupStore.php';

use OCA\VictronSolarMonitor\Service\HistoricalRollup;
use OCA\VictronSolarMonitor\Service\HistoricalProgress;

$passed = 0;
$failed = 0;

function check(bool $condition, string $description): void {

    global $passed, $failed;

    if ($condition) {
        $passed++;
        echo "[PASS] $description\n";
    } else {
        $failed++;
        echo "[FAIL] $description\n";
    }
}

function near(float $actual, float $expected): bool {

    return abs($actual - $expected) < 0.000001;
}

$day = 86400 * 20000;
$hour = 3600;
$now = $day + 86400 + 600;

$store = new InMemoryHistoricalRollupStore();

$store->kinds = [
    1 => 'counter',
    2 => 'gauge',
];

$store->addRaw(1, $day + 3480, 100.0);
$store->addRaw(1, $day + 3540, 101.0);

$store->addRaw(1, $day + 3600, 102.0);
$store->addRaw(1, $day + 3660, 103.0);

$store->addRaw(2, $day + 60, 12.8);
$store->addRaw(2, $day + 120, 13.2);

$worker = new HistoricalRollup($store);

check(
    $worker->processHourly($now),
    'First hourly operation succeeds'
);

check(
    count($store->data['hourly']) === 1,
    'Only one measurement processed per operation'
);

check(
    $store->getState(
        HistoricalProgress::HOURLY_METRIC_CURSOR
    ) === 1,
    'Measurement progress saved'
);

check(
    $store->getState(
        HistoricalProgress::HOURLY_SEALED_BEFORE
    ) === $day + $hour,
    'Current aggregation hour sealed'
);

check(
    near(
        $store->checkpoints[1]['numeric_value'],
        101.0
    ),
    'First counter checkpoint saved'
);

check(
    !$worker->processDaily($now),
    'Daily aggregation waits for completed hours'
);

// Simulate a worker restart.

unset($worker);

$worker = new HistoricalRollup($store);

check(
    $worker->processHourly($now),
    'Restarted worker resumes processing'
);

check(
    count($store->data['hourly']) === 2,
    'Restart processes next measurement'
);

check(
    near(
        $store->data['hourly']['2:' . $day]['sum_value'],
        26.0
    ),
    'Gauge summary preserved correctly'
);

check(
    $worker->processHourly($now),
    'Completed hour advances cursor'
);

check(
    $store->getState(
        HistoricalProgress::HOURLY_CURSOR
    ) === $day + $hour,
    'Hourly cursor advances correctly'
);

// Simulate failure after summary storage but before
// checkpoint and measurement progress are committed.

$beforeState = $store->state;
$beforeData = $store->data;
$beforeCheckpoints = $store->checkpoints;

$store->failNextCheckpoint = true;

$thrown = false;

try {

    $worker->processHourly($now);

} catch (RuntimeException $e) {

    $thrown = $e->getMessage() ===
        'Simulated checkpoint failure.';
}

check(
    $thrown,
    'Simulated checkpoint failure detected'
);

check(
    $store->state === $beforeState,
    'Failed transaction rolls back progress'
);

check(
    $store->data === $beforeData,
    'Failed transaction rolls back summary'
);

check(
    $store->checkpoints === $beforeCheckpoints,
    'Failed transaction preserves previous checkpoint'
);

// Restart again following the failed transaction.

unset($worker);

$worker = new HistoricalRollup($store);

check(
    $worker->processHourly($now),
    'Worker recovers after failed transaction'
);

$secondHour = $store->data['hourly'][
    '1:' . ($day + $hour)
];

check(
    near($secondHour['counter_delta'], 2.0),
    'Counter boundary preserved after recovery'
);

check(
    near(
        $store->checkpoints[1]['numeric_value'],
        103.0
    ),
    'Recovered checkpoint advances correctly'
);

$statistics = $worker->run($now, 100, 5.0);

check(
    $statistics['operations'] <= 100,
    'Processing operation limit respected'
);

check(
    $store->getState(
        HistoricalProgress::HOURLY_CURSOR
    ) === $day + 86400,
    'Empty historical hours skipped'
);

check(
    count($store->data['hourly']) === 3,
    'No duplicate hourly summaries'
);

check(
    count($store->data['daily']) === 2,
    'Both daily measurements aggregated'
);

$daily = $store->data['daily']['1:' . $day];

check(
    near($daily['counter_delta'], 3.0),
    'Daily counter increase not double-counted'
);

check(
    $daily['sample_count'] === 4,
    'Daily counter sample count correct'
);

check(
    $daily['transition_count'] === 3,
    'Daily transition count correct'
);

check(
    $store->getState(
        HistoricalProgress::DAILY_CURSOR
    ) === $day + 86400,
    'Daily cursor advances correctly'
);

// Running again must not change completed history.

$beforeData = $store->data;
$beforeCheckpoints = $store->checkpoints;

$statistics = $worker->run($now, 100, 5.0);

check(
    $statistics['operations'] === 0,
    'Completed aggregation has no remaining work'
);

check(
    $store->data === $beforeData,
    'Repeated aggregation leaves summaries unchanged'
);

check(
    $store->checkpoints === $beforeCheckpoints,
    'Repeated aggregation leaves checkpoints unchanged'
);

// Simulate all old historical readings being removed
// while preserving measurement metadata and checkpoints.

$store->data['raw'] = [];
$store->data['hourly'] = [];
$store->data['daily'] = [];

$returnTime = $day + (90 * 86400);

$store->addRaw(1, $returnTime + 60, 133.0);
$store->addRaw(1, $returnTime + 120, 134.0);

$worker = new HistoricalRollup($store);

$worker->run(
    $returnTime + 86400 + 600,
    100,
    5.0
);

$returnSummary = $store->data['hourly'][
    '1:' . $returnTime
];

check(
    near($returnSummary['unallocated_delta'], 30.0),
    'Ninety-day outage increase preserved'
);

check(
    near($returnSummary['counter_delta'], 1.0),
    'Only confirmed post-outage increase allocated'
);

check(
    $returnSummary['gap_count'] === 1,
    'Prolonged outage recorded as a gap'
);

check(
    near(
        $store->checkpoints[1]['numeric_value'],
        134.0
    ),
    'Checkpoint survives simulated historical expiry'
);

// Verify processing can be restricted to one operation.

$limitedStore = new InMemoryHistoricalRollupStore();

$limitedStore->kinds = [
    1 => 'gauge',
    2 => 'gauge',
];

$limitedStore->addRaw(1, $day + 60, 12.0);
$limitedStore->addRaw(2, $day + 60, 24.0);

$limitedWorker = new HistoricalRollup($limitedStore);

$statistics = $limitedWorker->run($now, 1, 5.0);

check(
    $statistics['operations'] === 1,
    'Single-operation processing limit respected'
);

check(
    count($limitedStore->data['hourly']) === 1,
    'Limited run processes only one measurement'
);

// Verify empty storage.

$emptyStore = new InMemoryHistoricalRollupStore();

$emptyWorker = new HistoricalRollup($emptyStore);

$statistics = $emptyWorker->run($now, 100, 5.0);

check(
    $statistics['operations'] === 0,
    'Empty historical storage handled correctly'
);

check(
    $emptyStore->state === [],
    'Empty storage does not create unnecessary progress'
);

echo "\n$passed passed, $failed failed.\n";

exit($failed === 0 ? 0 : 1);
