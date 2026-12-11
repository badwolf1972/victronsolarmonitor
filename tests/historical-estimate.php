<?php

declare(strict_types=1);

require_once __DIR__ . '/../lib/Service/HistoricalSettingsProvider.php';
require_once __DIR__ . '/../lib/Service/HistoricalConfig.php';
require_once __DIR__ . '/../lib/Service/MeasurementIdentity.php';
require_once __DIR__ . '/../lib/Service/HistoricalEstimate.php';

use OCA\VictronSolarMonitor\Service\HistoricalConfig;
use OCA\VictronSolarMonitor\Service\HistoricalEstimate;

$passed = 0;

function check(string $name, bool $condition): void {

    global $passed;

    if (!$condition) {
        throw new \RuntimeException("[FAIL] $name");
    }

    $passed++;

    echo "[PASS] $name\n";
}

function measurement(
    string $topic,
    string $format = 'numeric',
    array $overrides = []
): array {

    return array_replace([
        'topic' => $topic,
        'format' => $format,
        'enabled' => true,
        'unit' => '',
        'scale' => 1,
    ], $overrides);
}

function device(
    array $measurements,
    string $profile = 'generic',
    bool $enabled = true
): array {

    return [
        'enabled' => $enabled,
        'profile' => $profile,
        'measurements' => $measurements,
    ];
}

check('Empty configuration contains no measurements',
    HistoricalEstimate::countMeasurements([]) === 0);

check('Enabled numeric measurement counted',
    HistoricalEstimate::countMeasurements([
        device([measurement('battery/voltage')]),
    ]) === 1);

check('Disabled device excluded',
    HistoricalEstimate::countMeasurements([
        device([measurement('battery/voltage')], 'generic', false),
    ]) === 0);

check('Disabled measurement excluded',
    HistoricalEstimate::countMeasurements([
        device([
            measurement('battery/voltage', 'numeric', [
                'enabled' => false,
            ]),
        ]),
    ]) === 0);

check('Text measurements excluded',
    HistoricalEstimate::countMeasurements([
        device([
            measurement('battery/name', 'text'),
            measurement('battery/state', 'json_text'),
        ]),
    ]) === 0);

check('Multiple JSON fields counted independently',
    HistoricalEstimate::countMeasurements([
        device([
            measurement('battery/state', 'json_value', [
                'jsonPath' => '/voltage',
            ]),
            measurement('battery/state', 'json_value', [
                'jsonPath' => '/current',
            ]),
            measurement('battery/state', 'json_value', [
                'jsonPath' => '/power',
            ]),
        ]),
    ]) === 3);

foreach (['vedirect_raw', 'vedirect_converted'] as $profile) {

    check("$profile decoded status measurements excluded",
        HistoricalEstimate::countMeasurements([
            device([
                measurement('charger/cs'),
                measurement('charger/mppt'),
                measurement('charger/err'),
                measurement('charger/v'),
            ], $profile),
        ]) === 1);
}

check('Generic numeric status measurement counted',
    HistoricalEstimate::countMeasurements([
        device([measurement('charger/cs')]),
    ]) === 1);

check('Scaled VE.Direct status remains numeric',
    HistoricalEstimate::countMeasurements([
        device([
            measurement('charger/cs', 'numeric', [
                'scale' => 2,
            ]),
        ], 'vedirect_raw'),
    ]) === 1);

check('VE.Direct status with explicit unit remains numeric',
    HistoricalEstimate::countMeasurements([
        device([
            measurement('charger/cs', 'numeric', [
                'unit' => 'code',
            ]),
        ], 'vedirect_raw'),
    ]) === 1);

check('JSON VE.Direct status field excluded',
    HistoricalEstimate::countMeasurements([
        device([
            measurement('charger/state', 'json_value', [
                'jsonPath' => '/cs',
            ]),
        ], 'vedirect_raw'),
    ]) === 0);

$settings = array_replace(HistoricalConfig::DEFAULTS, [
    'enabled' => true,
]);

$result = HistoricalEstimate::calculate(
    34,
    'realtime',
    $settings
);

check('Measurement count preserved',
    $result['measurements'] === 34);

check('Real-time default effective interval',
    $result['effectiveInterval'] === 60);

check('Real-time daily raw estimate',
    $result['rawPerDay'] === 48960);

check('Real-time retained raw estimate',
    $result['rawRetained'] === 1468800);

check('Hourly annual estimate',
    $result['hourlyPerYear'] === 297840);

check('Hourly retention estimate',
    $result['hourlyRetained'] === 297840);

check('Daily annual estimate',
    $result['dailyPerYear'] === 12410);

check('Indefinite daily retention represented by null',
    $result['dailyRetained'] === null);

$result = HistoricalEstimate::calculate(
    34,
    'standard',
    $settings
);

check('Standard mode uses approximate cron interval',
    $result['effectiveInterval'] === 300);

check('Standard mode daily estimate',
    $result['rawPerDay'] === 9792);

$result = HistoricalEstimate::calculate(
    34,
    'realtime',
    array_replace($settings, ['interval' => 5])
);

check('Five-second real-time estimate',
    $result['rawPerDay'] === 587520);

$result = HistoricalEstimate::calculate(
    34,
    'standard',
    array_replace($settings, ['interval' => 900])
);

check('Longer historical interval respected',
    $result['effectiveInterval'] === 900);

check('Fifteen-minute recording estimate',
    $result['rawPerDay'] === 3264);

$result = HistoricalEstimate::calculate(
    34,
    'realtime',
    array_replace($settings, ['dailyRetentionDays' => 365])
);

check('Finite daily retention estimate',
    $result['dailyRetained'] === 12410);

$result = HistoricalEstimate::calculate(
    34,
    'realtime',
    HistoricalConfig::DEFAULTS
);

check('Disabled recording preserves configured measurement count',
    $result['measurements'] === 34);

check('Disabled recording generates no new raw readings',
    $result['rawPerDay'] === 0);

check('Disabled recording generates no new hourly summaries',
    $result['hourlyPerYear'] === 0);

check('Disabled recording generates no new daily summaries',
    $result['dailyPerYear'] === 0);

foreach ([
    [-1, 'realtime'],
    [34, 'invalid'],
] as [$count, $mode]) {

    $rejected = false;

    try {
        HistoricalEstimate::calculate($count, $mode, $settings);
    } catch (\InvalidArgumentException $e) {
        $rejected = true;
    }

    check("Rejected invalid estimate: $count / $mode", $rejected);
}

echo "\n$passed passed, 0 failed.\n";
