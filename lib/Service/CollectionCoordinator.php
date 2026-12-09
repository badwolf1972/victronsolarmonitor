<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

use OCP\ICacheFactory;

class CollectionCoordinator {

    private const LOCK_PREFIX =
        'victronsolarmonitor_collection';

    private const LOCK_KEY = 'collector';

    private const LOCK_TTL = 300;

    public function __construct(
        private ICacheFactory $cacheFactory,
        private LiveCollector $collector,
        private ReadingsCache $cache
    ) {
    }

    public function collect(int $duration = 5): array {

        $locking = $this->cacheFactory->createLocking(
            self::LOCK_PREFIX
        );

        $token = bin2hex(random_bytes(16));

        if (!$locking->add(
            self::LOCK_KEY,
            $token,
            self::LOCK_TTL
        )) {
            return [
                'success' => false,
                'busy' => true,
                'message' => 'Another collection is already running.',
            ];
        }

        try {

            $collection = $this->collector->collect($duration);

            $this->cache->store($collection);

            return $this->cache->get();

        } finally {

            $locking->cad(
                self::LOCK_KEY,
                $token
            );
        }
    }
}
