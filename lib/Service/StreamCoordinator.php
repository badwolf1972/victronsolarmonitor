<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

use OCP\IAppConfig;
use OCP\IConfig;

class StreamCoordinator {

    private const APP_ID = 'victronsolarmonitor';
    private const SESSION_DURATION = 120;

    public function __construct(
        private CollectionLock $lock,
        private IAppConfig $appConfig,
        private IConfig $config,
        private BrokerConfig $broker,
        private DeviceConfig $devices,
        private LiveCollector $collector,
        private ReadingsCache $cache
    ) {
    }

    public function getMode(): string {

        $this->appConfig->clearCache(true);

        return $this->config->getAppValue(
            self::APP_ID,
            'collection_mode',
            'standard'
        );
    }

    private function configurationId(): string {

        return hash(
            'sha256',
            json_encode(
                [
                    $this->broker->get(),
                    $this->devices->get(),
                ],
                JSON_THROW_ON_ERROR
            )
        );
    }

    public function stream(
        callable $shouldContinue,
        callable $onSnapshot,
        ?callable $onConnectionState = null
    ): string {

        if ($this->getMode() !== 'realtime') {
            return 'disabled';
        }

        $token = $this->lock->acquire();

        if ($token === null) {
            return 'busy';
        }

        $deadline = microtime(true) + 180;

        try {

            if ($this->getMode() !== 'realtime') {
                return 'disabled';
            }

            $configurationId = $this->configurationId();
            $nextCheck = microtime(true) + 5;

            $active = function () use (
                $shouldContinue,
                $configurationId,
                $token,
                $deadline,
                &$nextCheck
            ): bool {

                if (
                    !$shouldContinue() ||
                    microtime(true) >= $deadline
                ) {
                    return false;
                }

                if (microtime(true) < $nextCheck) {
                    return true;
                }

                $nextCheck = microtime(true) + 5;

                return
                    $this->lock->renew($token) &&
                    $this->getMode() === 'realtime' &&
                    $this->configurationId() === $configurationId;
            };

            $publish = function (array $snapshot) use (
                $token,
                $configurationId,
                $deadline,
                $shouldContinue,
                $onSnapshot
            ): void {

                if (
                    !$shouldContinue() ||
                    microtime(true) >= $deadline ||
                    !$this->lock->owns($token) ||
                    $this->getMode() !== 'realtime' ||
                    $this->configurationId() !== $configurationId ||
                    $snapshot['configurationId'] !== $configurationId
                ) {
                    return;
                }

                if (!$this->lock->renew($token)) {
                    throw new \RuntimeException(
                        'Collection lock ownership lost.'
                    );
                }

                $this->cache->store($snapshot);

                $onSnapshot($snapshot);
            };

            $result = $this->collector->collect(
                self::SESSION_DURATION,
                $publish,
                $active,
                $onConnectionState
            );

            if ($result['subscriptionCount'] === 0) {
                $publish($result);
                return 'empty';
            }

            if ($result['messageCount'] > 0) {
                $publish($result);
            }

            return 'completed';

        } finally {

            $this->lock->release($token);
        }
    }
}
