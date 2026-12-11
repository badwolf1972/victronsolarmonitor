<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Db;

use OCP\IDBConnection;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCA\VictronSolarMonitor\Service\HistoricalProgress;

final class HistoricalReadRepository {

    public function __construct(
        private IDBConnection $db,
        private HistoricalRollupRepository $rollup
    ) {
    }

    private function fetchRows($qb): array {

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

    private function metricColumns(): array {

        return [
            'id',
            'device',
            'label',
            'unit',
            'profile',
            'metric_kind',
            'created_at',
            'last_seen',
        ];
    }

    private function normaliseMetric(array $row): array {

        foreach (['id', 'created_at', 'last_seen'] as $key) {
            $row[$key] = (int) $row[$key];
        }

        return $row;
    }

    public function metrics(
        int $after = 0,
        int $limit = 200
    ): array {

        if ($after < 0 || $limit < 1 || $limit > 500) {
            throw new \InvalidArgumentException(
                'Invalid metric pagination.'
            );
        }

        $qb = $this->db->getQueryBuilder();

        $qb->select(...$this->metricColumns())
            ->from('vsm_metrics')
            ->where(
                $qb->expr()->gt(
                    'id',
                    $qb->createNamedParameter(
                        $after,
                        IQueryBuilder::PARAM_INT
                    )
                )
            )
            ->orderBy('id', 'ASC')
            ->setMaxResults($limit + 1);

        $rows = $this->fetchRows($qb);
        $more = count($rows) > $limit;

        if ($more) {
            array_pop($rows);
        }

        $rows = array_map(
            fn(array $row): array =>
                $this->normaliseMetric($row),
            $rows
        );

        return [
            'metrics' => $rows,
            'nextAfter' => $more
                ? $rows[count($rows) - 1]['id']
                : null,
        ];
    }

    public function metric(int $id): ?array {

        $qb = $this->db->getQueryBuilder();

        $qb->select(...$this->metricColumns())
            ->from('vsm_metrics')
            ->where(
                $qb->expr()->eq(
                    'id',
                    $qb->createNamedParameter(
                        $id,
                        IQueryBuilder::PARAM_INT
                    )
                )
            )
            ->setMaxResults(1);

        $rows = $this->fetchRows($qb);

        return $rows === []
            ? null
            : $this->normaliseMetric($rows[0]);
    }

    public function series(
        int $metricId,
        string $resolution,
        int $start,
        int $end,
        int $limit = 2000,
        int $after = 0
    ): array {

        $table = match ($resolution) {
            'raw' => 'vsm_readings',
            'hourly' => 'vsm_hourly',
            'daily' => 'vsm_daily',
            default => throw new \InvalidArgumentException(
                'Invalid historical resolution.'
            ),
        };

        $maxRange = match ($resolution) {
            'raw' => 31 * 86400,
            'hourly' => 366 * 86400,
            'daily' => 36600 * 86400,
        };

        if (
            $metricId < 1 ||
            $start < 1 ||
            $end <= $start ||
            $end - $start > $maxRange ||
            $limit < 1 ||
            $limit > 5000 ||
            $after < 0
        ) {
            throw new \InvalidArgumentException(
                'Invalid historical query range or pagination.'
            );
        }

        $duration = match ($resolution) {
            'hourly' => 3600,
            'daily' => 86400,
            default => 1,
        };

        if (
            $start % $duration !== 0 ||
            $end % $duration !== 0
        ) {
            throw new \InvalidArgumentException(
                'Summary ranges must align with UTC bucket boundaries.'
            );
        }

        $metric = $this->metric($metricId);

        if ($metric === null) {
            throw new \OutOfBoundsException(
                'Historical metric not found.'
            );
        }

        $completeBefore = null;

        if ($resolution !== 'raw') {
            $completeBefore = $this->rollup->getState(
                $resolution === 'hourly'
                    ? HistoricalProgress::HOURLY_CURSOR
                    : HistoricalProgress::DAILY_CURSOR
            );
        }

        $result = [
            'metric' => $metric,
            'resolution' => $resolution,
            'start' => $start,
            'end' => $end,
            'completeBefore' => $completeBefore,
            'points' => [],
            'nextAfter' => null,
        ];

        if ($resolution !== 'raw') {

            if ($completeBefore === null) {
                return $result;
            }

            $end = min($end, $completeBefore);

            if ($end <= $start) {
                return $result;
            }
        }

        $timeColumn = $resolution === 'raw'
            ? 'recorded_at'
            : 'bucket_start';

        $qb = $this->db->getQueryBuilder();

        if ($resolution === 'raw') {
            $qb->select(
                'recorded_at',
                'numeric_value'
            );
        } else {
            $qb->select(
                'bucket_start',
                'sample_count',
                'min_value',
                'max_value',
                'sum_value',
                'first_value',
                'last_value',
                'first_at',
                'last_at',
                'counter_delta',
                'reset_count',
                'gap_count',
                'covered_seconds',
                'transition_count',
                'unallocated_delta'
            );
        }

        $qb->from($table)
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
                    $timeColumn,
                    $qb->createNamedParameter(
                        $start,
                        IQueryBuilder::PARAM_INT
                    )
                )
            )
            ->andWhere(
                $qb->expr()->lt(
                    $timeColumn,
                    $qb->createNamedParameter(
                        $end,
                        IQueryBuilder::PARAM_INT
                    )
                )
            )
            ->andWhere(
                $qb->expr()->gt(
                    $timeColumn,
                    $qb->createNamedParameter(
                        $after,
                        IQueryBuilder::PARAM_INT
                    )
                )
            )
            ->orderBy($timeColumn, 'ASC')
            ->setMaxResults($limit + 1);

        $rows = $this->fetchRows($qb);

        if (count($rows) > $limit) {

            array_pop($rows);

            $result['nextAfter'] =
                (int) $rows[count($rows) - 1][$timeColumn];
        }

        foreach ($rows as $row) {

            if ($resolution === 'raw') {

                $result['points'][] = [
                    'timestamp' => (int) $row['recorded_at'],
                    'value' => (float) $row['numeric_value'],
                ];

                continue;
            }

            $count = (int) $row['sample_count'];
            $transitions = (int) $row['transition_count'];

            $result['points'][] = [
                'timestamp' => (int) $row['bucket_start'],
                'count' => $count,
                'min' => (float) $row['min_value'],
                'max' => (float) $row['max_value'],
                'average' => $count > 0
                    ? (float) $row['sum_value'] / $count
                    : null,
                'sum' => (float) $row['sum_value'],
                'first' => (float) $row['first_value'],
                'last' => (float) $row['last_value'],
                'firstAt' => (int) $row['first_at'],
                'lastAt' => (int) $row['last_at'],
                'counterDelta' =>
                    $row['counter_delta'] !== null &&
                    $transitions > 0
                        ? (float) $row['counter_delta']
                        : null,
                'resetCount' => (int) $row['reset_count'],
                'gapCount' => (int) $row['gap_count'],
                'coveredSeconds' => (int) $row['covered_seconds'],
                'transitionCount' => $transitions,
                'unallocatedDelta' =>
                    $row['unallocated_delta'] !== null
                        ? (float) $row['unallocated_delta']
                        : null,
            ];
        }

        return $result;
    }
}
