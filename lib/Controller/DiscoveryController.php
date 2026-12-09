<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCA\VictronSolarMonitor\Service\DiscoveryService;

class DiscoveryController extends Controller {

    public function __construct(
        IRequest $request,
        private DiscoveryService $discovery
    ) {
        parent::__construct('victronsolarmonitor', $request);
    }

    public function scan(array $filters): DataResponse {
        try {
            return new DataResponse(
                $this->discovery->discover($filters)
            );
        } catch (\InvalidArgumentException $e) {
            return new DataResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        } catch (\Throwable $e) {
            return new DataResponse([
                'success' => false,
                'message' => 'MQTT discovery failed. Check the broker connection and topic filters.',
            ], 503);
        }
    }
}
