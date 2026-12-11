<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

interface HistoricalWriteLock {

    public function acquire(): ?string;

    public function release(string $token): void;
}
