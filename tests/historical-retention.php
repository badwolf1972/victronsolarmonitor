<?php

declare(strict_types=1);

require __DIR__ . '/../lib/Service/HistoricalTime.php';
require __DIR__ . '/../lib/Service/HistoricalRetentionPolicy.php';

use OCA\VictronSolarMonitor\Service\HistoricalRetentionPolicy;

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

$day = 86400;
$now = 20000 * $day;

$settings = [
    'rawRetentionDays' => 30,
    'hourlyRetentionDays' => 365,
    'dailyRetentionDays' => 0,
];

$result = HistoricalRetentionPolicy::cutoffs(
    $now,
    $settings,
    $now - 3600,
    $now - $day
);

check(
    $result['raw'] === $now - 30 * $day,
    'Default thirty-day raw retention'
);

check(
    $result['hourly'] === $now - 365 * $day,
    'Default one-year hourly retention'
);

check(
    $result['daily'] === null,
    'Daily history retained indefinitely'
);

// No aggregation progress exists.

$result = HistoricalRetentionPolicy::cutoffs(
    $now,
    $settings,
    null,
    null
);

check(
    $result['raw'] === null,
    'Raw deletion blocked without hourly progress'
);

check(
    $result['hourly'] === null,
    'Hourly deletion blocked without daily progress'
);

// Aggregation is substantially behind schedule.

$hourlyCursor = $now - 60 * $day;
$dailyCursor = $now - 400 * $day;

$result = HistoricalRetentionPolicy::cutoffs(
    $now,
    $settings,
    $hourlyCursor,
    $dailyCursor
);

check(
    $result['raw'] === $hourlyCursor,
    'Unaggregated raw readings protected'
);

check(
    $result['hourly'] === $dailyCursor,
    'Unaggregated hourly summaries protected'
);

// Hourly aggregation works but daily aggregation fails.

$result = HistoricalRetentionPolicy::cutoffs(
    $now,
    $settings,
    $now - 3600,
    null
);

check(
    $result['raw'] === $now - 30 * $day,
    'Completed raw history remains eligible'
);

check(
    $result['hourly'] === null,
    'Hourly history protected during daily failure'
);

// Optional finite daily retention.

$settings['dailyRetentionDays'] = 730;

$result = HistoricalRetentionPolicy::cutoffs(
    $now,
    $settings,
    $now - 3600,
    $now - $day
);

check(
    $result['daily'] === $now - 730 * $day,
    'Optional two-year daily retention'
);

$result = HistoricalRetentionPolicy::cutoffs(
    $now,
    $settings,
    $now - 3600,
    null
);

check(
    $result['daily'] === null,
    'Daily deletion blocked without committed progress'
);

// Daily aggregation is behind its retention threshold.

$dailyCursor = $now - 800 * $day;

$result = HistoricalRetentionPolicy::cutoffs(
    $now,
    $settings,
    $now - 3600,
    $dailyCursor
);

check(
    $result['daily'] === $dailyCursor,
    'Daily deletion respects completed progress'
);

// Empty progress boundary.

$result = HistoricalRetentionPolicy::cutoffs(
    $now,
    $settings,
    0,
    0
);

check(
    $result['raw'] === null,
    'Zero hourly progress prevents deletion'
);

check(
    $result['hourly'] === null,
    'Zero daily progress protects hourly history'
);

check(
    $result['daily'] === null,
    'Zero daily progress protects daily history'
);

echo "\n$passed passed, $failed failed.\n";

exit($failed === 0 ? 0 : 1);
