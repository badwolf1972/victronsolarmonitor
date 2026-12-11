<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Db;

interface HistoricalRetentionStore {

    public function deleteExpired(
        string $resolution,
        int $now,
        array $settings,
        int $limit = 500
    ): int;
}
