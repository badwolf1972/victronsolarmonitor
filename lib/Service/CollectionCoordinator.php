<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

use OCP\IAppConfig;
use OCP\IConfig;

class CollectionCoordinator {

    private const APP_ID = 'victronsolarmonitor';

    public function __construct(
        private CollectionLock $lock,
        private IAppConfig $appConfig,
        private IConfig $config,
        private LiveCollector $collector,
        private ReadingsCache $cache,
        private HistoricalRecorder $historical
    ) {
    }

    private function isStandardMode(): bool {

        $this->appConfig->clearCache(true);

        return $this->config->getAppValue(
            self::APP_ID,
            'collection_mode',
            'standard'
        ) === 'standard';
    }

    public function collect(int $duration = 5): array {

        $token = $this->lock->acquire();

        if ($token === null) {
            return [
                'success' => false,
                'busy' => true,
                'message' => 'Another collection is already running.',
            ];
        }

        try {

            if (!$this->isStandardMode()) {
                return [
                    'success' => false,
                    'busy' => true,
                    'message' => 'Real-time collection is enabled.',
                ];
            }

            $nextCheck = 0.0;

            $active = function () use (
                $token,
                &$nextCheck
            ): bool {

                if (microtime(true) < $nextCheck) {
                    return true;
                }

                $nextCheck = microtime(true) + 5;

                if (!$this->lock->renew($token)) {
                    throw new \RuntimeException(
                        'Collection lock ownership lost.'
                    );
                }

                return $this->isStandardMode();
            };

            $collection = $this->collector->collect(
                $duration,
                null,
                $active
            );

            if (!$this->isStandardMode()) {
                return [
                    'success' => false,
                    'busy' => true,
                    'message' => 'Collection mode changed.',
                ];
            }

            if (!$this->lock->renew($token)) {
                throw new \RuntimeException(
                    'Collection lock ownership lost.'
                );
            }

            $this->cache->store($collection);

            $this->historical->record($collection);

            return $this->cache->get();

        } finally {

            $this->lock->release($token);
        }
    }
}
