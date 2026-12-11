<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../lib/Service/HistoricalMetricKind.php';

use OCA\VictronSolarMonitor\Service\HistoricalMetricKind;

$tests = [
    ['Battery voltage', 'generic',
        'battery/voltage', '', 'V', 'gauge'],

    ['Battery current', 'generic',
        'battery/current', '', 'A', 'gauge'],

    ['Battery power', 'generic',
        'battery/power', '', 'W', 'gauge'],

    ['Battery SOC', 'generic',
        'battery/soc', '', '%', 'gauge'],

    ['JSON battery voltage', 'generic',
        'battery/state', '/voltage', 'V', 'gauge'],

    ['VE.Direct lifetime solar yield', 'vedirect_raw',
        'victron/solar/H19', '', 'kWh', 'counter'],

    ['VE.Direct converted lifetime yield', 'vedirect_converted',
        'victron/solar/h19', '', 'kWh', 'counter'],

    ['VE.Direct daily solar yield', 'vedirect_converted',
        'victron/solar/h20', '', 'kWh', 'period_counter'],

    ['Yesterday solar yield', 'vedirect_converted',
        'victron/solar/h22', '', 'kWh', 'gauge'],

    ['Lifetime charged energy', 'generic',
        'battery/energy_charged_kwh', '', 'kWh', 'counter'],

    ['Lifetime discharged energy', 'generic',
        'battery/energy_discharged_kwh', '', 'kWh', 'counter'],

    ['JSON lifetime energy', 'generic',
        'battery/state', '/energy_charged_kwh', 'kWh', 'counter'],

    ['Generic daily energy', 'generic',
        'solar/yield_today_kwh', '', 'kWh', 'period_counter'],

    ['Venus daily solar yield', 'venus',
        'N/test/solarcharger/0/History/Daily/0/Yield',
        '/value', 'kWh', 'period_counter'],

    ['Unknown energy measurement', 'generic',
        'test/energy', '', 'kWh', 'gauge'],

    ['Incorrect energy unit', 'generic',
        'test/energy_total_kwh', '', 'W', 'gauge'],

    ['Generic H19 not assumed to be Victron', 'generic',
        'test/h19', '', 'kWh', 'gauge'],
];

$passed = 0;
$failed = 0;

foreach ($tests as [
    $name,
    $profile,
    $topic,
    $path,
    $unit,
    $expected
]) {

    $actual = HistoricalMetricKind::classify([
        'profile' => $profile,
        'topic' => $topic,
        'jsonPath' => $path,
        'unit' => $unit,
    ]);

    if ($actual === $expected) {

        $passed++;
        echo "[PASS] $name\n";

    } else {

        $failed++;
        echo "[FAIL] $name: expected $expected, got $actual\n";
    }
}

echo "\n$passed passed, $failed failed.\n";

exit($failed === 0 ? 0 : 1);
