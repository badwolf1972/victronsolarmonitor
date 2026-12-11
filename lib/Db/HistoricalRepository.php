<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Db;

use OCP\IDBConnection;
use OCA\VictronSolarMonitor\Service\HistoricalProgress;
use OCP\DB\QueryBuilder\IQueryBuilder;

final class HistoricalRepository implements HistoricalSampleStore {

    public function __construct(
        private IDBConnection $db,
        private HistoricalTransactionGuard $guard,
        private HistoricalRollupRepository $rollup
    ) {
    }

    private function findMetric(string $identity): ?int {

        $qb = $this->db->getQueryBuilder();

        $qb->select('id')
            ->from('vsm_metrics')
            ->where(
                $qb->expr()->eq(
                    'identity',
                    $qb->createNamedParameter($identity)
                )
            );

        $result = $qb->executeQuery();

        try {

            $row = $result->fetchAssociative();

            return $row === false
                ? null
                : (int) $row['id'];

        } finally {

            $result->closeCursor();
        }
    }

    private function ensureMetric(array $sample): int {

        $id = $this->findMetric($sample['identity']);

        if ($id !== null) {
            return $id;
        }

        $qb = $this->db->getQueryBuilder();

        $qb->insert('vsm_metrics');

        foreach ([
            'identity',
            'source_id',
            'device',
            'topic',
            'json_path',
            'label',
            'unit',
            'profile',
            'format',
        ] as $column) {

            $qb->setValue(
                $column,
                $qb->createNamedParameter(
                    $sample[$column]
                )
            );
        }

        $qb->setValue(
            'scale',
            $qb->createNamedParameter(
                (string) $sample['scale']
            )
        );

        $qb->setValue(
            'metric_kind',
            $qb->createNamedParameter($sample['metric_kind'])
        );

        foreach (['created_at', 'last_seen'] as $column) {

            $qb->setValue(
                $column,
                $qb->createNamedParameter(
                    $sample['recorded_at'],
                    IQueryBuilder::PARAM_INT
                )
            );
        }

        $qb->executeStatement();

        $id = $this->findMetric($sample['identity']);

        if ($id === null) {
            throw new \RuntimeException(
                'Historical metric creation failed.'
            );
        }

        return $id;
    }

    private function sampleExists(
        int $metricId,
        int $bucket,
        int $timestamp
    ): bool {

        $qb = $this->db->getQueryBuilder();

        $qb->select('id')
            ->from('vsm_readings')
            ->where(
                $qb->expr()->eq(
                    'metric_id',
                    $qb->createNamedParameter(
                        $metricId,
                        IQueryBuilder::PARAM_INT
                    )
                )
            )
            ->andWhere(
                $qb->expr()->orX(
                    $qb->expr()->eq(
                        'bucket_start',
                        $qb->createNamedParameter(
                            $bucket,
                            IQueryBuilder::PARAM_INT
                        )
                    ),
                    $qb->expr()->eq(
                        'recorded_at',
                        $qb->createNamedParameter(
                            $timestamp,
                            IQueryBuilder::PARAM_INT
                        )
                    )
                )
            )
            ->setMaxResults(1);

        $result = $qb->executeQuery();

        try {

            return $result->fetchAssociative() !== false;

        } finally {

            $result->closeCursor();
        }
    }

    private function insertSample(
        int $metricId,
        array $sample
    ): void {

        $qb = $this->db->getQueryBuilder();

        $qb->insert('vsm_readings');

        foreach ([
            'metric_id' => $metricId,
            'bucket_start' => $sample['bucket_start'],
            'recorded_at' => $sample['recorded_at'],
        ] as $column => $value) {

            $qb->setValue(
                $column,
                $qb->createNamedParameter(
                    $value,
                    IQueryBuilder::PARAM_INT
                )
            );
        }

        $qb->setValue(
            'numeric_value',
            $qb->createNamedParameter(
                (string) $sample['numeric_value']
            )
        );

        $qb->executeStatement();
    }

    private function updateMetric(
        int $metricId,
        array $sample
    ): void {

        $qb = $this->db->getQueryBuilder();

        $qb->update('vsm_metrics')
            ->set(
                'last_seen',
                $qb->createNamedParameter(
                    $sample['recorded_at'],
                    IQueryBuilder::PARAM_INT
                )
            )
            ->set(
                'label',
                $qb->createNamedParameter(
                    $sample['label']
                )
            )
            ->where(
                $qb->expr()->eq(
                    'id',
                    $qb->createNamedParameter(
                        $metricId,
                        IQueryBuilder::PARAM_INT
                    )
                )
            )
            ->andWhere(
                $qb->expr()->lte(
                    'last_seen',
                    $qb->createNamedParameter(
                        $sample['recorded_at'],
                        IQueryBuilder::PARAM_INT
                    )
                )
            );

        $qb->executeStatement();
    }

    public function store(array $samples): array {

        $statistics = [
            'received' => count($samples),
            'inserted' => 0,
            'duplicates' => 0,
            'late' => 0,
        ];

        if ($samples === []) {
            return $statistics;
        }

        if ($this->db->inTransaction()) {

            throw new \LogicException(
                'Nested historical transactions are unsupported.'
            );
        }

        $this->db->beginTransaction();

        try {

            $this->guard->acquire();

            $sealedBefore = $this->rollup->getState(
                HistoricalProgress::HOURLY_SEALED_BEFORE
            );

            foreach ($samples as $sample) {

                if (
                    $sealedBefore !== null &&
                    $sample['bucket_start'] < $sealedBefore
                ) {

                    $statistics['late']++;
                    continue;
                }

                $metricId = $this->ensureMetric($sample);

                if ($this->sampleExists(
                    $metricId,
                    $sample['bucket_start'],
                    $sample['recorded_at']
                )) {

                    $statistics['duplicates']++;
                    continue;
                }

                $this->insertSample(
                    $metricId,
                    $sample
                );

                $this->updateMetric(
                    $metricId,
                    $sample
                );

                $statistics['inserted']++;
            }

            $this->db->commit();

            return $statistics;

        } catch (\Throwable $e) {

            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }
}
