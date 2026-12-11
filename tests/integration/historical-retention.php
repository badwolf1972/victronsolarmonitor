<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

use OCA\VictronSolarMonitor\Db\HistoricalRollupRepository;
use OCA\VictronSolarMonitor\Db\HistoricalTransactionGuard;
use OCA\VictronSolarMonitor\Db\HistoricalRetentionRepository;
use OCA\VictronSolarMonitor\Service\HistoricalRetention;
use OCA\VictronSolarMonitor\Service\HistoricalRollup;
use OCA\VictronSolarMonitor\Service\HistoricalProgress;

$connection = integrationConnection();
$db = new OC\DB\ConnectionAdapter($connection);
$guard = new HistoricalTransactionGuard($db);
$rollup = new HistoricalRollupRepository($db, $guard);

$retentionRepository = new HistoricalRetentionRepository(
    $db,
    $rollup
);

$retention = new HistoricalRetention(
    $retentionRepository
);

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

function counts(OC\DB\Connection $connection): array {

    return [
        'metrics' => (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM oc_vsm_metrics'
        ),
        'raw' => (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM oc_vsm_readings'
        ),
        'hourly' => (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM oc_vsm_hourly'
        ),
        'daily' => (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM oc_vsm_daily'
        ),
    ];
}

$initial = counts($connection);

check(
    $initial === [
        'metrics' => 8,
        'raw' => 20,
        'hourly' => 9,
        'daily' => 6,
    ],
    'Expected historical integration data present'
);

$metadata = $connection->fetchAllAssociative(
    'SELECT * FROM oc_vsm_metrics ORDER BY id'
);

$hourlyCursor = $rollup->getState(
    HistoricalProgress::HOURLY_CURSOR
);

$dailyCursor = $rollup->getState(
    HistoricalProgress::DAILY_CURSOR
);

check(
    $hourlyCursor !== null &&
    $dailyCursor !== null &&
    $hourlyCursor > $dailyCursor,
    'Hourly and daily progress correctly identified'
);

$protectedRaw = (int) $connection->fetchOne(
    'SELECT COUNT(*) FROM oc_vsm_readings
     WHERE bucket_start >= ?',
    [$hourlyCursor]
);

$protectedHourly = (int) $connection->fetchOne(
    'SELECT COUNT(*) FROM oc_vsm_hourly
     WHERE bucket_start >= ?',
    [$dailyCursor]
);

check(
    $protectedRaw === 2,
    'Two unaggregated raw readings identified'
);

check(
    $protectedHourly === 1,
    'One hourly summary awaiting daily aggregation'
);

$settings = [
    'enabled' => true,
    'rawRetentionDays' => 30,
    'hourlyRetentionDays' => 365,
    'dailyRetentionDays' => 0,
];

$future = 1797033600 + 400 * 86400;

$disabled = $settings;
$disabled['enabled'] = false;

$result = $retention->run(
    $future,
    $disabled,
    2,
    100,
    5.0
);

check(
    $result['totalDeleted'] === 0 &&
    $result['batches'] === 0,
    'Disabled retention performs no deletion'
);

check(
    counts($connection) === $initial,
    'Disabled retention preserves all records'
);

// First verify that deletion respects the batch limit.

$result = $retention->run(
    $future,
    $settings,
    2,
    1,
    5.0
);

check(
    $result['batches'] === 1,
    'Retention respects single-batch limit'
);

check(
    $result['rawDeleted'] === 2 &&
    $result['totalDeleted'] === 2,
    'Retention respects two-record deletion limit'
);

check(
    counts($connection)['raw'] === 18,
    'Exactly two raw records removed'
);

// Continue retention until all eligible records
// have been deleted.

$result = $retention->run(
    $future,
    $settings,
    2,
    100,
    5.0
);

echo 'Retention statistics: '
    . json_encode($result)
    . PHP_EOL;

check(
    $result['rawDeleted'] === 16,
    'Remaining eligible raw records removed'
);

check(
    $result['hourlyDeleted'] === 8,
    'Completed hourly summaries expired'
);

check(
    $result['dailyDeleted'] === 0,
    'Unlimited daily retention respected'
);

check(
    counts($connection) === [
        'metrics' => 8,
        'raw' => 2,
        'hourly' => 1,
        'daily' => 6,
    ],
    'Unaggregated records protected from expiry'
);

check(
    (int) $connection->fetchOne(
        'SELECT COUNT(*) FROM oc_vsm_readings
         WHERE bucket_start < ?',
        [$hourlyCursor]
    ) === 0,
    'No expired aggregated raw readings remain'
);

check(
    (int) $connection->fetchOne(
        'SELECT COUNT(*) FROM oc_vsm_hourly
         WHERE bucket_start < ?',
        [$dailyCursor]
    ) === 0,
    'No expired completed hourly summaries remain'
);

check(
    $connection->fetchAllAssociative(
        'SELECT * FROM oc_vsm_metrics ORDER BY id'
    ) === $metadata,
    'Retention preserves metric metadata and checkpoints'
);

$result = $retention->run(
    $future,
    $settings,
    2,
    100,
    5.0
);

check(
    $result['totalDeleted'] === 0,
    'Repeated retention finds no eligible records'
);

// Complete aggregation of the protected records.

$latestRaw = (int) $connection->fetchOne(
    'SELECT MAX(bucket_start) FROM oc_vsm_readings'
);

$aggregationTime = (intdiv($latestRaw, 3600) + 1)
    * 3600 + 600;

$result = $worker->run(
    $aggregationTime,
    100,
    5.0
);

echo 'Aggregation statistics: '
    . json_encode($result)
    . PHP_EOL;

check(
    $result['hourlyOperations'] > 0,
    'Protected raw readings remain available for aggregation'
);

check(
    counts($connection)['hourly'] === 3,
    'Two additional hourly summaries created'
);

check(
    counts($connection)['raw'] === 2,
    'Aggregation preserves remaining raw records'
);

// Finish the current UTC day using a simulated date.

$nextDay = (intdiv($latestRaw, 86400) + 1)
    * 86400 + 600;

$result = $worker->run(
    $nextDay,
    100,
    5.0
);

check(
    $result['dailyOperations'] > 0,
    'Remaining hourly summaries aggregated into daily history'
);

check(
    counts($connection)['daily'] === 9,
    'All nine daily summaries now available'
);

$result = $retention->run(
    $future,
    $settings,
    2,
    100,
    5.0
);

check(
    $result['rawDeleted'] === 2,
    'Previously protected raw readings now expire'
);

check(
    $result['hourlyDeleted'] === 3,
    'Previously protected hourly summaries now expire'
);

check(
    counts($connection) === [
        'metrics' => 8,
        'raw' => 0,
        'hourly' => 0,
        'daily' => 9,
    ],
    'Only daily history and metric metadata remain'
);

// Verify optional finite daily retention.

$finite = $settings;
$finite['dailyRetentionDays'] = 365;

$result = $retention->run(
    $future,
    $finite,
    2,
    100,
    5.0
);

check(
    $result['dailyDeleted'] === 9,
    'Finite daily retention expires old daily summaries'
);

check(
    counts($connection) === [
        'metrics' => 8,
        'raw' => 0,
        'hourly' => 0,
        'daily' => 0,
    ],
    'All expired measurement history removed'
);

check(
    $connection->fetchAllAssociative(
        'SELECT * FROM oc_vsm_metrics ORDER BY id'
    ) === $metadata,
    'Counter checkpoints survive complete historical expiry'
);

check(
    !$db->inTransaction(),
    'Retention leaves no open transaction'
);

echo "\n$passed retention integration tests passed.\n";

$connection->close();
