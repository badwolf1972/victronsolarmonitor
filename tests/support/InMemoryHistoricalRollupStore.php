<?php

declare(strict_types=1);

use OCA\VictronSolarMonitor\Db\HistoricalRollupStore;

final class InMemoryHistoricalRollupStore
    implements HistoricalRollupStore {

    public array $state = [];

    public array $data = [
        'raw' => [],
        'hourly' => [],
        'daily' => [],
    ];

    public array $kinds = [];

    public array $checkpoints = [];

    public bool $failNextCheckpoint = false;

    private bool $inTransaction = false;

    public function transaction(callable $operation): mixed {

        if ($this->inTransaction) {
            throw new LogicException('Nested transaction.');
        }

        $backup = [
            $this->state,
            $this->data,
            $this->checkpoints,
        ];

        $this->inTransaction = true;

        try {

            return $operation();

        } catch (Throwable $e) {

            [
                $this->state,
                $this->data,
                $this->checkpoints,
            ] = $backup;

            throw $e;

        } finally {

            $this->inTransaction = false;
        }
    }

    private function requireTransaction(): void {

        if (!$this->inTransaction) {
            throw new LogicException('Transaction required.');
        }
    }

    public function getState(string $key): ?int {

        return $this->state[$key] ?? null;
    }

    public function setState(string $key, int $value): void {

        $this->requireTransaction();

        $this->state[$key] = $value;
    }

    public function earliestBucket(string $resolution): ?int {

        $rows = $this->data[$resolution];

        return $rows === []
            ? null
            : min(array_column($rows, 'bucket_start'));
    }

    public function nextBucket(
        string $resolution,
        int $from,
        int $before
    ): ?int {

        $buckets = [];

        foreach ($this->data[$resolution] as $row) {

            $bucket = $row['bucket_start'];

            if ($bucket >= $from && $bucket < $before) {
                $buckets[] = $bucket;
            }
        }

        return $buckets === [] ? null : min($buckets);
    }

    public function metricsForPeriod(
        string $resolution,
        int $start,
        int $end,
        int $afterId = 0,
        int $limit = 100
    ): array {

        $ids = [];

        foreach ($this->data[$resolution] as $row) {

            if (
                $row['bucket_start'] >= $start &&
                $row['bucket_start'] < $end &&
                $row['metric_id'] > $afterId
            ) {
                $ids[] = $row['metric_id'];
            }
        }

        $ids = array_values(array_unique($ids));

        sort($ids, SORT_NUMERIC);

        return array_slice($ids, 0, $limit);
    }

    public function metricKind(int $metricId): string {

        return $this->kinds[$metricId];
    }

    public function readings(
        string $resolution,
        int $metricId,
        int $start,
        int $end
    ): array {

        $rows = array_values(array_filter(
            $this->data[$resolution],
            static fn(array $row): bool =>
                $row['metric_id'] === $metricId &&
                $row['bucket_start'] >= $start &&
                $row['bucket_start'] < $end
        ));

        usort(
            $rows,
            static fn(array $a, array $b): int =>
                $a['bucket_start'] <=> $b['bucket_start']
        );

        return $rows;
    }

    public function getCheckpoint(int $metricId): ?array {

        return $this->checkpoints[$metricId] ?? null;
    }

    public function saveCheckpoint(
        int $metricId,
        int $timestamp,
        float $value
    ): void {

        $this->requireTransaction();

        if ($this->failNextCheckpoint) {

            $this->failNextCheckpoint = false;

            throw new RuntimeException(
                'Simulated checkpoint failure.'
            );
        }

        $previous = $this->getCheckpoint($metricId);

        if (
            $previous !== null &&
            $timestamp <= $previous['recorded_at']
        ) {
            throw new LogicException('Checkpoint regression.');
        }

        $this->checkpoints[$metricId] = [
            'recorded_at' => $timestamp,
            'numeric_value' => $value,
        ];
    }

    public function saveSummary(
        string $resolution,
        int $metricId,
        int $bucket,
        array $summary
    ): void {

        $this->requireTransaction();

        $key = $metricId . ':' . $bucket;

        $this->data[$resolution][$key] = array_merge(
            $summary,
            [
                'metric_id' => $metricId,
                'bucket_start' => $bucket,
            ]
        );
    }

    public function addRaw(
        int $metricId,
        int $timestamp,
        float $value
    ): void {

        $this->data['raw'][] = [
            'metric_id' => $metricId,
            'bucket_start' => intdiv($timestamp, 60) * 60,
            'recorded_at' => $timestamp,
            'numeric_value' => $value,
        ];
    }
}
