<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

use PhpMqtt\Client\MqttClient;
use PhpMqtt\Client\ConnectionSettings;

class DiscoveryService {

    public function __construct(
        private BrokerConfig $config
    ) {
    }

    public function discover(array $filters): array {

        require_once dirname(__DIR__, 2)
            . '/vendor/autoload.php';

        $settings = $this->config->get();

        if ($settings['host'] === '') {
            throw new \RuntimeException(
                'MQTT broker has not been configured.'
            );
        }

        $filters = array_values(array_unique($filters));

        if (count($filters) < 1 || count($filters) > 10) {
            throw new \InvalidArgumentException(
                'Enter between 1 and 10 topic filters.'
            );
        }

        foreach ($filters as $filter) {
            if (
                !is_string($filter) ||
                $filter === '' ||
                strlen($filter) > 256 ||
                preg_match('/[\x00-\x1F]/', $filter)
            ) {
                throw new \InvalidArgumentException(
                    'Invalid MQTT topic filter.'
                );
            }

            $levels = explode('/', $filter);

            foreach ($levels as $index => $level) {
                if (
                    (str_contains($level, '#') &&
                        ($level !== '#' ||
                         $index !== count($levels) - 1)) ||
                    (str_contains($level, '+') &&
                        $level !== '+')
                ) {
                    throw new \InvalidArgumentException(
                        'Invalid MQTT wildcard placement.'
                    );
                }
            }
        }

        $connection = (new ConnectionSettings())
            ->setConnectTimeout(5)
            ->setSocketTimeout(5)
            ->setKeepAliveInterval(30)
            ->setReconnectAutomatically(false)
            ->useBlockingSocket(false)
            ->setUseTls($settings['tls'])
            ->setTlsVerifyPeer(true)
            ->setTlsVerifyPeerName(true)
            ->setTlsSelfSignedAllowed(false);

        if ($settings['username'] !== '') {
            $connection->setUsername($settings['username']);
            $connection->setPassword($settings['password']);
        }

        $client = new MqttClient(
            $settings['host'],
            $settings['port'],
            'vsm-discovery-' . bin2hex(random_bytes(8))
        );

        $topics = [];
        $messages = 0;
        $truncated = false;

        try {
            $client->connect($connection, true);

            foreach ($filters as $filter) {

                $client->subscribe(
                    $filter,
                    function (
                        string $topic,
                        string $message
                    ) use (
                        &$topics,
                        &$messages,
                        &$truncated
                    ): void {

                        $messages++;

                        if (
                            !isset($topics[$topic]) &&
                            count($topics) >= 1000
                        ) {
                            $truncated = true;
                            return;
                        }

                        if (strlen($message) > 2048) {
                            $truncated = true;
                        }

                        $topics[$topic] = mb_convert_encoding(
                            substr($message, 0, 2048),
                            'UTF-8',
                            'UTF-8'
                        );
                    },
                    0
                );
            }

            $started = microtime(true);

            while (microtime(true) - $started < 10) {
                $client->loopOnce($started, true, 100000);
            }

        } finally {
            try {
                if ($client->isConnected()) {
                    $client->disconnect();
                }
            } catch (\Throwable $e) {
                // Connection already closed.
            }
        }

        ksort($topics);

        $devices = [];
        $totalMeasurements = 0;

        foreach ($topics as $topic => $value) {

            if ($totalMeasurements >= 2000) {
                $truncated = true;
                break;
            }

            $device = $this->identify($topic);

            if ($device === null) {
                continue;
            }

            $prefix = $device['prefix'];

            if (!isset($devices[$prefix])) {
                $devices[$prefix] = [
                    'prefix' => $prefix,
                    'type' => $device['type'],
                    'source' => $device['source'],
                    'measurements' => [],
                ];
            }

            $fields = JsonDiscovery::fields($value);

            // Preserve the standard Venus OS value wrapper.
            if (str_starts_with($topic, 'N/')) {

                foreach ($fields as $field) {

                    if ($field['jsonPath'] === '/value') {
                        $fields = [$field];
                        break;
                    }
                }
            }

            if (!$fields) {
                $fields = [[]];
            }

            foreach ($fields as $field) {

                if (
                    count($devices[$prefix]['measurements']) >= 200 ||
                    $totalMeasurements >= 2000
                ) {
                    $truncated = true;
                    break;
                }

                $devices[$prefix]['measurements'][] = array_merge(
                    [
                        'topic' => $topic,
                        'value' => $value,
                    ],
                    $field
                );

                $totalMeasurements++;
            }
        }

        foreach ($devices as &$device) {
            $device['measurementCount'] =
                count($device['measurements']);
        }

        unset($device);

        return [
            'success' => true,
            'message' => 'MQTT discovery completed.',
            'duration' => 10,
            'messageCount' => $messages,
            'topicCount' => count($topics),
            'deviceCount' => count($devices),
            'truncated' => $truncated,
            'devices' => array_values($devices),
        ];
    }

    private function identify(string $topic): ?array {

        $parts = explode('/', $topic);

        $types = [
            'shunt' => 'Battery monitor',
            'battery' => 'Battery monitor',
            'smartshunt' => 'SmartShunt',
            'bmv' => 'Battery monitor',
            'solar' => 'Solar charge controller',
            'solarcharger' => 'Solar charge controller',
            'mppt' => 'Solar charge controller',
            'grid' => 'Grid meter',
            'grid_meter' => 'Grid meter',
            'inverter' => 'Inverter',
            'vebus' => 'Inverter / charger',
            'charger' => 'Battery charger',
            'pvinverter' => 'PV inverter',
            'system' => 'System monitor',
            'acload' => 'AC consumption meter',
            'dcdc' => 'DC-DC charger',
        ];

        // Standard Venus OS notification topics:
        // N/portal-id/service/instance/measurement

        if (
            count($parts) >= 5 &&
            $parts[0] === 'N'
        ) {
            return [
                'prefix' => implode(
                    '/',
                    array_slice($parts, 0, 4)
                ),
                'type' => $types[strtolower($parts[2])]
                    ?? 'Venus OS device',
                'source' => 'Venus OS',
            ];
        }

        // Common custom Victron MQTT bridges.

        if (
            count($parts) >= 3 &&
            strtolower($parts[0]) === 'victron'
        ) {
            return [
                'prefix' => implode(
                    '/',
                    array_slice($parts, 0, 2)
                ),
                'type' => $types[strtolower($parts[1])]
                    ?? 'Victron device',
                'source' => 'MQTT bridge',
            ];
        }

        if (count($parts) >= 2) {

            $root = strtolower($parts[0]);

            if (isset($types[$root])) {
                return [
                    'prefix' => $parts[0],
                    'type' => $types[$root],
                    'source' => 'Custom MQTT',
                ];
            }
        }

        // Battery monitors published by custom MQTT bridges.

        if (
            count($parts) >= 4 &&
            strtolower($parts[0]) === 'home' &&
            strtolower($parts[1]) === 'battery'
        ) {
            return [
                'prefix' => implode('/', array_slice($parts, 0, 3)),
                'type' => 'Battery monitor',
                'source' => 'Custom MQTT',
            ];
        }

        // Unknown topics remain available for inspection
        // and future custom mapping.

        if (count($parts) >= 2) {
            return [
                'prefix' => implode(
                    '/',
                    array_slice($parts, 0, -1)
                ),
                'type' => 'Unclassified topic group',
                'source' => 'Custom MQTT',
            ];
        }

        return [
            'prefix' => $topic,
            'type' => 'Unclassified topic',
            'source' => 'Custom MQTT',
        ];
    }
}
