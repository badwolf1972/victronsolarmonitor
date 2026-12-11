<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

use OCP\IConfig;

class DeviceConfig {

    private const APP_ID = 'victronsolarmonitor';
    private const CONFIG_KEY = 'monitored_devices';

    public function __construct(
        private IConfig $config
    ) {
    }

    public function get(): array {
        return json_decode(
            $this->config->getAppValue(
                self::APP_ID,
                self::CONFIG_KEY,
                '[]'
            ),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    public function save(array $devices): array {

        if (count($devices) > 100) {
            throw new \InvalidArgumentException(
                'A maximum of 100 devices is supported.'
            );
        }

        $validated = [];
        $prefixes = [];

        foreach ($devices as $device) {

            if (!is_array($device)) {
                throw new \InvalidArgumentException(
                    'Invalid device configuration.'
                );
            }

            $prefix = trim((string) ($device['prefix'] ?? ''));
            $name = trim((string) ($device['name'] ?? ''));
            $type = trim((string) ($device['type'] ?? 'Unknown'));
            $source = trim((string) ($device['source'] ?? 'Custom MQTT'));

            if (
                $prefix === '' ||
                strlen($prefix) > 1024 ||
                preg_match('/[\x00-\x1F#+]/', $prefix) ||
                $name === '' ||
                strlen($name) > 100 ||
                strlen($type) > 100 ||
                strlen($source) > 100
            ) {
                throw new \InvalidArgumentException(
                    'Invalid device name or topic prefix.'
                );
            }

            if (isset($prefixes[$prefix])) {
                throw new \InvalidArgumentException(
                    'Duplicate device prefix.'
                );
            }

            $prefixes[$prefix] = true;

            $profile = (string) ($device['profile'] ?? 'generic');

            if (!in_array($profile, [
                'generic',
                'venus',
                'vedirect_raw',
                'vedirect_converted',
            ], true)) {
                throw new \InvalidArgumentException(
                    'Invalid measurement profile.'
                );
            }

            $measurements = $device['measurements'] ?? [];

            if (
                !is_array($measurements) ||
                count($measurements) > 200
            ) {
                throw new \InvalidArgumentException(
                    'Invalid measurement configuration.'
                );
            }

            $mapped = [];
            $topics = [];

            foreach ($measurements as $measurement) {

                if (!is_array($measurement)) {
                    throw new \InvalidArgumentException(
                        'Invalid measurement.'
                    );
                }

                $topic = (string) ($measurement['topic'] ?? '');
                $label = trim((string) ($measurement['label'] ?? ''));
                $unit = trim((string) ($measurement['unit'] ?? ''));
                $format = (string) ($measurement['format'] ?? 'numeric');
                $scale = $measurement['scale'] ?? 1;

                if (
                    $topic === '' ||
                    strlen($topic) > 1024 ||
                    preg_match('/[\x00-\x1F#+]/', $topic) ||
                    (
                        $topic !== $prefix &&
                        !str_starts_with($topic, $prefix . '/')
                    ) ||
                    $label === '' ||
                    strlen($label) > 100 ||
                    strlen($unit) > 20 ||
                    !is_numeric($scale) ||
                    !is_finite((float) $scale) ||
                    !in_array(
                        $format,
                        ['numeric', 'json_value', 'text', 'json_text'],
                        true
                    )
                ) {
                    throw new \InvalidArgumentException(
                        'Invalid measurement mapping.'
                    );
                }

                $jsonPath = '';

                if (in_array(
                    $format,
                    ['json_value', 'json_text'],
                    true
                )) {
                    $jsonPath = $measurement['jsonPath'] ?? '/value';

                    if (
                        !is_string($jsonPath) ||
                        !MeasurementIdentity::validPath($jsonPath)
                    ) {
                        throw new \InvalidArgumentException(
                            'Invalid JSON extraction path.'
                        );
                    }
                }

                $identity = MeasurementIdentity::key(
                    $prefix,
                    $topic,
                    $jsonPath
                );

                if (isset($topics[$identity])) {
                    throw new \InvalidArgumentException(
                        'Duplicate measurement mapping.'
                    );
                }

                $topics[$identity] = true;

                $mapped[] = [
                    'topic' => $topic,
                    'label' => $label,
                    'unit' => $unit,
                    'scale' => (float) $scale,
                    'format' => $format,
                    'jsonPath' => $jsonPath,
                    'protected' => (bool) (
                        $measurement['protected'] ?? true
                    ),
                    'enabled' => (bool) (
                        $measurement['enabled'] ?? true
                    ),
                ];
            }

            $validated[] = [
                'prefix' => $prefix,
                'name' => $name,
                'type' => $type,
                'source' => $source,
                'profile' => $profile,
                'enabled' => (bool) (
                    $device['enabled'] ?? true
                ),
                'measurements' => $mapped,
            ];
        }

        $json = json_encode(
            $validated,
            JSON_THROW_ON_ERROR
        );

        if (strlen($json) > 1000000) {
            throw new \InvalidArgumentException(
                'Device configuration is too large.'
            );
        }

        $this->config->setAppValue(
            self::APP_ID,
            self::CONFIG_KEY,
            $json
        );

        return $validated;
    }
}
