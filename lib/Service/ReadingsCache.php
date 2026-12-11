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

        $previous = $this->get();
        $merged = [];

        foreach ($collection['expected'] as $reading) {
            $merged[$this->readingKey($reading)] = $reading;
        }

        if (
            isset($previous['configurationId']) &&
            $previous['configurationId'] ===
                $collection['configurationId']
        ) {
            foreach ($previous['readings'] as $reading) {

                $key = $this->readingKey($reading);

                if (isset($merged[$key])) {
                    $merged[$key] = $reading;
                }
            }
        }

        foreach ($collection['readings'] as $reading) {

            $key = $this->readingKey($reading);

            if (isset($merged[$key])) {
                $merged[$key] = $reading;
            }
        }

        $collection['readings'] = array_values($merged);

        $collection['cachedReadingCount'] = count($merged);

        $collection['expectedCount'] = count(
            $collection['expected']
        );

        unset($collection['expected']);

        $stored = json_encode(
            $collection,
            JSON_THROW_ON_ERROR
        );

        $cache->set(
            self::CACHE_KEY,
            $stored,
            self::CACHE_TTL
        );

        if ($cache->get(self::CACHE_KEY) !== $stored) {
            throw new \RuntimeException(
                'Readings cache verification failed.'
            );
        }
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
                'expectedCount' => 0,
                'cachedReadingCount' => 0,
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

    private function readingKey(array $reading): string {

        return MeasurementIdentity::key(
            $reading['device'],
            $reading['topic'],
            $reading['jsonPath'] ?? ''
        );
    }
}
