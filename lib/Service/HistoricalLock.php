<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

final class HistoricalLock extends CollectionLock implements HistoricalWriteLock {

    protected const LOCK_PREFIX =
        'victronsolarmonitor_history';
}
