<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Db;

use OCP\IDBConnection;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCA\VictronSolarMonitor\Service\HistoricalProgress;
use OCA\VictronSolarMonitor\Service\HistoricalRetentionPolicy;

final class HistoricalRetentionRepository
    implements HistoricalRetentionStore {

    public function __construct(
        private IDBConnection $db,
        private HistoricalRollupRepository $rollup
    ) {
    }

    public function deleteExpired(
        string $resolution,
        int $now,
        array $settings,
        int $limit = 500
    ): int {

        if ($limit < 1 || $limit > 1000) {

            throw new \InvalidArgumentException(
                'Invalid historical deletion batch size.'
            );
        }

        $table = match ($resolution) {
            'raw' => 'vsm_readings',
            'hourly' => 'vsm_hourly',
            'daily' => 'vsm_daily',
            default => throw new \InvalidArgumentException(
                'Invalid historical retention resolution.'
            ),
        };

        return $this->rollup->transaction(
            function () use (
                $resolution,
                $table,
                $now,
                $settings,
                $limit
            ): int {

                $cutoffs = HistoricalRetentionPolicy::cutoffs(
                    $now,
                    $settings,
                    $this->rollup->getState(
                        HistoricalProgress::HOURLY_CURSOR
                    ),
                    $this->rollup->getState(
                        HistoricalProgress::DAILY_CURSOR
                    )
                );

                $cutoff = $cutoffs[$resolution];

                if ($cutoff === null) {
                    return 0;
                }

                $qb = $this->db->getQueryBuilder();

                $qb->select('id')
                    ->from($table)
                    ->where(
                        $qb->expr()->lt(
                            'bucket_start',
                            $qb->createNamedParameter(
                                $cutoff,
                                IQueryBuilder::PARAM_INT
                            )
                        )
                    )
                    ->orderBy('bucket_start', 'ASC')
                    ->addOrderBy('id', 'ASC')
                    ->setMaxResults($limit);

                $result = $qb->executeQuery();

                $ids = [];

                try {

                    while (
                        ($row = $result->fetchAssociative())
                        !== false
                    ) {
                        $ids[] = (int) $row['id'];
                    }

                } finally {

                    $result->closeCursor();
                }

                if ($ids === []) {
                    return 0;
                }

                $qb = $this->db->getQueryBuilder();

                $qb->delete($table)
                    ->where(
                        $qb->expr()->in(
                            'id',
                            $qb->createNamedParameter(
                                $ids,
                                IQueryBuilder::PARAM_INT_ARRAY
                            )
                        )
                    )
                    ->andWhere(
                        $qb->expr()->lt(
                            'bucket_start',
                            $qb->createNamedParameter(
                                $cutoff,
                                IQueryBuilder::PARAM_INT
                            )
                        )
                    );

                return $qb->executeStatement();
            }
        );
    }
}
