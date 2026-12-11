<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

final class HistoricalTime {

    public const HOUR = 3600;

    public const DAY = 86400;

    public const SETTLE_DELAY = 300;

    public static function bucket(
        int $timestamp,
        int $interval
    ): int {

        if ($timestamp < 0 || $interval <= 0) {

            throw new \InvalidArgumentException(
                'Invalid historical time bucket.'
            );
        }

        return intdiv($timestamp, $interval) * $interval;
    }

    public static function hour(int $timestamp): int {

        return self::bucket($timestamp, self::HOUR);
    }

    public static function day(int $timestamp): int {

        return self::bucket($timestamp, self::DAY);
    }

    public static function hourlyCutoff(int $now): int {

        return self::hour(
            max(0, $now - self::SETTLE_DELAY)
        );
    }

    public static function dailyCutoff(int $now): int {

        return self::day(
            max(0, $now - self::SETTLE_DELAY)
        );
    }

    public static function retentionCutoff(
        int $now,
        int $days
    ): ?int {

        if ($days < 0 || $days > 36500) {

            throw new \InvalidArgumentException(
                'Invalid historical retention period.'
            );
        }

        if ($days === 0) {
            return null;
        }

        return self::day(
            max(0, $now - ($days * self::DAY))
        );
    }
}
