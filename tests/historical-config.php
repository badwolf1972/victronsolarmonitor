<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../lib/Service/HistoricalSettingsProvider.php';


require_once __DIR__ .
    '/../lib/Service/HistoricalConfig.php';

require_once __DIR__ .
    '/../lib/Service/HistoricalSource.php';

use OCA\VictronSolarMonitor\Service\HistoricalConfig;
use OCA\VictronSolarMonitor\Service\HistoricalSource;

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

$defaults = HistoricalConfig::validate([]);

check(
    'Historical recording disabled by default',
    $defaults['enabled'] === false
);

check(
    'Default recording interval',
    $defaults['interval'] === 60
);

check(
    'Default raw retention',
    $defaults['rawRetentionDays'] === 30
);

check(
    'Default hourly retention',
    $defaults['hourlyRetentionDays'] === 365
);

check(
    'Indefinite daily retention',
    $defaults['dailyRetentionDays'] === 0
);

check(
    'Retained MQTT messages excluded by default',
    $defaults['includeRetained'] === false
);

check(
    'Custom recording interval accepted',
    HistoricalConfig::validate([
        'interval' => 300,
    ])['interval'] === 300
);

foreach ([
    ['interval' => 0],
    ['interval' => 17],
    ['rawRetentionDays' => -1],
    ['rawRetentionDays' => 366],
    ['hourlyRetentionDays' => 0],
    ['dailyRetentionDays' => -1],
    ['enabled' => 'yes'],
    ['includeRetained' => 1],
] as $invalid) {

    $rejected = false;

    try {
        HistoricalConfig::validate($invalid);
    } catch (\InvalidArgumentException $e) {
        $rejected = true;
    }

    check(
        'Rejected ' . json_encode($invalid),
        $rejected
    );
}

$broker = [
    'host' => 'mqtt.example.org',
    'port' => 1883,
    'username' => 'test',
    'password' => 'test-password',
    'tls' => false,
];

$identity = HistoricalSource::key($broker);

foreach ([
    'password' => 'different-password',
    'tls' => true,
    'host' => 'MQTT.EXAMPLE.ORG',
] as $field => $value) {

    $changed = $broker;
    $changed[$field] = $value;

    check(
        "Changed $field preserves source identity",
        HistoricalSource::key($changed) === $identity
    );
}

foreach ([
    'username' => 'different-user',
    'host' => 'other.example.org',
    'port' => 8883,
] as $field => $value) {

    $changed = $broker;
    $changed[$field] = $value;

    check(
        "Changed $field creates separate source",
        HistoricalSource::key($changed) !== $identity
    );
}

echo "\n$passed passed, $failed failed.\n";

exit($failed === 0 ? 0 : 1);
