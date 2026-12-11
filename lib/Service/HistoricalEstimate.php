<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

final class HistoricalEstimate {

    public static function countMeasurements(array $devices): int {

        $count = 0;

        foreach ($devices as $device) {

            if (empty($device['enabled'])) {
                continue;
            }

            $profile = $device['profile'] ?? 'generic';

            foreach ($device['measurements'] ?? [] as $measurement) {

                if (empty($measurement['enabled'])) {
                    continue;
                }

                $format = $measurement['format'] ?? 'numeric';

                if (!in_array(
                    $format,
                    ['numeric', 'json_value'],
                    true
                )) {
                    continue;
                }

                $parts = explode(
                    '/',
                    $measurement['topic'] ?? ''
                );

                $key = strtolower((string) end($parts));

                $path = MeasurementIdentity::path($measurement);

                if ($path !== '' && $path !== '/value') {

                    $segments = explode('/', $path);

                    $key = strtolower(str_replace(
                        ['~1', '~0'],
                        ['/', '~'],
                        (string) end($segments)
                    ));
                }

                $decodedStatus =
                    in_array(
                        $profile,
                        ['vedirect_raw', 'vedirect_converted'],
                        true
                    ) &&
                    in_array($key, ['cs', 'mppt', 'err'], true) &&
                    ($measurement['unit'] ?? '') === '' &&
                    (float) ($measurement['scale'] ?? 1) === 1.0;

                if ($decodedStatus) {
                    continue;
                }

                $count++;
            }
        }

        return $count;
    }

    public static function calculate(
        int $measurements,
        string $mode,
        array $settings
    ): array {

        if ($measurements < 0) {
            throw new \InvalidArgumentException(
                'Invalid measurement count.'
            );
        }

        if (!in_array($mode, ['standard', 'realtime'], true)) {
            throw new \InvalidArgumentException(
                'Invalid collection mode.'
            );
        }

        $settings = HistoricalConfig::validate($settings);

        $collectionInterval = $mode === 'realtime' ? 5 : 300;

        $effectiveInterval = max(
            $collectionInterval,
            $settings['interval']
        );

        $active = $settings['enabled'] ? $measurements : 0;

        $rawPerDay = (int) ceil(
            86400 / $effectiveInterval
        ) * $active;

        return [
            'measurements' => $measurements,
            'mode' => $mode,
            'effectiveInterval' => $effectiveInterval,
            'rawPerDay' => $rawPerDay,
            'rawRetained' =>
                $rawPerDay * $settings['rawRetentionDays'],
            'hourlyPerYear' => $active * 24 * 365,
            'hourlyRetained' =>
                $active * 24 * $settings['hourlyRetentionDays'],
            'dailyPerYear' => $active * 365,
            'dailyRetained' =>
                $settings['dailyRetentionDays'] === 0
                    ? null
                    : $active * $settings['dailyRetentionDays'],
        ];
    }
}
