<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Service;

use OCA\VictronSolarMonitor\Db\HistoricalSampleStore;
use Psr\Clock\ClockInterface;
use OCA\VictronSolarMonitor\Db\HistoricalBusyException;
use Psr\Log\LoggerInterface;

final class HistoricalRecorder {

    private const RETRY_DELAY = 60;

    private array $recordedBuckets = [];

    private int $retryAfter = 0;

    private ?int $lastInterval = null;

    public function __construct(
        private HistoricalSettingsProvider $config,
        private HistoricalSampleStore $repository,
        private LoggerInterface $logger,
        private HistoricalWriteLock $lock,
        private ClockInterface $clock
    ) {
    }

    public function record(array $collection): void {

        $now = null;

        try {

            $now = $this->clock->now()->getTimestamp();

            if ($now < $this->retryAfter) {
                return;
            }

            $settings = $this->config->get();

            if (!$settings['enabled']) {

                $this->recordedBuckets = [];
                return;
            }

            if ($this->lastInterval !== $settings['interval']) {

                $this->recordedBuckets = [];
                $this->lastInterval = $settings['interval'];
            }

            if (($collection['success'] ?? false) !== true) {
                return;
            }

            $sourceId = $collection['historicalSourceId'] ?? '';

            if (
                !is_string($sourceId) ||
                !preg_match('/^[a-f0-9]{64}$/D', $sourceId)
            ) {
                return;
            }

            $samples = [];
            $pending = [];

            foreach ($collection['readings'] ?? [] as $reading) {

                $sample = HistoricalSample::prepare(
                    $reading,
                    $sourceId,
                    $settings
                );

                if ($sample === null) {
                    continue;
                }

                if (
                    $sample['recorded_at'] > $now + 5 ||
                    $sample['recorded_at'] < $now - 60
                ) {
                    continue;
                }

                $key = $sample['identity'];
                $bucket = $sample['bucket_start'];

                if (
                    isset($this->recordedBuckets[$key]) &&
                    $this->recordedBuckets[$key] >= $bucket
                ) {
                    continue;
                }

                if (
                    isset($pending[$key]) &&
                    $pending[$key] >= $bucket
                ) {
                    continue;
                }

                $samples[] = $sample;
                $pending[$key] = $bucket;
            }

            if ($samples === []) {
                return;
            }

            $token = $this->lock->acquire();

            if ($token === null) {
                return;
            }

            try {

                $this->repository->store($samples);

            } finally {

                $this->lock->release($token);
            }

            foreach ($pending as $key => $bucket) {
                $this->recordedBuckets[$key] = $bucket;
            }

            $cutoff = $now - 3600;

            foreach ($this->recordedBuckets as $key => $bucket) {

                if ($bucket < $cutoff) {
                    unset($this->recordedBuckets[$key]);
                }
            }

            $this->retryAfter = 0;

        } catch (HistoricalBusyException $e) {

            // Retry on the next collection snapshot.
            return;

        } catch (\Throwable $e) {

            if ($now !== null) {
                $this->retryAfter = $now + self::RETRY_DELAY;
            }

            try {

                $this->logger->warning(
                    'Victron Solar Monitor historical recording failed.',
                    [
                        'app' => 'victronsolarmonitor',
                        'exceptionType' => get_class($e),
                    ]
                );

            } catch (\Throwable $loggingError) {

                // Historical logging must not interrupt collection.
            }
        }
    }
}
