<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCA\VictronSolarMonitor\Service\BrokerConfig;
use OCA\VictronSolarMonitor\Service\MqttService;

class ConfigurationController extends Controller {

    public function __construct(
        string $appName,
        IRequest $request,
        private BrokerConfig $config,
        private MqttService $mqtt
    ) {
        parent::__construct($appName, $request);
    }

    public function save(
        string $host,
        int $port,
        string $username = '',
        #[\SensitiveParameter]
        string $password = '',
        bool $tls = false,
        bool $clearPassword = false
    ): DataResponse {
        try {
            $this->config->save(
                $host,
                $port,
                $username,
                $password,
                $tls,
                $clearPassword
            );

            return new DataResponse([
                'success' => true,
                'message' => 'MQTT settings saved.',
            ]);

        } catch (\InvalidArgumentException $e) {
            return new DataResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], Http::STATUS_BAD_REQUEST);

        } catch (\Throwable $e) {
            return new DataResponse([
                'success' => false,
                'message' => 'Unable to save MQTT settings.',
            ], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
    }

    public function test(): DataResponse {
        try {
            return new DataResponse(
                $this->mqtt->testConnection()
            );
        } catch (\Throwable $e) {
            return new DataResponse([
                'success' => false,
                'message' => 'Unable to test MQTT connection.',
            ], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
    }
}
