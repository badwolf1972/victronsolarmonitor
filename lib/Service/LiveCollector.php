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

    public function collect(int $duration = 10): array {

        require_once dirname(__DIR__, 2)
            . '/vendor/autoload.php';

        $duration = max(1, min(30, $duration));

        $settings = $this->broker->get();
        $configured = $this->devices->get();

        if ($settings['host'] === '') {
            throw new \RuntimeException(
                'MQTT broker has not been configured.'
            );
        }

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

        if (!$subscriptions) {
            return [
                'success' => true,
                'message' => 'No measurements selected.',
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

            $client->connect($connection, true);

            foreach ($subscriptions as $topic => $mappings) {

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

                            $key = hash(
                                'sha256',
                                $mapping['prefix'] . "\0" .
                                $receivedTopic
                            );

                            $readings[$key] = [
                                'device' => $mapping['prefix'],
                                'topic' => $receivedTopic,
                                'label' => $measurement['label'],
                                'profile' => $mapping['profile'],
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

            while (microtime(true) - $started < $duration) {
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

        return [
            'success' => true,
            'message' => 'MQTT collection completed.',
            'duration' => $duration,
            'subscriptionCount' => count($subscriptions),
            'messageCount' => $messages,
            'readingCount' => count($readings),
            'collectedAt' => time(),
            'readings' => array_values($readings),
        ];
    }
}
