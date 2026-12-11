<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

use PhpMqtt\Client\MqttClient;
use PhpMqtt\Client\ConnectionSettings;

class LiveCollector {

    public function __construct(
        private BrokerConfig $broker,
        private DeviceConfig $devices,
        private MeasurementConverter $converter
    ) {
    }

    public function collect(
        int $duration = 10,
        ?callable $onSnapshot = null,
        ?callable $shouldContinue = null,
        ?callable $onConnectionState = null
    ): array {

        require_once dirname(__DIR__, 2)
            . '/vendor/autoload.php';

        $duration = max(
            1,
            min($onSnapshot === null ? 30 : 120, $duration)
        );

        $settings = $this->broker->get();
        $configured = $this->devices->get();

        if ($settings['host'] === '') {
            throw new \RuntimeException(
                'MQTT broker has not been configured.'
            );
        }

        $checkpoint = static function () use (
            $shouldContinue
        ): void {
            if (
                $shouldContinue !== null &&
                !$shouldContinue()
            ) {
                throw new \RuntimeException(
                    'MQTT collection interrupted during setup.'
                );
            }
        };

        $checkpoint();

        $subscriptions = [];
        $readings = [];
        $messages = 0;

        foreach ($configured as $device) {

            if (empty($device['enabled'])) {
                continue;
            }

            foreach ($device['measurements'] as $measurement) {

                if (empty($measurement['enabled'])) {
                    continue;
                }

                $topic = $measurement['topic'];

                $subscriptions[$topic][] = [
                    'prefix' => $device['prefix'],
                    'profile' => $device['profile'] ?? 'generic',
                    'measurement' => $measurement,
                ];
            }
        }

        $configurationId = ConfigurationIdentity::key($settings, $configured);

        $historicalSourceId = HistoricalSource::key($settings);

        $expected = [];

        foreach ($subscriptions as $topic => $mappings) {
            foreach ($mappings as $mapping) {

                $jsonPath = MeasurementIdentity::path(
                    $mapping['measurement']
                );

                $key = MeasurementIdentity::key(
                    $mapping['prefix'],
                    $topic,
                    $jsonPath
                );

                $expected[$key] = [
                    'device' => $mapping['prefix'],
                    'topic' => $topic,
                    'jsonPath' => $jsonPath,
                    'label' => $mapping['measurement']['label'],
                    'profile' => $mapping['profile'],
                    'format' => $mapping['measurement']['format'] ?? 'numeric',
                    'scale' => (float) ($mapping['measurement']['scale'] ?? 1),
                    'value' => null,
                    'type' => null,
                    'unit' => $mapping['measurement']['unit'],
                    'valid' => false,
                    'error' => 'Awaiting MQTT data',
                    'retained' => false,
                    'receivedAt' => null,
                ];
            }
        }

        if (!$subscriptions) {
            if ($onConnectionState !== null) {
                $onConnectionState('disconnected');
            }

            return [
                'success' => true,
                'message' => 'No measurements selected.',
                'configurationId' => $configurationId,
                'historicalSourceId' => $historicalSourceId,
                'expected' => [],
                'collectedAt' => time(),
                'subscriptionCount' => 0,
                'messageCount' => 0,
                'readingCount' => 0,
                'readings' => [],
            ];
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
            'vsm-collector-' . bin2hex(random_bytes(8))
        );

        $started = microtime(true);

        try {

            if ($onConnectionState !== null) {
                $onConnectionState('connecting');
            }

            $checkpoint();

            $client->connect($connection, true);

            $checkpoint();

            if ($onConnectionState !== null) {
                $onConnectionState('connected');
            }

            foreach ($subscriptions as $topic => $mappings) {

                $checkpoint();

                $client->subscribe(
                    $topic,
                    function (
                        string $receivedTopic,
                        string $payload,
                        bool $retained = false
                    ) use (
                        $mappings,
                        &$readings,
                        &$messages
                    ): void {

                        $messages++;

                        foreach ($mappings as $mapping) {

                            $measurement = $mapping['measurement'];

                            $converted = $this->converter->convert(
                                $payload,
                                $measurement,
                                $mapping['profile']
                            );

                            $jsonPath = MeasurementIdentity::path(
                                $measurement
                            );

                            $key = MeasurementIdentity::key(
                                $mapping['prefix'],
                                $receivedTopic,
                                $jsonPath
                            );

                            $readings[$key] = [
                                'device' => $mapping['prefix'],
                                'topic' => $receivedTopic,
                                'jsonPath' => $jsonPath,
                                'label' => $measurement['label'],
                                'profile' => $mapping['profile'],
                                'format' => $measurement['format'] ?? 'numeric',
                                'scale' => (float) ($measurement['scale'] ?? 1),
                                'value' => $converted['value'],
                                'type' => $converted['type'],
                                'unit' => $converted['unit'],
                                'valid' => $converted['valid'],
                                'error' => $converted['error'],
                                'retained' => $retained,
                                'receivedAt' => time(),
                            ];
                        }
                    },
                    0
                );
            }

            $started = microtime(true);

            $checkpoint();

            $nextSnapshot = $started + 5;

            while (microtime(true) - $started < $duration) {

                if (
                    $shouldContinue !== null &&
                    !$shouldContinue()
                ) {
                    break;
                }

                $client->loopOnce($started, true, 100000);

                if (!$client->isConnected()) {
                    throw new \RuntimeException(
                        'MQTT connection lost.'
                    );
                }

                if (
                    $onSnapshot !== null &&
                    microtime(true) >= $nextSnapshot
                ) {
                    $onSnapshot([
                        'success' => true,
                        'message' => 'MQTT streaming active.',
                        'configurationId' => $configurationId,
                        'historicalSourceId' => $historicalSourceId,
                        'expected' => array_values($expected),
                        'duration' => microtime(true) - $started,
                        'subscriptionCount' => count($subscriptions),
                        'messageCount' => $messages,
                        'readingCount' => count($readings),
                        'collectedAt' => time(),
                        'readings' => array_values($readings),
                    ]);

                    $readings = [];
                    $messages = 0;
                    $nextSnapshot = microtime(true) + 5;
                }
            }

        } finally {

            try {
                if ($client->isConnected()) {
                    $client->disconnect();
                }
            } catch (\Throwable $e) {
                // Connection already closed.
            }

            if ($onConnectionState !== null) {
                $onConnectionState('disconnected');
            }
        }

        return [
            'success' => true,
            'message' => 'MQTT collection completed.',
            'configurationId' => $configurationId,
            'historicalSourceId' => $historicalSourceId,
            'expected' => array_values($expected),
            'duration' => $duration,
            'subscriptionCount' => count($subscriptions),
            'messageCount' => $messages,
            'readingCount' => count($readings),
            'collectedAt' => time(),
            'readings' => array_values($readings),
        ];
    }
}
