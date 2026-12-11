<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCA\VictronSolarMonitor\Service\HistoricalConfig;

class HistoricalConfigurationController extends Controller {

    public function __construct(
        string $appName,
        IRequest $request,
        private HistoricalConfig $config
    ) {
        parent::__construct($appName, $request);
    }

    public function index(): DataResponse {

        try {

            return $this->response([
                'success' => true,
                'settings' => $this->config->get(),
            ]);

        } catch (\Throwable $e) {

            return $this->response([
                'success' => false,
                'message' => 'Unable to retrieve historical settings.',
            ], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
    }

    public function save(): DataResponse {

        $settings = $this->request->getParam('settings');

        if (!is_array($settings)) {

            return $this->response([
                'success' => false,
                'message' => 'Invalid historical settings.',
            ], Http::STATUS_BAD_REQUEST);
        }

        $expected = HistoricalConfig::DEFAULTS;

        if (
            array_diff_key($expected, $settings) !== [] ||
            array_diff_key($settings, $expected) !== []
        ) {

            return $this->response([
                'success' => false,
                'message' => 'Incomplete or unknown historical settings.',
            ], Http::STATUS_BAD_REQUEST);
        }

        try {

            $validated = HistoricalConfig::validate($settings);

        } catch (\InvalidArgumentException $e) {

            return $this->response([
                'success' => false,
                'message' => $e->getMessage(),
            ], Http::STATUS_BAD_REQUEST);
        }

        try {

            $saved = $this->config->save($validated);

            return $this->response([
                'success' => true,
                'settings' => $saved,
                'message' => 'Historical settings saved.',
            ]);

        } catch (\Throwable $e) {

            return $this->response([
                'success' => false,
                'message' => 'Unable to save historical settings.',
            ], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
    }

    private function response(
        array $data,
        int $status = Http::STATUS_OK
    ): DataResponse {

        $response = new DataResponse($data, $status);

        $response->addHeader(
            'Cache-Control',
            'no-store'
        );

        return $response;
    }
}
