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

$gauge = HistoricalAggregator::summarise([
    sample(1000, 12.5),
    sample(1060, 13.5),
    sample(1120, 14.5),
]);

check(
    'Correct sample count',
    $gauge['sample_count'] === 3
);

check(
    'Correct minimum',
    near($gauge['min_value'], 12.5)
);

check(
    'Correct maximum',
    near($gauge['max_value'], 14.5)
);

check(
    'Correct sum',
    near($gauge['sum_value'], 40.5)
);

check(
    'Correct average',
    near(HistoricalAggregator::average($gauge), 13.5)
);

check(
    'Correct first reading',
    near($gauge['first_value'], 12.5)
);

check(
    'Correct last reading',
    near($gauge['last_value'], 14.5)
);

check(
    'Correct first timestamp',
    $gauge['first_at'] === 1000
);

check(
    'Correct last timestamp',
    $gauge['last_at'] === 1120
);

check(
    'Gauge has no counter delta',
    $gauge['counter_delta'] === null
);

$power = HistoricalAggregator::summarise([
    sample(1000, -50),
    sample(1060, 0),
    sample(1120, 100),
]);

check(
    'Negative power preserved',
    near($power['min_value'], -50)
);

check(
    'Zero included in sample count',
    $power['sample_count'] === 3
);

$counter = HistoricalAggregator::summarise([
    sample(1000, 1063.17),
    sample(1060, 1064.42),
    sample(1120, 1065.67),
], 'counter');

check(
    'Correct lifetime energy increase',
    near($counter['counter_delta'], 2.5)
);

check(
    'No false counter resets',
    $counter['reset_count'] === 0
);

$reset = HistoricalAggregator::summarise([
    sample(1000, 100),
    sample(1060, 105),
    sample(1120, 2),
    sample(1180, 5),
], 'counter');

check(
    'Counter reset detected',
    $reset['reset_count'] === 1
);

check(
    'Known increases preserved across reset',
    near($reset['counter_delta'], 8)
);

$boundary = HistoricalAggregator::summarise([
    sample(1060, 105),
    sample(1120, 108),
], 'counter', sample(1000, 100));

check(
    'Previous bucket boundary included',
    near($boundary['counter_delta'], 8)
);

$daily = HistoricalAggregator::summarise([
    sample(1000, 1.5),
    sample(1060, 2.5),
    sample(1120, 3.5),
], 'period_counter');

check(
    'Daily yield maximum preserved',
    near($daily['max_value'], 3.5)
);

check(
    'Period counter not treated as lifetime counter',
    $daily['counter_delta'] === null
);

$unordered = HistoricalAggregator::summarise([
    sample(1120, 14),
    sample(1000, 12),
    sample(1060, 13),
]);

check(
    'Out-of-order samples sorted',
    near($unordered['first_value'], 12) &&
    near($unordered['last_value'], 14)
);

$single = HistoricalAggregator::summarise([
    sample(1000, 13.05),
]);

check(
    'Single sample handled correctly',
    $single['sample_count'] === 1 &&
    near(HistoricalAggregator::average($single), 13.05)
);

check(
    'Empty samples return no summary',
    HistoricalAggregator::summarise([]) === null
);

check(
    'Empty summary has no average',
    HistoricalAggregator::average([
        'sample_count' => 0,
        'sum_value' => 0,
    ]) === null
);

echo "\n$passed passed, $failed failed.\n";

exit($failed === 0 ? 0 : 1);
