<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

use OCA\VictronSolarMonitor\Db\HistoricalRollupStore;

final class HistoricalRollup {

    public function __construct(
        private HistoricalRollupStore $repository
    ) {
    }

    public function run(
        int $now,
        int $maxOperations = 100,
        float $maxSeconds = 5.0
    ): array {

        if (
            $maxOperations < 1 ||
            $maxOperations > 1000 ||
            !is_finite($maxSeconds) ||
            $maxSeconds <= 0 ||
            $maxSeconds > 30
        ) {

            throw new \InvalidArgumentException(
                'Invalid historical processing limits.'
            );
        }

        $started = hrtime(true);

        $statistics = [
            'hourlyOperations' => 0,
            'dailyOperations' => 0,
            'operations' => 0,
        ];

        $hourlyPending = true;
        $dailyPending = true;

        while (
            $statistics['operations'] < $maxOperations &&
            (hrtime(true) - $started) / 1000000000 < $maxSeconds
        ) {

            if (!$hourlyPending && !$dailyPending) {
                break;
            }

            if ($hourlyPending) {

                $hourlyPending = $this->processHourly($now);

                if ($hourlyPending) {

                    $statistics['hourlyOperations']++;
                    $statistics['operations']++;

                    // Hourly progress may make another
                    // completed day eligible for aggregation.
                    $dailyPending = true;
                }
            }

            if (
                $statistics['operations'] >= $maxOperations ||
                (hrtime(true) - $started) / 1000000000 >= $maxSeconds
            ) {
                break;
            }

            if ($dailyPending) {

                $dailyPending = $this->processDaily($now);

                if ($dailyPending) {

                    $statistics['dailyOperations']++;
                    $statistics['operations']++;
                }
            }
        }

        $statistics['elapsedMs'] = (int) round(
            (hrtime(true) - $started) / 1000000
        );

        return $statistics;
    }

    public function processHourly(int $now): bool {

        return $this->repository->transaction(
            function () use ($now): bool {

                return $this->processPeriod(
                    'raw',
                    'hourly',
                    HistoricalTime::HOUR,
                    HistoricalTime::hourlyCutoff($now),
                    HistoricalProgress::HOURLY_CURSOR,
                    HistoricalProgress::HOURLY_METRIC_CURSOR
                );
            }
        );
    }

    public function processDaily(int $now): bool {

        return $this->repository->transaction(
            function () use ($now): bool {

                $hourlyCursor = $this->repository->getState(
                    HistoricalProgress::HOURLY_CURSOR
                );

                if ($hourlyCursor === null) {
                    return false;
                }

                $cutoff = min(
                    HistoricalTime::dailyCutoff($now),
                    HistoricalTime::day($hourlyCursor)
                );

                return $this->processPeriod(
                    'hourly',
                    'daily',
                    HistoricalTime::DAY,
                    $cutoff,
                    HistoricalProgress::DAILY_CURSOR,
                    HistoricalProgress::DAILY_METRIC_CURSOR
                );
            }
        );
    }

    private function processPeriod(
        string $source,
        string $destination,
        int $duration,
        int $cutoff,
        string $cursorKey,
        string $metricCursorKey
    ): bool {

        $cursor = $this->repository->getState(
            $cursorKey
        );

        $afterId = $this->repository->getState(
            $metricCursorKey
        ) ?? 0;

        if ($cursor === null) {

            $earliest = $this->repository->earliestBucket(
                $source
            );

            if ($earliest === null) {
                return false;
            }

            $cursor = HistoricalTime::bucket(
                $earliest,
                $duration
            );
        }

        if ($cursor >= $cutoff) {
            return false;
        }

        if ($afterId === 0) {

            $next = $this->repository->nextBucket(
                $source,
                $cursor,
                $cutoff
            );

            if ($next === null) {

                $this->repository->setState(
                    $cursorKey,
                    $cutoff
                );

                if ($destination === 'hourly') {

                    $this->repository->setState(
                        HistoricalProgress::HOURLY_SEALED_BEFORE,
                        $cutoff
                    );
                }

                return true;
            }

            $cursor = HistoricalTime::bucket(
                $next,
                $duration
            );
        }

        $end = $cursor + $duration;

        if ($end > $cutoff) {
            return false;
        }

        $this->repository->setState(
            $cursorKey,
            $cursor
        );

        if ($destination === 'hourly') {

            $this->repository->setState(
                HistoricalProgress::HOURLY_SEALED_BEFORE,
                $end
            );
        }

        $metrics = $this->repository->metricsForPeriod(
            $source,
            $cursor,
            $end,
            $afterId,
            1
        );

        if ($metrics === []) {

            $this->repository->setState(
                $cursorKey,
                $end
            );

            $this->repository->setState(
                $metricCursorKey,
                0
            );

            return true;
        }

        $metricId = $metrics[0];

        $kind = $this->repository->metricKind(
            $metricId
        );

        $rows = $this->repository->readings(
            $source,
            $metricId,
            $cursor,
            $end
        );

        if ($source === 'raw') {

            $previous = $kind === 'counter'
                ? $this->repository->getCheckpoint(
                    $metricId
                )
                : null;

            if (
                $previous !== null &&
                $previous['recorded_at'] >= $cursor
            ) {

                throw new \LogicException(
                    'Historical checkpoint overlaps current period.'
                );
            }

            $summary = HistoricalAggregator::summarise(
                $rows,
                $kind,
                $previous
            );

        } else {

            $summary = HistoricalAggregator::merge(
                $rows,
                $kind
            );
        }

        if ($summary === null) {

            throw new \RuntimeException(
                'Historical measurement has no source readings.'
            );
        }

        $this->repository->saveSummary(
            $destination,
            $metricId,
            $cursor,
            $summary
        );

        if (
            $destination === 'hourly' &&
            $kind === 'counter'
        ) {

            $this->repository->saveCheckpoint(
                $metricId,
                (int) $summary['last_at'],
                (float) $summary['last_value']
            );
        }

        $this->repository->setState(
            $metricCursorKey,
            $metricId
        );

        return true;
    }
}
