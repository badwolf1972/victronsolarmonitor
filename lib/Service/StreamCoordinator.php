<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

use OCP\IAppConfig;
use OCP\IConfig;
use OCP\ICacheFactory;

class StreamCoordinator {

    private const APP_ID = 'victronsolarmonitor';
    private const LOCK_PREFIX = 'victronsolarmonitor_collection';
    private const LOCK_KEY = 'collector';
    private const LOCK_TTL = 300;
    private const SESSION_DURATION = 120;

    public function __construct(
        private ICacheFactory $cacheFactory,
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
        callable $onSnapshot
    ): string {

        if ($this->getMode() !== 'realtime') {
            return 'disabled';
        }

        $locking = $this->cacheFactory->createLocking(
            self::LOCK_PREFIX
        );

        $token = bin2hex(random_bytes(16));

        if (!$locking->add(
            self::LOCK_KEY,
            $token,
            self::LOCK_TTL
        )) {
            return 'busy';
        }

        $deadline = microtime(true) + 180;

        try {

            $configurationId = $this->configurationId();
            $nextCheck = microtime(true) + 5;

            $active = function () use (
                $shouldContinue,
                $configurationId,
                $locking,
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
                    $locking->get(self::LOCK_KEY) === $token &&
                    $this->getMode() === 'realtime' &&
                    $this->configurationId() === $configurationId;
            };

            $publish = function (array $snapshot) use (
                $locking,
                $token,
                $configurationId,
                $deadline,
                $shouldContinue,
                $onSnapshot
            ): void {

                if (
                    !$shouldContinue() ||
                    microtime(true) >= $deadline ||
                    $locking->get(self::LOCK_KEY) !== $token ||
                    $this->getMode() !== 'realtime' ||
                    $this->configurationId() !== $configurationId ||
                    $snapshot['configurationId'] !== $configurationId
                ) {
                    return;
                }

                $this->cache->store($snapshot);

                $onSnapshot($snapshot);
            };

            $result = $this->collector->collect(
                self::SESSION_DURATION,
                $publish,
                $active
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

            $locking->cad(
                self::LOCK_KEY,
                $token
            );
        }
    }
}
