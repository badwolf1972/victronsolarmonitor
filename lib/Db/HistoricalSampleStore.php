<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Db;

interface HistoricalSampleStore {

    public function store(array $samples): array;
}
