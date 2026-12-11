<?php

declare(strict_types=1);

require __DIR__ . '/../lib/Db/HistoricalRetentionStore.php';
require __DIR__ . '/../lib/Service/HistoricalRetention.php';

use OCA\VictronSolarMonitor\Db\HistoricalRetentionStore;
use OCA\VictronSolarMonitor\Service\HistoricalRetention;

final class TestRetentionStore
    implements HistoricalRetentionStore {

    public array $remaining = [
        'raw' => 0,
        'hourly' => 0,
        'daily' => 0,
    ];

    public array $calls = [];

    public ?string $failResolution = null;

    public function deleteExpired(
        string $resolution,
        int $now,
        array $settings,
        int $limit = 500
    ): int {

        $this->calls[] = [
            'resolution' => $resolution,
            'limit' => $limit,
            'now' => $now,
        ];

        if ($this->failResolution === $resolution) {
            throw new RuntimeException(
                'Simulated retention failure.'
            );
        }

        if (
            $resolution === 'daily' &&
            $settings['dailyRetentionDays'] === 0
        ) {
            return 0;
        }

        $deleted = min(
            $limit,
            $this->remaining[$resolution]
        );

        $this->remaining[$resolution] -= $deleted;

        return $deleted;
    }
}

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

$now = 1728000000;

$settings = [
    'enabled' => true,
    'rawRetentionDays' => 30,
    'hourlyRetentionDays' => 365,
    'dailyRetentionDays' => 730,
];

$store = new TestRetentionStore();

$store->remaining = [
    'raw' => 1250,
    'hourly' => 750,
    'daily' => 120,
];

$worker = new HistoricalRetention($store);

$result = $worker->run($now, $settings);

check(
    $result['rawDeleted'] === 1250,
    'All eligible raw readings processed'
);

check(
    $result['hourlyDeleted'] === 750,
    'All eligible hourly summaries processed'
);

check(
    $result['dailyDeleted'] === 120,
    'All eligible daily summaries processed'
);

check(
    $result['totalDeleted'] === 2120,
    'Total deletion count correct'
);

check(
    $result['batches'] === 6,
    'Correct number of deletion batches'
);

check(
    array_column(
        array_slice($store->calls, 0, 3),
        'resolution'
    ) === ['raw', 'hourly', 'daily'],
    'All resolutions receive processing time'
);

check(
    max(array_column($store->calls, 'limit')) === 500,
    'Default batch size respected'
);

check(
    array_unique(array_column($store->calls, 'now'))
        === [$now],
    'Consistent retention reference timestamp'
);

check(
    array_sum($store->remaining) === 0,
    'Eligible backlog fully processed'
);

// Disabled historical recording.

$store = new TestRetentionStore();

$store->remaining['raw'] = 5000;

$worker = new HistoricalRetention($store);

$disabled = $settings;
$disabled['enabled'] = false;

$result = $worker->run($now, $disabled);

check(
    $result['totalDeleted'] === 0,
    'Disabled history prevents deletion'
);

check(
    $store->calls === [],
    'Disabled history avoids database operations'
);

check(
    $store->remaining['raw'] === 5000,
    'Disabled history preserves existing records'
);

// Indefinite daily retention.

$store = new TestRetentionStore();

$store->remaining['daily'] = 10000;

$worker = new HistoricalRetention($store);

$indefinite = $settings;
$indefinite['dailyRetentionDays'] = 0;

$result = $worker->run($now, $indefinite);

check(
    $result['dailyDeleted'] === 0,
    'Indefinite daily history preserved'
);

check(
    $store->remaining['daily'] === 10000,
    'Daily records remain untouched'
);

// Large backlog and bounded execution.

$store = new TestRetentionStore();

$store->remaining = [
    'raw' => 100000,
    'hourly' => 100000,
    'daily' => 100000,
];

$worker = new HistoricalRetention($store);

$result = $worker->run(
    $now,
    $settings,
    100,
    6,
    5.0
);

check(
    $result['batches'] === 6,
    'Maximum batch count respected'
);

check(
    $result['totalDeleted'] === 600,
    'Maximum deletion allowance respected'
);

check(
    $result['rawDeleted'] === 200,
    'Raw backlog receives two batches'
);

check(
    $result['hourlyDeleted'] === 200,
    'Hourly backlog receives two batches'
);

check(
    $result['dailyDeleted'] === 200,
    'Daily backlog receives two batches'
);

// Empty database.

$store = new TestRetentionStore();

$worker = new HistoricalRetention($store);

$result = $worker->run($now, $settings);

check(
    $result['totalDeleted'] === 0,
    'Empty database handled correctly'
);

check(
    $result['batches'] === 3,
    'Empty resolutions checked only once'
);

// Simulate interruption during cleanup.

$store = new TestRetentionStore();

$store->remaining = [
    'raw' => 1000,
    'hourly' => 500,
    'daily' => 100,
];

$store->failResolution = 'hourly';

$worker = new HistoricalRetention($store);

$thrown = false;

try {

    $worker->run($now, $settings);

} catch (RuntimeException $e) {

    $thrown = $e->getMessage() ===
        'Simulated retention failure.';
}

check(
    $thrown,
    'Retention failure propagated'
);

check(
    $store->remaining['raw'] === 500,
    'Previously completed batch preserved'
);

check(
    $store->remaining['hourly'] === 500,
    'Failed batch leaves records unchanged'
);

check(
    $store->remaining['daily'] === 100,
    'Processing stops following failure'
);

$store->failResolution = null;

$worker = new HistoricalRetention($store);

$result = $worker->run($now, $settings);

check(
    $result['totalDeleted'] === 1100,
    'Restart resumes remaining retention work'
);

check(
    array_sum($store->remaining) === 0,
    'Retention backlog cleared after recovery'
);

// Invalid processing limits.

foreach ([
    [0, 20, 5.0],
    [1001, 20, 5.0],
    [500, 0, 5.0],
    [500, 101, 5.0],
    [500, 20, 0.0],
    [500, 20, 31.0],
    [500, 20, INF],
    [500, 20, NAN],
] as [$batchSize, $maxBatches, $maxSeconds]) {

    $rejected = false;

    try {

        $worker->run(
            $now,
            $settings,
            $batchSize,
            $maxBatches,
            $maxSeconds
        );

    } catch (InvalidArgumentException $e) {

        $rejected = true;
    }

    check(
        $rejected,
        "Invalid limits rejected: "
        . "$batchSize/$maxBatches/$maxSeconds"
    );
}

echo "\n$passed passed, $failed failed.\n";

exit($failed === 0 ? 0 : 1);
