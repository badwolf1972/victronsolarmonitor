<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCA\VictronSolarMonitor\Service\DeviceConfig;
use OCA\VictronSolarMonitor\Service\StreamCoordinator;
use OCA\VictronSolarMonitor\Service\HistoricalEstimate;

final class HistoricalEstimateController extends Controller {

    public function __construct(
        IRequest $request,
        private DeviceConfig $devices,
        private StreamCoordinator $stream
    ) {
        parent::__construct('victronsolarmonitor', $request);
    }

    public function index(): DataResponse {

        try {

            $mode = $this->stream->getMode();

            if (!in_array($mode, ['standard', 'realtime'], true)) {
                throw new \UnexpectedValueException(
                    'Invalid collection mode.'
                );
            }

            $response = new DataResponse([
                'success' => true,
                'measurements' =>
                    HistoricalEstimate::countMeasurements(
                        $this->devices->get()
                    ),
                'mode' => $mode,
            ]);

        } catch (\Throwable $e) {

            $response = new DataResponse([
                'success' => false,
                'message' =>
                    'Unable to calculate historical storage estimates.',
            ], 500);
        }

        $response->addHeader('Cache-Control', 'no-store');

        return $response;
    }
}
