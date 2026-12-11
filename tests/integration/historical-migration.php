<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

use OCA\VictronSolarMonitor\Migration\Version000400Date20261211153700;

$connection = integrationConnection();

$db = new OC\DB\ConnectionAdapter($connection);

$schema = new OC\DB\SchemaWrapper($connection);

$output = new OC\Migration\NullOutput();

$migration = new Version000400Date20261211153700($db);

$expectedTables = [
    'vsm_metrics',
    'vsm_readings',
    'vsm_hourly',
    'vsm_daily',
    'vsm_history_state',
];

if ($schema->getTableNames() !== []) {
    throw new RuntimeException(
        'Migration test requires an empty test database.'
    );
}

echo "[PASS] Empty isolated database confirmed.\n";

$options = [
    'tablePrefix' => 'oc_',
];

$target = $migration->changeSchema(
    $output,
    static fn () => $schema,
    $options
);

if (!$target instanceof OC\DB\SchemaWrapper) {
    throw new RuntimeException(
        'Migration did not return a schema.'
    );
}

foreach ($expectedTables as $table) {

    if (!$target->hasTable($table)) {
        throw new RuntimeException(
            "Missing migration table: $table"
        );
    }

    echo "[PASS] Migration defines $table\n";
}

echo "\nGenerated migration SQL:\n\n";

echo $connection->migrateToSchema(
    $target->getWrappedSchema(),
    true
);

echo "\n[PASS] Migration SQL generated.\n";

if (!in_array('--apply', $argv, true)) {

    echo "\nDry run completed. No tables created.\n";

    $connection->close();

    exit(0);
}

$connection->migrateToSchema(
    $target->getWrappedSchema()
);

echo "[PASS] Migration schema applied.\n";

$actual = new OC\DB\SchemaWrapper($connection);

$migration->postSchemaChange(
    $output,
    static fn () => $actual,
    $options
);

echo "[PASS] Post-schema migration completed.\n";

foreach ($expectedTables as $table) {

    if (!$actual->hasTable($table)) {
        throw new RuntimeException(
            "Missing database table: $table"
        );
    }

    echo "[PASS] Database table exists: $table\n";
}

$guard = $connection->fetchOne(
    "SELECT state_value
     FROM oc_vsm_history_state
     WHERE state_key = ?",
    ['write_guard']
);

if ($guard === false || (int) $guard !== 0) {
    throw new RuntimeException(
        'Historical transaction guard not initialised.'
    );
}

echo "[PASS] Historical transaction guard initialised.\n";

echo "\nHistorical migration integration test passed.\n";

$connection->close();
