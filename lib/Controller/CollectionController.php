<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCP\IConfig;
use OCA\VictronSolarMonitor\Service\CollectionLock;
use OCA\VictronSolarMonitor\Service\CollectorHeartbeat;
use OCA\VictronSolarMonitor\Service\StreamCoordinator;

class CollectionController extends Controller {

    private const APP_ID = 'victronsolarmonitor';

    public function __construct(
        string $appName,
        IRequest $request,
        private IConfig $config,
        private CollectionLock $lock,
        private CollectorHeartbeat $heartbeat,
        private StreamCoordinator $coordinator
    ) {
        parent::__construct($appName, $request);
    }

    public function status(): DataResponse {

        try {

            $response = new DataResponse([
                'success' => true,
                'mode' => $this->coordinator->getMode(),
                'renewableLocking' =>
                    $this->lock->supportsRenewal(),
                'heartbeatSupported' =>
                    $this->heartbeat->isSupported(),
                'collector' => $this->heartbeat->get(),
            ]);

            $response->addHeader(
                'Cache-Control',
                'no-store'
            );

            return $response;

        } catch (\Throwable $e) {

            return new DataResponse([
                'success' => false,
                'message' => 'Unable to retrieve collector status.',
            ], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
    }

    public function save(string $mode): DataResponse {

        if (!in_array(
            $mode,
            ['standard', 'realtime'],
            true
        )) {
            return new DataResponse([
                'success' => false,
                'message' => 'Invalid collection mode.',
            ], Http::STATUS_BAD_REQUEST);
        }

        try {

            if (!$this->lock->supportsRenewal()) {
                return new DataResponse([
                    'success' => false,
                    'message' =>
                        'A compatible renewable locking backend is required.',
                ], Http::STATUS_BAD_REQUEST);
            }

            if (
                $mode === 'realtime' &&
                !$this->heartbeat->isSupported()
            ) {
                return new DataResponse([
                    'success' => false,
                    'message' =>
                        'Real-time collector monitoring is unavailable.',
                ], Http::STATUS_BAD_REQUEST);
            }

            if (
                $mode === 'realtime' &&
                $this->coordinator->getMode() !== 'realtime'
            ) {
                $collector = $this->heartbeat->get();

                if (
                    ($collector['running'] ?? false) !== true ||
                    ($collector['state'] ?? 'unknown') === 'delayed'
                ) {
                    return new DataResponse([
                        'success' => false,
                        'message' =>
                            'Start the real-time collector service before enabling real-time collection.',
                    ], Http::STATUS_BAD_REQUEST);
                }
            }

            $this->config->setAppValue(
                self::APP_ID,
                'collection_mode',
                $mode
            );

            return new DataResponse([
                'success' => true,
                'mode' => $mode,
                'message' => 'Collection settings saved.',
            ]);

        } catch (\Throwable $e) {

            return new DataResponse([
                'success' => false,
                'message' => 'Unable to save collection settings.',
            ], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
    }
}
