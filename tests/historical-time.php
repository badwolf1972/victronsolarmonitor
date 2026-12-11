<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../lib/Service/HistoricalTime.php';

use OCA\VictronSolarMonitor\Service\HistoricalTime;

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

$midnight = strtotime('2026-12-11 00:00:00 UTC');

check(
    'Correct minute bucket',
    HistoricalTime::bucket($midnight + 125, 60)
        === $midnight + 120
);

check(
    'Correct five-second bucket',
    HistoricalTime::bucket($midnight + 127, 5)
        === $midnight + 125
);

check(
    'Correct hourly bucket',
    HistoricalTime::hour($midnight + 3700)
        === $midnight + 3600
);

check(
    'Correct daily bucket',
    HistoricalTime::day($midnight + 86399)
        === $midnight
);

check(
    'Next day boundary',
    HistoricalTime::day($midnight + 86400)
        === $midnight + 86400
);

check(
    'Hourly settling period respected',
    HistoricalTime::hourlyCutoff($midnight + 3720)
        === $midnight
);

check(
    'Completed hour becomes eligible',
    HistoricalTime::hourlyCutoff($midnight + 3900)
        === $midnight + 3600
);

check(
    'Daily settling period respected',
    HistoricalTime::dailyCutoff($midnight + 120)
        === $midnight - 86400
);

check(
    'Completed day becomes eligible',
    HistoricalTime::dailyCutoff($midnight + 300)
        === $midnight
);

check(
    'Thirty-day retention cutoff',
    HistoricalTime::retentionCutoff($midnight, 30)
        === $midnight - (30 * 86400)
);

check(
    'Indefinite retention',
    HistoricalTime::retentionCutoff($midnight, 0)
        === null
);

$timestamp = strtotime('2026-03-29 01:30:00 UTC');

date_default_timezone_set('Europe/London');

$london = HistoricalTime::day($timestamp);

date_default_timezone_set('America/New_York');

$newYork = HistoricalTime::day($timestamp);

date_default_timezone_set('UTC');

check(
    'Time buckets independent of server timezone',
    $london === $newYork
);

foreach ([
    [-1, 60],
    [1000, 0],
    [1000, -60],
] as [$timestamp, $interval]) {

    $rejected = false;

    try {

        HistoricalTime::bucket($timestamp, $interval);

    } catch (\InvalidArgumentException $e) {

        $rejected = true;
    }

    check(
        "Invalid bucket rejected: $timestamp/$interval",
        $rejected
    );
}

echo "\n$passed passed, $failed failed.\n";

exit($failed === 0 ? 0 : 1);
