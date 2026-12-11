<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

final class HistoricalMetricKind {

    public static function classify(array $reading): string {

        $topic = strtolower($reading['topic'] ?? '');
        $profile = $reading['profile'] ?? 'generic';
        $unit = strtolower(trim($reading['unit'] ?? ''));
        $path = $reading['jsonPath'] ?? '';

        $parts = explode('/', $topic);
        $key = end($parts);

        if ($path !== '' && $path !== '/value') {

            $parts = explode('/', $path);

            $key = strtolower(
                str_replace(
                    ['~1', '~0'],
                    ['/', '~'],
                    end($parts)
                )
            );
        }

        $energyUnit = in_array(
            $unit,
            ['wh', 'kwh', 'mwh'],
            true
        );

        if (
            in_array(
                $profile,
                ['vedirect_raw', 'vedirect_converted'],
                true
            )
        ) {

            if ($energyUnit && $key === 'h19') {
                return 'counter';
            }

            if ($energyUnit && $key === 'h20') {
                return 'period_counter';
            }
        }

        if ($energyUnit) {

            if (in_array($key, [
                'energy_charged_kwh',
                'energy_discharged_kwh',
                'yield_total_kwh',
                'energy_total_kwh',
                'total_energy_kwh',
                'energy_import_kwh',
                'energy_export_kwh',
            ], true)) {

                return 'counter';
            }

            if (in_array($key, [
                'yield_today_kwh',
                'energy_today_kwh',
                'daily_energy_kwh',
            ], true)) {

                return 'period_counter';
            }

            if ($profile === 'venus') {

                if (str_ends_with(
                    $topic,
                    '/history/daily/0/yield'
                )) {
                    return 'period_counter';
                }
            }
        }

        return 'gauge';
    }
}
