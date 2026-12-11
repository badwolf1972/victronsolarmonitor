<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

interface HistoricalSettingsProvider {

    public function get(): array;
}
