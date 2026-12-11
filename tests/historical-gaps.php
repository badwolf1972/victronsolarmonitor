<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../lib/Service/HistoricalAggregator.php';

use OCA\VictronSolarMonitor\Service\HistoricalAggregator;

$passed = 0;
$failed = 0;

function check(string $name, bool $result): void {

    global $passed, $failed;

    if ($result) {
        $passed++;
        echo "[PASS] $name\n";
    } else {
        $failed++;
        echo "[FAIL] $name\n";
    }
}

function near(float $a, float $b): bool {

    return abs($a - $b) < 0.000001;
}

function sample(int $time, float $value): array {

    return [
        'recorded_at' => $time,
        'numeric_value' => $value,
    ];
}

$summary = HistoricalAggregator::summarise([
    sample(1000, 1000.0),
    sample(1060, 1000.1),
    sample(1120, 1000.2),
    sample(22600, 1004.2),
    sample(22660, 1004.3),
], 'counter');

check(
    'Normal energy increases preserved',
    near($summary['counter_delta'], 0.3)
);

check(
    'Outage energy recorded separately',
    near($summary['unallocated_delta'], 4.0)
);

check(
    'Total observed increase preserved',
    near(
        $summary['counter_delta'] +
        $summary['unallocated_delta'],
        4.3
    )
);

check(
    'One excessive gap detected',
    $summary['gap_count'] === 1
);

check(
    'Three valid counter transitions',
    $summary['transition_count'] === 3
);

check(
    'Only accepted transition duration counted',
    $summary['covered_seconds'] === 180
);

check(
    'Outage does not create a false reset',
    $summary['reset_count'] === 0
);

$boundary = HistoricalAggregator::summarise([
    sample(1000, 100),
    sample(2800, 105),
], 'counter');

check(
    'Exactly thirty minutes accepted',
    near($boundary['counter_delta'], 5)
);

check(
    'Thirty-minute boundary has no gap',
    $boundary['gap_count'] === 0
);

$boundary = HistoricalAggregator::summarise([
    sample(1000, 100),
    sample(2801, 105),
], 'counter');

check(
    'Thirty minutes plus one second rejected',
    near($boundary['counter_delta'], 0)
);

check(
    'Excessive boundary increase preserved',
    near($boundary['unallocated_delta'], 5)
);

check(
    'No valid transitions across excessive gap',
    $boundary['transition_count'] === 0
);

$reset = HistoricalAggregator::summarise([
    sample(1000, 100),
    sample(5000, 2),
    sample(5060, 3),
], 'counter');

check(
    'Reset across outage detected',
    $reset['reset_count'] === 1
);

check(
    'Gap across reset detected',
    $reset['gap_count'] === 1
);

check(
    'No invented energy across reset',
    near($reset['unallocated_delta'], 0)
);

check(
    'Post-reset increase preserved',
    near($reset['counter_delta'], 1)
);

$single = HistoricalAggregator::summarise([
    sample(1000, 100),
], 'counter');

check(
    'Single reading has no confirmed transitions',
    $single['transition_count'] === 0
);

check(
    'Single reading has no covered duration',
    $single['covered_seconds'] === 0
);

$first = HistoricalAggregator::summarise([
    sample(1000, 100),
    sample(1060, 101),
], 'counter');

$second = HistoricalAggregator::summarise([
    sample(5000, 105),
    sample(5060, 107),
], 'counter', sample(1060, 101));

$merged = HistoricalAggregator::merge([
    $first,
    $second,
], 'counter');

check(
    'Merged confirmed counter increases',
    near($merged['counter_delta'], 3)
);

check(
    'Merged unallocated energy preserved',
    near($merged['unallocated_delta'], 4)
);

check(
    'Merged gap count preserved',
    $merged['gap_count'] === 1
);

check(
    'Merged transition count preserved',
    $merged['transition_count'] === 2
);

check(
    'Merged coverage duration preserved',
    $merged['covered_seconds'] === 120
);

$gauge = HistoricalAggregator::summarise([
    sample(1000, 12.5),
    sample(5000, 13.5),
]);

check(
    'Gauge has no unallocated counter energy',
    $gauge['unallocated_delta'] === null
);

check(
    'Gauge average remains correct',
    near(HistoricalAggregator::average($gauge), 13)
);

$unchanged = HistoricalAggregator::summarise([
    sample(1000, 100),
    sample(1060, 100),
], 'counter');

check(
    'Unchanged counter confirms zero increase',
    near($unchanged['counter_delta'], 0)
    && $unchanged['transition_count'] === 1
);

echo "\n$passed passed, $failed failed.\n";

exit($failed === 0 ? 0 : 1);
