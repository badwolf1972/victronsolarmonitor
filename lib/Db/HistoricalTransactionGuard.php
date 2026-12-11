<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Db;

use OCP\IDBConnection;
use OCP\DB\QueryBuilder\ConflictResolutionMode;

final class HistoricalTransactionGuard {

    public function __construct(
        private IDBConnection $db
    ) {
    }

    public function acquire(): void {

        if (!$this->db->inTransaction()) {

            throw new \LogicException(
                'Historical database guard requires a transaction.'
            );
        }

        $qb = $this->db->getQueryBuilder();

        $qb->select('state_key')
            ->from('vsm_history_state')
            ->where(
                $qb->expr()->eq(
                    'state_key',
                    $qb->createNamedParameter('write_guard')
                )
            )
            ->forUpdate(ConflictResolutionMode::SkipLocked);

        $result = $qb->executeQuery();

        try {

            $acquired = $result->fetchAssociative() !== false;

        } finally {

            $result->closeCursor();
        }

        if ($acquired) {
            return;
        }

        $qb = $this->db->getQueryBuilder();

        $qb->select('state_key')
            ->from('vsm_history_state')
            ->where(
                $qb->expr()->eq(
                    'state_key',
                    $qb->createNamedParameter('write_guard')
                )
            );

        $result = $qb->executeQuery();

        try {

            $exists = $result->fetchAssociative() !== false;

        } finally {

            $result->closeCursor();
        }

        if (!$exists) {

            throw new \RuntimeException(
                'Historical database guard is missing.'
            );
        }

        throw new HistoricalBusyException(
            'Historical database guard is busy.'
        );
    }
}
