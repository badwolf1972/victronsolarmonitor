<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

use OCA\VictronSolarMonitor\Db\HistoricalRollupRepository;
use OCA\VictronSolarMonitor\Db\HistoricalTransactionGuard;
use OCA\VictronSolarMonitor\Service\HistoricalProgress;

$connection = integrationConnection();
$db = new OC\DB\ConnectionAdapter($connection);
$guard = new HistoricalTransactionGuard($db);
$rollup = new HistoricalRollupRepository($db, $guard);

$passed = 0;

function check(bool $condition, string $message): void {

    global $passed;

    if (!$condition) {
        throw new RuntimeException("[FAIL] $message");
    }

    $passed++;

    echo "[PASS] $message\n";
}

function snapshot(OC\DB\Connection $connection): array {

    return [
        'metrics' => $connection->fetchAllAssociative(
            'SELECT * FROM oc_vsm_metrics ORDER BY id'
        ),
        'raw' => $connection->fetchAllAssociative(
            'SELECT * FROM oc_vsm_readings ORDER BY id'
        ),
        'hourly' => $connection->fetchAllAssociative(
            'SELECT * FROM oc_vsm_hourly ORDER BY id'
        ),
        'daily' => $connection->fetchAllAssociative(
            'SELECT * FROM oc_vsm_daily ORDER BY id'
        ),
        'state' => $connection->fetchAllAssociative(
            'SELECT * FROM oc_vsm_history_state
             ORDER BY state_key'
        ),
    ];
}

$metricId = (int) $connection->fetchOne(
    'SELECT id FROM oc_vsm_metrics
     WHERE device = ?',
    ['integration-reset']
);

check(
    $metricId > 0,
    'Existing counter reset metric located'
);

$checkpoint = $rollup->getCheckpoint($metricId);

check(
    $checkpoint !== null &&
    $checkpoint['numeric_value'] === 4.0,
    'Existing counter checkpoint verified'
);

$cursor = $rollup->getState(
    HistoricalProgress::HOURLY_CURSOR
);

check(
    $cursor !== null,
    'Existing hourly progress located'
);

$before = snapshot($connection);

$summary = [
    'sample_count' => 2,
    'min_value' => 5.0,
    'max_value' => 6.0,
    'sum_value' => 11.0,
    'first_value' => 5.0,
    'last_value' => 6.0,
    'first_at' => $cursor + 60,
    'last_at' => $cursor + 120,
    'counter_delta' => 2.0,
    'unallocated_delta' => 0.0,
    'reset_count' => 0,
    'gap_count' => 0,
    'transition_count' => 2,
    'covered_seconds' => 120,
];

$failed = false;

try {

    $rollup->transaction(
        function () use (
            $rollup,
            $metricId,
            $cursor,
            $summary
        ): void {

            $rollup->saveSummary(
                'hourly',
                $metricId,
                $cursor,
                $summary
            );

            check(
                count($rollup->readings(
                    'hourly',
                    $metricId,
                    $cursor,
                    $cursor + 3600
                )) === 1,
                'New summary visible inside transaction'
            );

            $rollup->saveCheckpoint(
                $metricId,
                $cursor + 120,
                6.0
            );

            check(
                $rollup->getCheckpoint(
                    $metricId
                )['numeric_value'] === 6.0,
                'Updated checkpoint visible inside transaction'
            );

            $rollup->setState(
                HistoricalProgress::HOURLY_CURSOR,
                $cursor + 3600
            );

            check(
                $rollup->getState(
                    HistoricalProgress::HOURLY_CURSOR
                ) === $cursor + 3600,
                'Updated progress visible inside transaction'
            );

            throw new RuntimeException(
                'Intentional aggregation failure.'
            );
        }
    );

} catch (RuntimeException $e) {

    if (
        $e->getMessage() !==
        'Intentional aggregation failure.'
    ) {
        throw $e;
    }

    $failed = true;
}

check(
    $failed,
    'Intentional aggregation failure detected'
);

check(
    !$db->inTransaction(),
    'Failed aggregation transaction closed'
);

check(
    snapshot($connection) === $before,
    'All database tables restored after rollback'
);

check(
    $rollup->getCheckpoint($metricId) === $checkpoint,
    'Original counter checkpoint preserved'
);

check(
    $rollup->getState(
        HistoricalProgress::HOURLY_CURSOR
    ) === $cursor,
    'Original aggregation progress preserved'
);

check(
    $rollup->readings(
        'hourly',
        $metricId,
        $cursor,
        $cursor + 3600
    ) === [],
    'Uncommitted summary removed by rollback'
);

$secondConnection = integrationConnection();

check(
    snapshot($secondConnection) === $before,
    'Independent connection confirms complete rollback'
);

$secondConnection->close();

$result = $rollup->transaction(
    static fn(): string => 'recovered'
);

check(
    $result === 'recovered',
    'Aggregation repository recovers after failure'
);

check(
    !$db->inTransaction(),
    'Recovery leaves no open transaction'
);

check(
    snapshot($connection) === $before,
    'Recovery leaves existing historical data unchanged'
);

echo "\n$passed aggregation rollback tests passed.\n";

$connection->close();
