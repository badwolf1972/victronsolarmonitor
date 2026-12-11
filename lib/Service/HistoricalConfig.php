<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

use OCP\IConfig;
use OCP\IAppConfig;

final class HistoricalConfig implements HistoricalSettingsProvider {

    private const APP_ID = 'victronsolarmonitor';
    private const CONFIG_KEY = 'historical_config';

    public const DEFAULTS = [
        'enabled' => false,
        'interval' => 60,
        'rawRetentionDays' => 30,
        'hourlyRetentionDays' => 365,
        'dailyRetentionDays' => 0,
        'includeRetained' => false,
    ];

    public function __construct(
        private IConfig $config,
        private IAppConfig $appConfig
    ) {
    }

    public function get(): array {

        $this->appConfig->clearCache(true);

        $stored = $this->config->getAppValue(
            self::APP_ID,
            self::CONFIG_KEY,
            '{}'
        );

        $decoded = json_decode(
            $stored,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        if (!is_array($decoded)) {
            throw new \InvalidArgumentException(
                'Invalid historical configuration.'
            );
        }

        return self::validate(
            array_replace(self::DEFAULTS, $decoded)
        );
    }

    public function save(array $settings): array {

        $validated = self::validate(
            array_replace($this->get(), $settings)
        );

        $this->config->setAppValue(
            self::APP_ID,
            self::CONFIG_KEY,
            json_encode(
                $validated,
                JSON_THROW_ON_ERROR
            )
        );

        return $validated;
    }

    public static function validate(array $settings): array {

        $settings = array_replace(
            self::DEFAULTS,
            $settings
        );

        foreach (['enabled', 'includeRetained'] as $key) {

            if (!is_bool($settings[$key])) {
                throw new \InvalidArgumentException(
                    'Invalid historical setting: ' . $key
                );
            }
        }

        if (!in_array(
            $settings['interval'],
            [5, 10, 15, 30, 60, 120, 300, 600, 900],
            true
        )) {
            throw new \InvalidArgumentException(
                'Invalid historical recording interval.'
            );
        }

        $limits = [
            'rawRetentionDays' => [1, 365],
            'hourlyRetentionDays' => [1, 3650],
            'dailyRetentionDays' => [0, 36500],
        ];

        foreach ($limits as $key => [$min, $max]) {

            $value = $settings[$key];

            if (
                !is_int($value) ||
                $value < $min ||
                $value > $max
            ) {
                throw new \InvalidArgumentException(
                    'Invalid historical retention: ' . $key
                );
            }
        }

        return array_intersect_key(
            $settings,
            self::DEFAULTS
        );
    }
}
