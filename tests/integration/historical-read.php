<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

use OCA\VictronSolarMonitor\Db\HistoricalReadRepository;
use OCA\VictronSolarMonitor\Db\HistoricalRollupRepository;
use OCA\VictronSolarMonitor\Db\HistoricalTransactionGuard;
use OCA\VictronSolarMonitor\Controller\HistoricalReadController;
use OCA\VictronSolarMonitor\Service\HistoricalProgress;

final class TestHistoryReadRequest
    extends \OC\AppFramework\Http\Request {

    public array $params = [];

    public function __construct() {
    }

    public function getParam($key, $default = null) {
        return $this->params[$key] ?? $default;
    }
}

$passed = 0;

function check(string $name, bool $condition): void {

    global $passed;

    if (!$condition) {
        throw new \RuntimeException("[FAIL] $name");
    }

    $passed++;
    echo "[PASS] $name\n";
}

function rejects(callable $operation): bool {

    try {
        $operation();
        return false;
    } catch (\InvalidArgumentException $e) {
        return true;
    }
}

function noStore($response): bool {

    $headers = array_change_key_case(
        $response->getHeaders(),
        CASE_LOWER
    );

    return ($headers['cache-control'] ?? null) === 'no-store';
}

$db = new \OC\DB\ConnectionAdapter(integrationConnection());

$guard = new HistoricalTransactionGuard($db);

$rollup = new HistoricalRollupRepository(
    $db,
    $guard
);

$repository = new HistoricalReadRepository(
    $db,
    $rollup
);

$request = new TestHistoryReadRequest();

$controller = new HistoricalReadController(
    $request,
    $repository
);

$all = $repository->metrics(0, 500);

check('Historical metrics available',
    count($all['metrics']) > 0);

check('Metric list has no further pages',
    $all['nextAfter'] === null);

$first = $all['metrics'][0];
$id = $first['id'];

check('Metric ID is an integer',
    is_int($id));

check('Metric timestamps are integers',
    is_int($first['created_at']) &&
    is_int($first['last_seen']));

check('Individual metric matches listing',
    $repository->metric($id) === $first);

check('Metric metadata excludes broker details',
    !isset($first['source_id']) &&
    !isset($first['topic']) &&
    !isset($first['identity']));

check('Unknown metric returns null',
    $repository->metric(PHP_INT_MAX) === null);

$page = $repository->metrics(0, 1);

check('Metric pagination limits results',
    count($page['metrics']) === 1);

check('Metric pagination provides cursor',
    $page['nextAfter'] === $id);

$next = $repository->metrics($page['nextAfter'], 1);

check('Next metric page does not repeat first metric',
    $next['metrics'][0]['id'] > $id);

check('Negative metric cursor rejected',
    rejects(fn() => $repository->metrics(-1)));

check('Zero metric limit rejected',
    rejects(fn() => $repository->metrics(0, 0)));

check('Excessive metric limit rejected',
    rejects(fn() => $repository->metrics(0, 501)));

$qb = $db->getQueryBuilder();

$result = $qb->select(
    'metric_id',
    'recorded_at',
    'numeric_value'
)->from('vsm_readings')
    ->orderBy('recorded_at', 'ASC')
    ->setMaxResults(1)
    ->executeQuery();

$raw = $result->fetchAssociative();
$result->closeCursor();

check('Raw integration fixture available',
    $raw !== false);

$rawId = (int) $raw['metric_id'];
$timestamp = (int) $raw['recorded_at'];

$series = $repository->series(
    $rawId,
    'raw',
    $timestamp,
    $timestamp + 1
);

check('Raw range returns expected reading',
    count($series['points']) === 1);

check('Raw timestamp preserved',
    $series['points'][0]['timestamp'] === $timestamp);

check('Raw numeric precision preserved',
    $series['points'][0]['value'] ===
        (float) $raw['numeric_value']);

check('Raw series has no aggregation cutoff',
    $series['completeBefore'] === null);

$excluded = $repository->series(
    $rawId,
    'raw',
    $timestamp,
    $timestamp + 1,
    100,
    $timestamp
);

check('Raw pagination excludes previous timestamp',
    $excluded['points'] === []);

$empty = $repository->series(
    $rawId,
    'raw',
    $timestamp - 1,
    $timestamp
);

check('End timestamp is exclusive',
    $empty['points'] === []);

check('Missing readings are not fabricated',
    $empty['nextAfter'] === null);

check('Invalid resolution rejected',
    rejects(fn() => $repository->series(
        $id, 'weekly', 100, 200
    )));

check('Invalid metric ID rejected',
    rejects(fn() => $repository->series(
        0, 'raw', 100, 200
    )));

check('Reversed range rejected',
    rejects(fn() => $repository->series(
        $id, 'raw', 200, 100
    )));

check('Excessive raw range rejected',
    rejects(fn() => $repository->series(
        $id, 'raw', 100, 100 + 32 * 86400
    )));

check('Unaligned hourly range rejected',
    rejects(fn() => $repository->series(
        $id, 'hourly', 100, 3600
    )));

check('Unaligned daily range rejected',
    rejects(fn() => $repository->series(
        $id, 'daily', 3600, 86400
    )));

check('Excessive series limit rejected',
    rejects(fn() => $repository->series(
        $id, 'raw', 100, 200, 5001
    )));

foreach ([
    'hourly' => [
        'vsm_hourly',
        3600,
        HistoricalProgress::HOURLY_CURSOR,
    ],
    'daily' => [
        'vsm_daily',
        86400,
        HistoricalProgress::DAILY_CURSOR,
    ],
] as $resolution => [$table, $duration, $state]) {

    $qb = $db->getQueryBuilder();

    $result = $qb->select('*')
        ->from($table)
        ->orderBy('bucket_start', 'ASC')
        ->setMaxResults(1)
        ->executeQuery();

    $row = $result->fetchAssociative();
    $result->closeCursor();

    check("$resolution fixture available",
        $row !== false);

    $bucket = (int) $row['bucket_start'];
    $metricId = (int) $row['metric_id'];

    $series = $repository->series(
        $metricId,
        $resolution,
        $bucket,
        $bucket + $duration
    );

    check("$resolution cutoff matches committed progress",
        $series['completeBefore'] ===
            $rollup->getState($state));

    check("$resolution completed summary returned",
        count($series['points']) === 1);

    $point = $series['points'][0];

    check("$resolution bucket timestamp preserved",
        $point['timestamp'] === $bucket);

    check("$resolution sample count preserved",
        $point['count'] === (int) $row['sample_count']);

    check("$resolution minimum preserved",
        $point['min'] === (float) $row['min_value']);

    check("$resolution maximum preserved",
        $point['max'] === (float) $row['max_value']);

    check("$resolution sample-weighted average correct",
        abs(
            $point['average'] -
            (float) $row['sum_value'] /
            (int) $row['sample_count']
        ) < 0.000000001);

    check("$resolution transition count preserved",
        $point['transitionCount'] ===
            (int) $row['transition_count']);

    check("$resolution reset count preserved",
        $point['resetCount'] ===
            (int) $row['reset_count']);

    check("$resolution gap count preserved",
        $point['gapCount'] ===
            (int) $row['gap_count']);

    check("$resolution coverage duration preserved",
        $point['coveredSeconds'] ===
            (int) $row['covered_seconds']);

    $expectedDelta =
        $row['counter_delta'] !== null &&
        (int) $row['transition_count'] > 0
            ? (float) $row['counter_delta']
            : null;

    check("$resolution counter delta semantics preserved",
        $point['counterDelta'] === $expectedDelta);

    $cutoff = $series['completeBefore'];

    $unfinished = $repository->series(
        $metricId,
        $resolution,
        $cutoff,
        $cutoff + $duration
    );

    check("$resolution unfinished buckets excluded",
        $unfinished['points'] === []);
}

$response = $controller->metrics();

check('Metrics endpoint HTTP 200',
    $response->getStatus() === 200);

check('Metrics endpoint reports success',
    $response->getData()['success'] === true);

check('Metrics endpoint disables caching',
    noStore($response));

$request->params = ['limit' => 'invalid'];

$response = $controller->metrics();

check('Invalid metric limit HTTP 400',
    $response->getStatus() === 400);

check('Invalid request disables caching',
    noStore($response));

$request->params = [
    'metricId' => (string) $rawId,
    'resolution' => 'raw',
    'start' => (string) $timestamp,
    'end' => (string) ($timestamp + 1),
];

$response = $controller->series();

check('Series endpoint HTTP 200',
    $response->getStatus() === 200);

check('Series endpoint reports success',
    $response->getData()['success'] === true);

check('Series endpoint returns reading',
    count($response->getData()['points']) === 1);

check('Series endpoint disables caching',
    noStore($response));

$request->params['metricId'] = (string) PHP_INT_MAX;

$response = $controller->series();

check('Unknown metric HTTP 404',
    $response->getStatus() === 404);

check('Unknown metric disables caching',
    noStore($response));

$request->params['metricId'] = ['invalid'];

check('Array parameter HTTP 400',
    $controller->series()->getStatus() === 400);

$request->params = [];

check('Missing required parameters HTTP 400',
    $controller->series()->getStatus() === 400);

check('Repository leaves no transaction open',
    !$db->inTransaction());

echo "\n$passed passed, 0 failed.\n";
