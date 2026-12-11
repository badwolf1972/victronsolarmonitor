<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCP\IConfig;
use OCA\VictronSolarMonitor\Service\ReadingsCache;
use OCA\VictronSolarMonitor\Service\DeviceConfig;
use OCA\VictronSolarMonitor\Service\BrokerConfig;
use OCA\VictronSolarMonitor\Service\MeasurementIdentity;
use OCA\VictronSolarMonitor\Service\ConfigurationIdentity;

class DashboardController extends Controller {

    public function __construct(
        string $appName,
        IRequest $request,
        private ReadingsCache $cache,
        private DeviceConfig $devices,
        private BrokerConfig $broker,
        private IConfig $config
    ) {
        parent::__construct($appName, $request);
    }

    #[NoAdminRequired]
    public function index(): DataResponse {

        try {

            $settings = $this->broker->get();
            $configured = $this->devices->get();
            $snapshot = $this->cache->get();

            $mode = $this->config->getAppValue(
                'victronsolarmonitor',
                'collection_mode',
                'standard'
            );

            $configurationId = ConfigurationIdentity::key($settings, $configured);

            $matches = ($snapshot['configurationId'] ?? null)
                === $configurationId;

            $now = time();
            $staleAfter = $mode === 'standard' ? 420 : 30;

            $readings = [];
            $devices = [];

            if ($matches) {
                foreach ($snapshot['readings'] as $reading) {
                    $key = MeasurementIdentity::key(
                        $reading['device'],
                        $reading['topic'],
                        $reading['jsonPath'] ?? ''
                    );

                    $readings[$key] = $reading;
                }
            }

            foreach ($configured as $device) {

                if (empty($device['enabled'])) {
                    continue;
                }

                $measurements = [];

                foreach ($device['measurements'] as $measurement) {

                    if (empty($measurement['enabled'])) {
                        continue;
                    }

                    $jsonPath = MeasurementIdentity::path(
                        $measurement
                    );

                    $key = MeasurementIdentity::key(
                        $device['prefix'],
                        $measurement['topic'],
                        $jsonPath
                    );

                    $reading = $readings[$key] ?? null;

                    $receivedAt = $reading['receivedAt'] ?? null;

                    $age = $receivedAt !== null
                        ? max(0, $now - $receivedAt)
                        : null;

                    $status = 'waiting';

                    if ($receivedAt !== null) {
                        if (empty($reading['valid'])) {
                            $status = 'unavailable';
                        } elseif ($age > $staleAfter) {
                            $status = 'stale';
                        } elseif (!empty($reading['retained'])) {
                            $status = 'retained';
                        } else {
                            $status = 'fresh';
                        }
                    }

                    $measurements[] = [
                        'topic' => $measurement['topic'],
                        'jsonPath' => $jsonPath,
                        'label' => $measurement['label'],
                        'unit' => $measurement['unit'],
                        'value' => $reading['value'] ?? null,
                        'receivedAt' => $receivedAt,
                        'age' => $age,
                        'status' => $status,
                    ];
                }

                if ($measurements) {
                    $devices[] = [
                        'prefix' => $device['prefix'],
                        'profile' => $device['profile'] ?? 'generic',
                        'name' => $device['name'],
                        'type' => $device['type'],
                        'measurements' => $measurements,
                    ];
                }
            }

            return new DataResponse([
                'success' => true,
                'configured' => $settings['host'] !== '',
                'mode' => $mode,
                'collectedAt' => $matches
                    ? ($snapshot['collectedAt'] ?? null)
                    : null,
                'serverTime' => $now,
                'devices' => $devices,
            ], 200, [
                'Cache-Control' => 'no-store',
            ]);

        } catch (\Throwable $e) {

            return new DataResponse([
                'success' => false,
                'message' => 'Unable to retrieve monitoring data.',
            ], 500);
        }
    }
}
