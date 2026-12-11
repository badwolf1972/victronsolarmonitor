<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

final class ConfigurationIdentity {

    private const CACHE_SCHEMA_VERSION = 2;

    public static function key(
        array $settings,
        array $devices
    ): string {

        return hash(
            'sha256',
            json_encode(
                [
                    self::CACHE_SCHEMA_VERSION,
                    $settings,
                    $devices,
                ],
                JSON_THROW_ON_ERROR
            )
        );
    }
}
