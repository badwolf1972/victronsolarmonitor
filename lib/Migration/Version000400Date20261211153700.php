<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version000400Date20261211153700 extends SimpleMigrationStep {

    public function __construct(
        private IDBConnection $db
    ) {
    }

    public function name(): string {
        return 'Create historical energy monitoring tables';
    }

    public function description(): string {
        return 'Create measurement metadata, raw readings, hourly and daily summaries.';
    }

    public function changeSchema(
        IOutput $output,
        Closure $schemaClosure,
        array $options
    ): ?ISchemaWrapper {

        $schema = $schemaClosure();

        if (!$schema->hasTable('vsm_metrics')) {

            $table = $schema->createTable('vsm_metrics');

            $table->addColumn('id', 'bigint', [
                'autoincrement' => true,
                'notnull' => true,
            ]);

            $table->addColumn('identity', 'string', [
                'length' => 64,
                'notnull' => true,
            ]);

            $table->addColumn('source_id', 'string', [
                'length' => 64,
                'notnull' => true,
            ]);

            $table->addColumn('device', 'text', [
                'notnull' => true,
            ]);

            $table->addColumn('topic', 'text', [
                'notnull' => true,
            ]);

            $table->addColumn('json_path', 'text', [
                'notnull' => false,
            ]);

            $table->addColumn('label', 'string', [
                'length' => 255,
                'notnull' => true,
            ]);

            $table->addColumn('unit', 'string', [
                'length' => 64,
                'notnull' => false,
            ]);

            $table->addColumn('profile', 'string', [
                'length' => 64,
                'notnull' => true,
            ]);

            $table->addColumn('format', 'string', [
                'length' => 32,
                'notnull' => true,
            ]);

            $table->addColumn('scale', 'float', [
                'notnull' => true,
            ]);

            $table->addColumn('metric_kind', 'string', [
                'length' => 32,
                'notnull' => true,
                'default' => 'gauge',
            ]);

            $table->addColumn('created_at', 'bigint', [
                'notnull' => true,
            ]);

            $table->addColumn('last_seen', 'bigint', [
                'notnull' => true,
            ]);

            $table->addColumn('checkpoint_at', 'bigint', [
                'notnull' => false,
            ]);

            $table->addColumn('checkpoint_value', 'float', [
                'notnull' => false,
            ]);

            $table->setPrimaryKey(['id']);

            $table->addIndex(
                ['source_id'],
                'vsm_metric_source'
            );

            $table->addUniqueIndex(
                ['identity'],
                'vsm_metric_identity'
            );
        }

        if (!$schema->hasTable('vsm_readings')) {

            $table = $schema->createTable('vsm_readings');

            $table->addColumn('id', 'bigint', [
                'autoincrement' => true,
                'notnull' => true,
            ]);

            $table->addColumn('metric_id', 'bigint', [
                'notnull' => true,
            ]);

            $table->addColumn('bucket_start', 'bigint', [
                'notnull' => true,
            ]);

            $table->addColumn('recorded_at', 'bigint', [
                'notnull' => true,
            ]);

            $table->addColumn('numeric_value', 'float', [
                'notnull' => true,
            ]);

            $table->setPrimaryKey(['id']);

            $table->addUniqueIndex(
                ['metric_id', 'bucket_start'],
                'vsm_raw_metric_bucket'
            );

            $table->addUniqueIndex(
                ['metric_id', 'recorded_at'],
                'vsm_raw_metric_timestamp'
            );

            $table->addIndex(
                ['bucket_start'],
                'vsm_raw_time'
            );
        }

        foreach (['hourly', 'daily'] as $resolution) {

            $name = 'vsm_' . $resolution;

            if ($schema->hasTable($name)) {
                continue;
            }

            $table = $schema->createTable($name);

            $table->addColumn('id', 'bigint', [
                'autoincrement' => true,
                'notnull' => true,
            ]);

            $table->addColumn('metric_id', 'bigint', [
                'notnull' => true,
            ]);

            $table->addColumn('bucket_start', 'bigint', [
                'notnull' => true,
            ]);

            $table->addColumn('sample_count', 'bigint', [
                'notnull' => true,
            ]);

            foreach ([
                'min_value',
                'max_value',
                'sum_value',
                'first_value',
                'last_value',
            ] as $column) {

                $table->addColumn($column, 'float', [
                    'notnull' => true,
                ]);
            }

            $table->addColumn('first_at', 'bigint', [
                'notnull' => true,
            ]);

            $table->addColumn('last_at', 'bigint', [
                'notnull' => true,
            ]);

            $table->addColumn('counter_delta', 'float', [
                'notnull' => false,
            ]);

            foreach ([
                'gap_count',
                'covered_seconds',
                'transition_count',
            ] as $column) {

                $table->addColumn($column, 'bigint', [
                    'notnull' => true,
                    'default' => 0,
                ]);
            }

            $table->addColumn('unallocated_delta', 'float', [
                'notnull' => false,
            ]);

            $table->addColumn('reset_count', 'integer', [
                'notnull' => true,
                'default' => 0,
            ]);

            $table->setPrimaryKey(['id']);

            $table->addUniqueIndex(
                ['metric_id', 'bucket_start'],
                'vsm_' . $resolution . '_metric_bucket'
            );

            $table->addIndex(
                ['bucket_start'],
                'vsm_' . $resolution . '_time'
            );
        }

        if (!$schema->hasTable('vsm_history_state')) {

            $table = $schema->createTable('vsm_history_state');

            $table->addColumn('state_key', 'string', [
                'length' => 64,
                'notnull' => true,
            ]);

            $table->addColumn('state_value', 'bigint', [
                'notnull' => true,
            ]);

            $table->addColumn('updated_at', 'bigint', [
                'notnull' => true,
            ]);

            $table->setPrimaryKey(['state_key']);
        }

        return $schema;
    }

    public function postSchemaChange(
        IOutput $output,
        Closure $schemaClosure,
        array $options
    ): void {

        $qb = $this->db->getQueryBuilder();

        $qb->select('state_key')
            ->from('vsm_history_state')
            ->where(
                $qb->expr()->eq(
                    'state_key',
                    $qb->createNamedParameter('write_guard')
                )
            );

        $result = $qb->executeQuery();

        try {

            $exists = $result->fetchAssociative() !== false;

        } finally {

            $result->closeCursor();
        }

        if ($exists) {
            return;
        }

        $qb = $this->db->getQueryBuilder();

        $qb->insert('vsm_history_state')
            ->setValue(
                'state_key',
                $qb->createNamedParameter('write_guard')
            )
            ->setValue(
                'state_value',
                $qb->createNamedParameter(0)
            )
            ->setValue(
                'updated_at',
                $qb->createNamedParameter(time())
            );

        $qb->executeStatement();
    }

}
