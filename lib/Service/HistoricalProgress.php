<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

final class HistoricalProgress {

    public const HOURLY_CURSOR = 'hourly_cursor';

    public const HOURLY_METRIC_CURSOR = 'hourly_metric_cursor';

    public const HOURLY_SEALED_BEFORE = 'hourly_sealed_before';

    public const DAILY_CURSOR = 'daily_cursor';

    public const DAILY_METRIC_CURSOR = 'daily_metric_cursor';
}
