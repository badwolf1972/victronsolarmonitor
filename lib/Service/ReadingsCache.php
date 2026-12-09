<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

use OCP\ICacheFactory;

class ReadingsCache {

    private const CACHE_PREFIX =
        'victronsolarmonitor_readings';

    private const CACHE_KEY = 'latest';

    private const CACHE_TTL = 86400;

    public function __construct(
        private ICacheFactory $cacheFactory
    ) {
    }

    public function store(array $collection): void {

        $cache = $this->cacheFactory->createDistributed(
            self::CACHE_PREFIX
        );

        $cache->set(
            self::CACHE_KEY,
            json_encode($collection, JSON_THROW_ON_ERROR),
            self::CACHE_TTL
        );
    }

    public function get(): array {

        $cache = $this->cacheFactory->createDistributed(
            self::CACHE_PREFIX
        );

        $stored = $cache->get(self::CACHE_KEY);

        if (!is_string($stored) || $stored === '') {
            return [
                'success' => true,
                'message' => 'No readings collected yet.',
                'readingCount' => 0,
                'collectedAt' => null,
                'readings' => [],
            ];
        }

        return json_decode(
            $stored,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    public function clear(): void {

        $cache = $this->cacheFactory->createDistributed(
            self::CACHE_PREFIX
        );

        $cache->remove(self::CACHE_KEY);
    }
}
