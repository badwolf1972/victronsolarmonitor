<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

use OCP\IConfig;
use OCP\Security\ICrypto;

class BrokerConfig {

    private const APP_ID = 'victronsolarmonitor';

    public function __construct(
        private IConfig $config,
        private ICrypto $crypto
    ) {
    }

    public function get(): array {
        $stored = $this->config->getAppValue(
            self::APP_ID, 'mqtt_config', ''
        );

        if ($stored === '') {
            return [
                'host' => '',
                'port' => 1883,
                'username' => '',
                'password' => '',
                'tls' => false,
            ];
        }

        return json_decode(
            $this->crypto->decrypt($stored),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    public function getPublic(): array {
        $settings = $this->get();
        $settings['hasPassword'] = $settings['password'] !== '';
        unset($settings['password']);

        return $settings;
    }

    public function save(
        string $host,
        int $port,
        string $username,
        #[\SensitiveParameter]
        string $password,
        bool $tls,
        bool $clearPassword = false
    ): void {
        $host = trim($host);

        if (
            $host === '' ||
            strlen($host) > 253 ||
            (
                !filter_var($host, FILTER_VALIDATE_IP) &&
                !filter_var(
                    $host,
                    FILTER_VALIDATE_DOMAIN,
                    FILTER_FLAG_HOSTNAME
                )
            )
        ) {
            throw new \InvalidArgumentException(
                'Enter a valid MQTT hostname or IP address.'
            );
        }

        if ($port < 1 || $port > 65535) {
            throw new \InvalidArgumentException(
                'MQTT port must be between 1 and 65535.'
            );
        }

        $existing = $this->get();

        if ($clearPassword) {
            $password = '';
        } elseif ($password === '') {
            $password = $existing['password'];
        }

        $settings = [
            'host' => $host,
            'port' => $port,
            'username' => trim($username),
            'password' => $password,
            'tls' => $tls,
        ];

        $this->config->setAppValue(
            self::APP_ID,
            'mqtt_config',
            $this->crypto->encrypt(
                json_encode($settings, JSON_THROW_ON_ERROR)
            )
        );
    }
}
