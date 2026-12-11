<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Db;

interface HistoricalRollupStore {

    public function transaction(callable $operation): mixed;

    public function getState(string $key): ?int;

    public function setState(string $key, int $value): void;

    public function earliestBucket(string $resolution): ?int;

    public function nextBucket(
        string $resolution,
        int $from,
        int $before
    ): ?int;

    public function metricsForPeriod(
        string $resolution,
        int $start,
        int $end,
        int $afterId = 0,
        int $limit = 100
    ): array;

    public function metricKind(int $metricId): string;

    public function readings(
        string $resolution,
        int $metricId,
        int $start,
        int $end
    ): array;

    public function getCheckpoint(int $metricId): ?array;

    public function saveCheckpoint(
        int $metricId,
        int $timestamp,
        float $value
    ): void;

    public function saveSummary(
        string $resolution,
        int $metricId,
        int $bucket,
        array $summary
    ): void;
}
