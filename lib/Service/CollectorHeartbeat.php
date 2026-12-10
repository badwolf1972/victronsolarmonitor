<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

use OCP\ICacheFactory;
use OCP\IMemcacheTTL;

class CollectorHeartbeat {

    private const CACHE_PREFIX =
        'victronsolarmonitor_heartbeat';

    private const CACHE_KEY = 'stream';

    private const CACHE_TTL = 86400;

    private const STALE_AFTER = 30;

    private const DELAYED_AFTER = 15;

    private const LOCK_PREFIX =
        'victronsolarmonitor_stream_owner';

    private const LOCK_KEY = 'owner';

    private const LOCK_TTL = 30;

    public function __construct(
        private ICacheFactory $cacheFactory
    ) {
    }

    public function isSupported(): bool {

        $locking = $this->cacheFactory->createLocking(
            self::LOCK_PREFIX
        );

        return $locking instanceof IMemcacheTTL;
    }

    public function acquire(string $instanceId): bool {

        $locking = $this->cacheFactory->createLocking(
            self::LOCK_PREFIX
        );

        if (!$locking instanceof IMemcacheTTL) {
            return false;
        }

        if (!$locking->add(
            self::LOCK_KEY,
            $instanceId,
            self::LOCK_TTL
        )) {
            return false;
        }

        return $locking->get(self::LOCK_KEY) === $instanceId;
    }

    public function renew(string $instanceId): bool {

        $locking = $this->cacheFactory->createLocking(
            self::LOCK_PREFIX
        );

        if (!$locking instanceof IMemcacheTTL) {
            return false;
        }

        return $locking->compareSetTTL(
            self::LOCK_KEY,
            $instanceId,
            self::LOCK_TTL
        );
    }

    public function release(string $instanceId): void {

        $locking = $this->cacheFactory->createLocking(
            self::LOCK_PREFIX
        );

        $locking->cad(
            self::LOCK_KEY,
            $instanceId
        );
    }

    public function update(
        string $instanceId,
        string $state,
        string $connection = 'unknown',
        array $statistics = []
    ): void {

        if (!$this->renew($instanceId)) {
            throw new \RuntimeException(
                'Collector heartbeat ownership lost.'
            );
        }

        $cache = $this->cacheFactory->createDistributed(
            self::CACHE_PREFIX
        );

        $data = [
            'instanceId' => $instanceId,
            'state' => $state,
            'connection' => $connection,
            'heartbeatAt' => time(),
            'statistics' => $statistics,
        ];

        $stored = json_encode(
            $data,
            JSON_THROW_ON_ERROR
        );

        $key = self::CACHE_KEY . ':' . $instanceId;

        $cache->set(
            $key,
            $stored,
            self::CACHE_TTL
        );

        if ($cache->get($key) !== $stored) {
            throw new \RuntimeException(
                'Collector heartbeat cache verification failed.'
            );
        }

        if (!$this->renew($instanceId)) {
            throw new \RuntimeException(
                'Collector heartbeat ownership lost.'
            );
        }

        $cache->set(
            self::CACHE_KEY,
            $stored,
            self::CACHE_TTL
        );
    }

    public function get(): array {

        $cache = $this->cacheFactory->createDistributed(
            self::CACHE_PREFIX
        );

        $locking = $this->cacheFactory->createLocking(
            self::LOCK_PREFIX
        );

        $owner = $locking->get(self::LOCK_KEY);

        $stored = is_string($owner) && $owner !== ''
            ? $cache->get(self::CACHE_KEY . ':' . $owner)
            : $cache->get(self::CACHE_KEY);

        if (!is_string($stored) || $stored === '') {
            return [
                'available' => false,
                'running' => false,
                'state' => 'unknown',
                'connection' => 'unknown',
                'heartbeatAt' => null,
                'age' => null,
                'statistics' => [],
            ];
        }

        $data = json_decode(
            $stored,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $age = max(
            0,
            time() - (int) $data['heartbeatAt']
        );

        $locking = $this->cacheFactory->createLocking(
            self::LOCK_PREFIX
        );

        $ownsLock =
            $locking->get(self::LOCK_KEY) ===
            $data['instanceId'];

        $running =
            $ownsLock &&
            $age <= self::STALE_AFTER &&
            $data['state'] !== 'stopped';

        return [
            'available' => true,
            'running' => $running,
            'state' => $running
                ? (
                    $age > self::DELAYED_AFTER
                        ? 'delayed'
                        : $data['state']
                )
                : (
                    $data['state'] === 'stopped'
                        ? 'stopped'
                        : 'stale'
                ),
            'connection' => $running
                ? (
                    $age > self::DELAYED_AFTER
                        ? 'unknown'
                        : $data['connection']
                )
                : 'unknown',
            'heartbeatAt' => $data['heartbeatAt'],
            'age' => $age,
            'statistics' =>
                $running && $age <= self::DELAYED_AFTER
                    ? ($data['statistics'] ?? [])
                    : [],
        ];
    }
}
