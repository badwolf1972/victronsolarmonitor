<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

use OCA\VictronSolarMonitor\Db\HistoricalRepository;
use OCA\VictronSolarMonitor\Db\HistoricalRollupRepository;
use OCA\VictronSolarMonitor\Db\HistoricalTransactionGuard;
use OCA\VictronSolarMonitor\Db\HistoricalBusyException;

$connection = integrationConnection();
$secondConnection = integrationConnection();

$db = new OC\DB\ConnectionAdapter($connection);
$secondDb = new OC\DB\ConnectionAdapter($secondConnection);

$guard = new HistoricalTransactionGuard($db);
$secondGuard = new HistoricalTransactionGuard($secondDb);

$rollup = new HistoricalRollupRepository($db, $guard);

$secondRollup = new HistoricalRollupRepository(
    $secondDb,
    $secondGuard
);

$repository = new HistoricalRepository(
    $db,
    $guard,
    $rollup
);

$secondRepository = new HistoricalRepository(
    $secondDb,
    $secondGuard,
    $secondRollup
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

function counts(OC\DB\Connection $connection): array {

    return [
        'metrics' => (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM oc_vsm_metrics'
        ),
        'readings' => (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM oc_vsm_readings'
        ),
    ];
}

$initial = counts($connection);

check(
    $initial === ['metrics' => 3, 'readings' => 4],
    'Expected repository test data present'
);

check(
    $connection->fetchOne('SELECT CONNECTION_ID()') !==
    $secondConnection->fetchOne('SELECT CONNECTION_ID()'),
    'Independent MariaDB connections established'
);

$sample = [
    'identity' => hash('sha256', 'transaction-test-metric'),
    'source_id' => hash('sha256', 'integration-test-source'),
    'device' => 'integration-transaction',
    'topic' => 'integration/transaction/voltage',
    'json_path' => '',
    'label' => 'Transaction test voltage',
    'unit' => 'V',
    'profile' => 'generic',
    'format' => 'numeric',
    'scale' => 1.0,
    'metric_kind' => 'gauge',
    'bucket_start' => 1797008100,
    'recorded_at' => 1797008100 + 1,
    'numeric_value' => 13.123456789,
];

try {

    $guard->acquire();

    throw new RuntimeException(
        'Guard unexpectedly acquired without transaction.'
    );

} catch (LogicException $e) {

    check(
        true,
        'Guard requires an active transaction'
    );
}

try {

    $db->beginTransaction();

    $guard->acquire();

    check(
        $db->inTransaction(),
        'First connection acquired database guard'
    );

    $started = hrtime(true);
    $busy = false;

    try {

        $secondRepository->store([$sample]);

    } catch (HistoricalBusyException $e) {

        $busy = true;
    }

    $elapsed = (hrtime(true) - $started) / 1e9;

    check(
        $busy,
        'Concurrent writer rejected as busy'
    );

    check(
        $elapsed < 2.0,
        'Concurrent writer returned without lock timeout'
    );

    printf(
        "Concurrent rejection latency: %.3f ms\n",
        $elapsed * 1000
    );

    check(
        !$secondDb->inTransaction(),
        'Rejected writer rolled back its transaction'
    );

    check(
        counts($secondConnection) === $initial,
        'Rejected writer created no database records'
    );

    $nestedRejected = false;

    try {

        $repository->store([$sample]);

    } catch (LogicException $e) {

        $nestedRejected = true;
    }

    check(
        $nestedRejected,
        'Nested repository transaction rejected'
    );

    check(
        $db->inTransaction(),
        'Original transaction remains active'
    );

    $db->rollBack();

    check(
        !$db->inTransaction(),
        'Original transaction released successfully'
    );

    $result = $secondRepository->store([$sample]);

    check(
        $result['inserted'] === 1,
        'Second writer succeeds after guard release'
    );

    $result = $repository->store([$sample]);

    check(
        $result['duplicates'] === 1 &&
        $result['inserted'] === 0,
        'Duplicate rejected across independent connections'
    );

    $changedBucket = $sample;
    $changedBucket['bucket_start'] -= 60;

    $result = $repository->store([$changedBucket]);

    check(
        $result['duplicates'] === 1,
        'Identical timestamp rejected across different buckets'
    );

    $beforeFailure = counts($connection);

    $valid = $sample;
    $valid['identity'] = hash('sha256', 'rollback-valid');
    $valid['topic'] = 'integration/rollback/valid';

    $invalid = $sample;
    $invalid['identity'] = hash('sha256', 'rollback-invalid');
    $invalid['topic'] = 'integration/rollback/invalid';
    $invalid['label'] = null;

    $failed = false;

    try {

        $repository->store([$valid, $invalid]);

    } catch (\OCP\DB\Exception $e) {

        if (
            $e->getReason() !==
            \OCP\DB\Exception::REASON_NOT_NULL_CONSTRAINT_VIOLATION
        ) {
            throw $e;
        }

        $failed = true;

        echo 'Expected database exception: '
            . get_class($e) . PHP_EOL;
    }

    check(
        $failed,
        'Invalid database record caused transaction failure'
    );

    check(
        counts($connection) === $beforeFailure,
        'Entire failed batch rolled back'
    );

    check(
        !$db->inTransaction(),
        'Failed batch left no open transaction'
    );

    check(
        counts($secondConnection) === $beforeFailure,
        'Independent connection confirms rollback'
    );

    $result = $repository->store([$valid]);

    check(
        $result['inserted'] === 1,
        'Repository recovered after failed transaction'
    );

    check(
        counts($connection) === [
            'metrics' => 5,
            'readings' => 6,
        ],
        'Final database record counts correct'
    );

} finally {

    if ($db->inTransaction()) {
        $db->rollBack();
    }

    if ($secondDb->inTransaction()) {
        $secondDb->rollBack();
    }

    $connection->close();
    $secondConnection->close();
}

echo "\n$passed transaction integration tests passed.\n";
