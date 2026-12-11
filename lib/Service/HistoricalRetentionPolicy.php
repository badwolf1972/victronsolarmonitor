<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

final class HistoricalRetentionPolicy {

    public static function cutoffs(
        int $now,
        array $settings,
        ?int $hourlyCursor,
        ?int $dailyCursor
    ): array {

        $raw = HistoricalTime::retentionCutoff(
            $now,
            $settings['rawRetentionDays']
        );

        $hourly = HistoricalTime::retentionCutoff(
            $now,
            $settings['hourlyRetentionDays']
        );

        $daily = HistoricalTime::retentionCutoff(
            $now,
            $settings['dailyRetentionDays']
        );

        return [
            'raw' => self::protectedCutoff(
                $raw,
                $hourlyCursor
            ),

            'hourly' => self::protectedCutoff(
                $hourly,
                $dailyCursor
            ),

            'daily' => self::protectedCutoff(
                $daily,
                $dailyCursor
            ),
        ];
    }

    private static function protectedCutoff(
        ?int $retention,
        ?int $progress
    ): ?int {

        if ($retention === null || $progress === null) {
            return null;
        }

        $cutoff = min($retention, $progress);

        return $cutoff > 0 ? $cutoff : null;
    }
}
