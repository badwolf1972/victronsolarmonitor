<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Db;

use OCP\IDBConnection;
use OCP\DB\QueryBuilder\IQueryBuilder;

final class HistoricalRollupRepository
    implements HistoricalRollupStore {

    public function __construct(
        private IDBConnection $db,
        private HistoricalTransactionGuard $guard
    ) {
    }

    public function getState(string $key): ?int {

        $qb = $this->db->getQueryBuilder();

        $qb->select('state_value')
            ->from('vsm_history_state')
            ->where(
                $qb->expr()->eq(
                    'state_key',
                    $qb->createNamedParameter($key)
                )
            );

        $result = $qb->executeQuery();

        try {

            $row = $result->fetchAssociative();

            return $row === false
                ? null
                : (int) $row['state_value'];

        } finally {

            $result->closeCursor();
        }
    }

    public function setState(
        string $key,
        int $value
    ): void {

        if (!$this->db->inTransaction()) {

            throw new \LogicException(
                'Historical progress updates require a transaction.'
            );
        }

        $exists = $this->getState($key) !== null;

        $qb = $this->db->getQueryBuilder();

        if ($exists) {

            $qb->update('vsm_history_state')
                ->where(
                    $qb->expr()->eq(
                        'state_key',
                        $qb->createNamedParameter($key)
                    )
                );

        } else {

            $qb->insert('vsm_history_state');
        }

        $values = [
            'state_value' => $qb->createNamedParameter(
                $value,
                IQueryBuilder::PARAM_INT
            ),
            'updated_at' => $qb->createNamedParameter(
                time(),
                IQueryBuilder::PARAM_INT
            ),
        ];

        if (!$exists) {

            $values['state_key'] =
                $qb->createNamedParameter($key);
        }

        foreach ($values as $column => $parameter) {

            if ($exists) {
                $qb->set($column, $parameter);
            } else {
                $qb->setValue($column, $parameter);
            }
        }

        $qb->executeStatement();
    }

    private function sourceTable(string $resolution): string {

        return match ($resolution) {

            'raw' => 'vsm_readings',
            'hourly' => 'vsm_hourly',
            'daily' => 'vsm_daily',

            default => throw new \InvalidArgumentException(
                'Invalid historical resolution.'
            ),
        };
    }

    public function earliestBucket(
        string $resolution
    ): ?int {

        $qb = $this->db->getQueryBuilder();

        $qb->select('bucket_start')
            ->from($this->sourceTable($resolution))
            ->orderBy('bucket_start', 'ASC')
            ->setMaxResults(1);

        $result = $qb->executeQuery();

        try {

            $row = $result->fetchAssociative();

            return $row === false
                ? null
                : (int) $row['bucket_start'];

        } finally {

            $result->closeCursor();
        }
    }

    public function nextBucket(
        string $resolution,
        int $from,
        int $before
    ): ?int {

        $qb = $this->db->getQueryBuilder();

        $qb->select('bucket_start')
            ->from($this->sourceTable($resolution))
            ->where(
                $qb->expr()->gte(
                    'bucket_start',
                    $qb->createNamedParameter(
                        $from,
                        IQueryBuilder::PARAM_INT
                    )
                )
            )
            ->andWhere(
                $qb->expr()->lt(
                    'bucket_start',
                    $qb->createNamedParameter(
                        $before,
                        IQueryBuilder::PARAM_INT
                    )
                )
            )
            ->orderBy('bucket_start', 'ASC')
            ->setMaxResults(1);

        $result = $qb->executeQuery();

        try {

            $row = $result->fetchAssociative();

            return $row === false
                ? null
                : (int) $row['bucket_start'];

        } finally {

            $result->closeCursor();
        }
    }

    public function metricsForPeriod(
        string $resolution,
        int $start,
        int $end,
        int $afterId = 0,
        int $limit = 100
    ): array {

        $qb = $this->db->getQueryBuilder();

        $qb->selectDistinct('metric_id')
            ->from($this->sourceTable($resolution))
            ->where(
                $qb->expr()->gte(
                    'bucket_start',
                    $qb->createNamedParameter(
                        $start,
                        IQueryBuilder::PARAM_INT
                    )
                )
            )
            ->andWhere(
                $qb->expr()->lt(
                    'bucket_start',
                    $qb->createNamedParameter(
                        $end,
                        IQueryBuilder::PARAM_INT
                    )
                )
            )
            ->andWhere(
                $qb->expr()->gt(
                    'metric_id',
                    $qb->createNamedParameter(
                        $afterId,
                        IQueryBuilder::PARAM_INT
                    )
                )
            )
            ->orderBy('metric_id', 'ASC')
            ->setMaxResults(max(1, min(100, $limit)));

        $result = $qb->executeQuery();

        $ids = [];

        try {

            while ($row = $result->fetchAssociative()) {
                $ids[] = (int) $row['metric_id'];
            }

        } finally {

            $result->closeCursor();
        }

        return $ids;
    }

    public function metricKind(int $metricId): string {

        $qb = $this->db->getQueryBuilder();

        $qb->select('metric_kind')
            ->from('vsm_metrics')
            ->where(
                $qb->expr()->eq(
                    'id',
                    $qb->createNamedParameter(
                        $metricId,
                        IQueryBuilder::PARAM_INT
                    )
                )
            );

        $result = $qb->executeQuery();

        try {

            $row = $result->fetchAssociative();

            if ($row === false) {

                throw new \RuntimeException(
                    'Historical metric not found.'
                );
            }

            return (string) $row['metric_kind'];

        } finally {

            $result->closeCursor();
        }
    }

    public function readings(
        string $resolution,
        int $metricId,
        int $start,
        int $end
    ): array {

        $qb = $this->db->getQueryBuilder();

        $qb->select('*')
            ->from($this->sourceTable($resolution))
            ->where(
                $qb->expr()->eq(
                    'metric_id',
                    $qb->createNamedParameter(
                        $metricId,
                        IQueryBuilder::PARAM_INT
                    )
                )
            )
            ->andWhere(
                $qb->expr()->gte(
                    'bucket_start',
                    $qb->createNamedParameter(
                        $start,
                        IQueryBuilder::PARAM_INT
                    )
                )
            )
            ->andWhere(
                $qb->expr()->lt(
                    'bucket_start',
                    $qb->createNamedParameter(
                        $end,
                        IQueryBuilder::PARAM_INT
                    )
                )
            )
            ->orderBy('bucket_start', 'ASC');

        $result = $qb->executeQuery();

        $rows = [];

        try {

            while ($row = $result->fetchAssociative()) {
                $rows[] = $row;
            }

        } finally {

            $result->closeCursor();
        }

        return $rows;
    }

    public function getCheckpoint(int $metricId): ?array {

        $qb = $this->db->getQueryBuilder();

        $qb->select('checkpoint_at', 'checkpoint_value')
            ->from('vsm_metrics')
            ->where(
                $qb->expr()->eq(
                    'id',
                    $qb->createNamedParameter(
                        $metricId,
                        IQueryBuilder::PARAM_INT
                    )
                )
            );

        $result = $qb->executeQuery();

        try {

            $row = $result->fetchAssociative();

            if ($row === false) {

                throw new \RuntimeException(
                    'Historical checkpoint metric not found.'
                );
            }

            if (
                $row['checkpoint_at'] === null &&
                $row['checkpoint_value'] === null
            ) {
                return null;
            }

            if (
                $row['checkpoint_at'] === null ||
                $row['checkpoint_value'] === null
            ) {

                throw new \RuntimeException(
                    'Incomplete historical counter checkpoint.'
                );
            }

            return [
                'recorded_at' => (int) $row['checkpoint_at'],
                'numeric_value' => (float) $row['checkpoint_value'],
            ];

        } finally {

            $result->closeCursor();
        }
    }

    public function saveCheckpoint(
        int $metricId,
        int $timestamp,
        float $value
    ): void {

        if (!$this->db->inTransaction()) {

            throw new \LogicException(
                'Checkpoint storage requires a transaction.'
            );
        }

        if ($timestamp <= 0 || !is_finite($value)) {

            throw new \InvalidArgumentException(
                'Invalid historical counter checkpoint.'
            );
        }

        $previous = $this->getCheckpoint($metricId);

        if (
            $previous !== null &&
            $timestamp <= $previous['recorded_at']
        ) {

            throw new \LogicException(
                'Historical counter checkpoint cannot move backwards.'
            );
        }

        $qb = $this->db->getQueryBuilder();

        $qb->update('vsm_metrics')
            ->set(
                'checkpoint_at',
                $qb->createNamedParameter(
                    $timestamp,
                    IQueryBuilder::PARAM_INT
                )
            )
            ->set(
                'checkpoint_value',
                $qb->createNamedParameter(
                    (string) $value,
                    IQueryBuilder::PARAM_STR
                )
            )
            ->where(
                $qb->expr()->eq(
                    'id',
                    $qb->createNamedParameter(
                        $metricId,
                        IQueryBuilder::PARAM_INT
                    )
                )
            );

        $qb->executeStatement();
    }

    public function transaction(callable $operation): mixed {

        if ($this->db->inTransaction()) {

            throw new \LogicException(
                'Nested historical transactions are unsupported.'
            );
        }

        $this->db->beginTransaction();

        try {

            $this->guard->acquire();

            $result = $operation();

            $this->db->commit();

            return $result;

        } catch (\Throwable $e) {

            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }

    public function saveSummary(
        string $resolution,
        int $metricId,
        int $bucket,
        array $summary
    ): void {

        if (!in_array(
            $resolution,
            ['hourly', 'daily'],
            true
        )) {

            throw new \InvalidArgumentException(
                'Invalid summary resolution.'
            );
        }

        if ((int) $summary['sample_count'] <= 0) {

            throw new \InvalidArgumentException(
                'Cannot store an empty historical summary.'
            );
        }

        $table = $this->sourceTable($resolution);

        $qb = $this->db->getQueryBuilder();

        $qb->delete($table)
            ->where(
                $qb->expr()->eq(
                    'metric_id',
                    $qb->createNamedParameter(
                        $metricId,
                        IQueryBuilder::PARAM_INT
                    )
                )
            )
            ->andWhere(
                $qb->expr()->eq(
                    'bucket_start',
                    $qb->createNamedParameter(
                        $bucket,
                        IQueryBuilder::PARAM_INT
                    )
                )
            );

        if (!$this->db->inTransaction()) {

            throw new \LogicException(
                'Summary storage requires a transaction.'
            );
        }

        $qb->executeStatement();

        $qb = $this->db->getQueryBuilder();

        $qb->insert($table);

        $integers = [
            'metric_id' => $metricId,
            'bucket_start' => $bucket,
            'sample_count' => $summary['sample_count'],
            'first_at' => $summary['first_at'],
            'last_at' => $summary['last_at'],
            'reset_count' => $summary['reset_count'],
            'gap_count' => $summary['gap_count'],
            'covered_seconds' => $summary['covered_seconds'],
            'transition_count' => $summary['transition_count'],
        ];

        foreach ($integers as $column => $value) {

            $qb->setValue(
                $column,
                $qb->createNamedParameter(
                    (int) $value,
                    IQueryBuilder::PARAM_INT
                )
            );
        }

        foreach ([
            'min_value',
            'max_value',
            'sum_value',
            'first_value',
            'last_value',
            'counter_delta',
            'unallocated_delta',
        ] as $column) {

            $value = $summary[$column];

            if ($value !== null) {

                if (!is_finite((float) $value)) {

                    throw new \InvalidArgumentException(
                        'Non-finite historical summary value.'
                    );
                }

                $value = (string) $value;
            }

            $qb->setValue(
                $column,
                $qb->createNamedParameter(
                    $value,
                    $value === null
                        ? IQueryBuilder::PARAM_NULL
                        : IQueryBuilder::PARAM_STR
                )
            );
        }

        $qb->executeStatement();
    }

}
