<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

use OCP\ICacheFactory;
use OCP\IMemcacheTTL;

class CollectionLock {

    protected const LOCK_PREFIX =
        'victronsolarmonitor_collection';

    private const LOCK_KEY = 'collector';

    private const LOCK_TTL = 30;

    public function __construct(
        private ICacheFactory $cacheFactory
    ) {
    }

    public function supportsRenewal(): bool {
        return $this->cacheFactory->createLocking(
            static::LOCK_PREFIX
        ) instanceof IMemcacheTTL;
    }

    private function backend(): IMemcacheTTL {

        $locking = $this->cacheFactory->createLocking(
            static::LOCK_PREFIX
        );

        if (!$locking instanceof IMemcacheTTL) {
            throw new \RuntimeException(
                'Renewable collection locking is unavailable.'
            );
        }

        return $locking;
    }

    public function acquire(): ?string {

        $locking = $this->backend();

        $token = bin2hex(random_bytes(16));

        if (!$locking->add(
            self::LOCK_KEY,
            $token,
            self::LOCK_TTL
        )) {
            return null;
        }

        return $token;
    }

    public function owns(string $token): bool {

        return $this->backend()->get(
            self::LOCK_KEY
        ) === $token;
    }

    public function renew(string $token): bool {

        return $this->backend()->compareSetTTL(
            self::LOCK_KEY,
            $token,
            self::LOCK_TTL
        );
    }

    public function release(string $token): void {

        $this->backend()->cad(
            self::LOCK_KEY,
            $token
        );
    }
}
