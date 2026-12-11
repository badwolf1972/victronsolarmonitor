<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

if (!in_array('--confirm-reset', $argv, true)) {

    throw new RuntimeException(
        'Explicit --confirm-reset argument required.'
    );
}

$connection = integrationConnection();

$allowed = [
    'oc_vsm_readings',
    'oc_vsm_hourly',
    'oc_vsm_daily',
    'oc_vsm_metrics',
    'oc_vsm_history_state',
];

$tables = $connection->fetchFirstColumn(
    'SELECT TABLE_NAME
     FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE()'
);

foreach ($tables as $table) {

    if (!in_array($table, $allowed, true)) {

        throw new RuntimeException(
            "Unexpected table in integration database: $table"
        );
    }
}

foreach ($allowed as $table) {

    $connection->executeStatement(
        'DROP TABLE IF EXISTS `' . $table . '`'
    );

    echo "[PASS] Removed integration table: $table\n";
}

$remaining = (int) $connection->fetchOne(
    'SELECT COUNT(*)
     FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE()'
);

if ($remaining !== 0) {

    throw new RuntimeException(
        'Integration database is not empty.'
    );
}

echo "[PASS] Isolated integration database reset completed.\n";

$connection->close();
