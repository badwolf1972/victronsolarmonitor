<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

final class HistoricalIdentity {

    private const IDENTITY_VERSION = 2;

    public static function key(
        array $reading,
        string $sourceId
    ): string {

        return hash(
            'sha256',
            json_encode(
                [
                    self::IDENTITY_VERSION,
                    $sourceId,
                    $reading['device'],
                    $reading['topic'],
                    $reading['jsonPath'] ?? '',
                    $reading['profile'] ?? 'generic',
                    $reading['format'] ?? 'numeric',
                    (float) ($reading['scale'] ?? 1),
                    $reading['unit'] ?? '',
                    HistoricalMetricKind::classify($reading),
                ],
                JSON_THROW_ON_ERROR
            )
        );
    }
}
