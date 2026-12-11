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

$hour1 = HistoricalAggregator::summarise([
    sample(1000, 10),
    sample(1060, 20),
    sample(1120, 30),
]);

$hour2 = HistoricalAggregator::summarise([
    sample(4600, 40),
]);

$daily = HistoricalAggregator::merge([
    $hour1,
    $hour2,
]);

check(
    'Combined sample count',
    $daily['sample_count'] === 4
);

check(
    'Combined minimum',
    near($daily['min_value'], 10)
);

check(
    'Combined maximum',
    near($daily['max_value'], 40)
);

check(
    'Combined sum',
    near($daily['sum_value'], 100)
);

check(
    'Sample-count weighted average',
    near(HistoricalAggregator::average($daily), 25)
);

check(
    'Original first reading preserved',
    near($daily['first_value'], 10)
);

check(
    'Original last reading preserved',
    near($daily['last_value'], 40)
);

check(
    'Original first timestamp preserved',
    $daily['first_at'] === 1000
);

check(
    'Original last timestamp preserved',
    $daily['last_at'] === 4600
);

check(
    'Gauge has no counter delta',
    $daily['counter_delta'] === null
);

$counter1 = HistoricalAggregator::summarise([
    sample(1000, 100),
    sample(1060, 105),
], 'counter');

$counter2 = HistoricalAggregator::summarise([
    sample(4600, 108),
    sample(4660, 110),
], 'counter', sample(1060, 105));

$combined = HistoricalAggregator::merge([
    $counter1,
    $counter2,
], 'counter');

check(
    'Counter increases combined correctly',
    near($combined['counter_delta'], 7)
);

check(
    'Counter boundary not counted twice',
    near(
        $combined['counter_delta'] +
        $combined['unallocated_delta'],
        110 - 100
    )
);

$counter3 = HistoricalAggregator::summarise([
    sample(8200, 2),
    sample(8260, 5),
], 'counter', sample(4660, 110));

$combined = HistoricalAggregator::merge([
    $counter1,
    $counter2,
    $counter3,
], 'counter');

check(
    'Counter reset count preserved',
    $combined['reset_count'] === 1
);

check(
    'Known counter increases preserved',
    near($combined['counter_delta'], 10)
);

$unordered = HistoricalAggregator::merge([
    $hour2,
    $hour1,
]);

check(
    'Unordered summaries sorted correctly',
    $unordered === $daily
);

check(
    'Single summary preserved',
    HistoricalAggregator::merge([$hour1]) === $hour1
);

check(
    'Empty summary collection handled',
    HistoricalAggregator::merge([]) === null
);

$rejected = false;

try {

    HistoricalAggregator::merge([
        $hour1,
        $hour1,
    ]);

} catch (\InvalidArgumentException $e) {

    $rejected = true;
}

check(
    'Overlapping summaries rejected',
    $rejected
);

$rejected = false;

try {

    HistoricalAggregator::merge([
        $hour1,
    ], 'counter');

} catch (\InvalidArgumentException $e) {

    $rejected = true;
}

check(
    'Missing counter delta rejected',
    $rejected
);

echo "\n$passed passed, $failed failed.\n";

exit($failed === 0 ? 0 : 1);
