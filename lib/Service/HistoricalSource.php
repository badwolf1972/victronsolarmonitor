<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

final class HistoricalSource {

    public static function key(array $settings): string {

        return hash(
            'sha256',
            json_encode(
                [
                    2,
                    strtolower(trim(
                        (string) $settings['host']
                    )),
                    (int) $settings['port'],
                    (string) ($settings['username'] ?? ''),
                ],
                JSON_THROW_ON_ERROR
            )
        );
    }
}
