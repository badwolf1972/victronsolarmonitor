<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCA\VictronSolarMonitor\Service\DeviceConfig;

class DeviceController extends Controller {

    public function __construct(
        IRequest $request,
        private DeviceConfig $devices
    ) {
        parent::__construct('victronsolarmonitor', $request);
    }

    public function index(): DataResponse {
        try {
            return new DataResponse([
                'success' => true,
                'devices' => $this->devices->get(),
            ]);
        } catch (\Throwable $e) {
            return new DataResponse([
                'success' => false,
                'message' => 'Unable to load device configuration.',
            ], 500);
        }
    }

    public function save(array $devices): DataResponse {
        try {
            return new DataResponse([
                'success' => true,
                'message' => 'Device configuration saved.',
                'devices' => $this->devices->save($devices),
            ]);
        } catch (\InvalidArgumentException $e) {
            return new DataResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        } catch (\Throwable $e) {
            return new DataResponse([
                'success' => false,
                'message' => 'Unable to save device configuration.',
            ], 500);
        }
    }
}
