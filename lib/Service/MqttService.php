<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

use PhpMqtt\Client\MqttClient;
use PhpMqtt\Client\ConnectionSettings;

class MqttService {

    public function __construct(
        private BrokerConfig $config
    ) {
    }

    public function testConnection(): array {
        require_once dirname(__DIR__, 2)
            . '/vendor/autoload.php';

        $settings = $this->config->get();

        if ($settings['host'] === '') {
            return [
                'success' => false,
                'message' => 'MQTT broker has not been configured.',
            ];
        }

        $client = null;
        $started = microtime(true);

        try {
            $connection = (new ConnectionSettings())
                ->setConnectTimeout(5)
                ->setSocketTimeout(5)
                ->setKeepAliveInterval(30)
                ->setReconnectAutomatically(false)
                ->setUseTls($settings['tls'])
                ->setTlsVerifyPeer(true)
                ->setTlsVerifyPeerName(true)
                ->setTlsSelfSignedAllowed(false);

            if ($settings['username'] !== '') {
                $connection->setUsername(
                    $settings['username']
                );

                $connection->setPassword(
                    $settings['password']
                );
            }

            $client = new MqttClient(
                $settings['host'],
                $settings['port'],
                'vsm-' . bin2hex(random_bytes(8))
            );

            $client->connect($connection, true);

            $elapsed = round(
                (microtime(true) - $started) * 1000
            );

            return [
                'success' => true,
                'message' => 'MQTT connection successful.',
                'latency' => $elapsed,
            ];

        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'MQTT connection failed. Check the broker address, port, credentials and TLS settings.',
            ];
        } finally {
            if ($client !== null) {
                try {
                    if ($client->isConnected()) {
                        $client->disconnect();
                    }
                } catch (\Throwable $e) {
                    // Connection already closed.
                }
            }
        }
    }
}
