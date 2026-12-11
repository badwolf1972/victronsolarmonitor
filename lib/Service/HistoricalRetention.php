<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

use OCA\VictronSolarMonitor\Db\HistoricalRetentionStore;

final class HistoricalRetention {

    public function __construct(
        private HistoricalRetentionStore $repository
    ) {
    }

    public function run(
        int $now,
        array $settings,
        int $batchSize = 500,
        int $maxBatches = 20,
        float $maxSeconds = 5.0
    ): array {

        if (
            $batchSize < 1 ||
            $batchSize > 1000 ||
            $maxBatches < 1 ||
            $maxBatches > 100 ||
            !is_finite($maxSeconds) ||
            $maxSeconds <= 0 ||
            $maxSeconds > 30
        ) {

            throw new \InvalidArgumentException(
                'Invalid historical retention limits.'
            );
        }

        $started = hrtime(true);

        $statistics = [
            'rawDeleted' => 0,
            'hourlyDeleted' => 0,
            'dailyDeleted' => 0,
            'totalDeleted' => 0,
            'batches' => 0,
            'elapsedMs' => 0,
        ];

        if (($settings['enabled'] ?? false) !== true) {
            return $statistics;
        }

        $pending = [
            'raw' => true,
            'hourly' => true,
            'daily' => true,
        ];

        while (in_array(true, $pending, true)) {

            foreach ($pending as $resolution => $active) {

                if (!$active) {
                    continue;
                }

                if (
                    $statistics['batches'] >= $maxBatches ||
                    (hrtime(true) - $started) / 1000000000
                        >= $maxSeconds
                ) {
                    break 2;
                }

                $deleted = $this->repository->deleteExpired(
                    $resolution,
                    $now,
                    $settings,
                    $batchSize
                );

                $statistics[$resolution . 'Deleted'] += $deleted;
                $statistics['totalDeleted'] += $deleted;
                $statistics['batches']++;

                if ($deleted < $batchSize) {
                    $pending[$resolution] = false;
                }
            }
        }

        $statistics['elapsedMs'] = (int) round(
            (hrtime(true) - $started) / 1000000
        );

        return $statistics;
    }
}
