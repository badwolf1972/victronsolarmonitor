<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCA\VictronSolarMonitor\Db\HistoricalReadRepository;

final class HistoricalReadController extends Controller {

    public function __construct(
        IRequest $request,
        private HistoricalReadRepository $repository
    ) {
        parent::__construct(
            'victronsolarmonitor',
            $request
        );
    }

    private function response(
        array $data,
        int $status = 200
    ): DataResponse {

        $response = new DataResponse($data, $status);
        $response->addHeader('Cache-Control', 'no-store');

        return $response;
    }

    private function integer(
        string $name,
        ?int $default = null
    ): int {

        $value = $this->request->getParam(
            $name,
            $default
        );

        if (
            !is_int($value) &&
            !is_string($value)
        ) {
            throw new \InvalidArgumentException(
                'Invalid parameter: ' . $name
            );
        }

        $parsed = filter_var(
            $value,
            FILTER_VALIDATE_INT
        );

        if ($parsed === false) {
            throw new \InvalidArgumentException(
                'Invalid parameter: ' . $name
            );
        }

        return $parsed;
    }

    #[NoAdminRequired]
    public function metrics(): DataResponse {

        try {

            return $this->response([
                'success' => true,
                ...$this->repository->metrics(
                    $this->integer('after', 0),
                    $this->integer('limit', 200)
                ),
            ]);

        } catch (\InvalidArgumentException $e) {

            return $this->response([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);

        } catch (\Throwable $e) {

            return $this->response([
                'success' => false,
                'message' => 'Unable to retrieve historical metrics.',
            ], 500);
        }
    }

    #[NoAdminRequired]
    public function series(): DataResponse {

        try {

            $resolution = $this->request->getParam(
                'resolution',
                'hourly'
            );

            if (!is_string($resolution)) {
                throw new \InvalidArgumentException(
                    'Invalid historical resolution.'
                );
            }

            return $this->response([
                'success' => true,
                ...$this->repository->series(
                    $this->integer('metricId'),
                    $resolution,
                    $this->integer('start'),
                    $this->integer('end'),
                    $this->integer('limit', 2000),
                    $this->integer('after', 0)
                ),
            ]);

        } catch (\InvalidArgumentException $e) {

            return $this->response([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);

        } catch (\OutOfBoundsException $e) {

            return $this->response([
                'success' => false,
                'message' => 'Historical metric not found.',
            ], 404);

        } catch (\Throwable $e) {

            return $this->response([
                'success' => false,
                'message' => 'Unable to retrieve historical readings.',
            ], 500);
        }
    }
}
