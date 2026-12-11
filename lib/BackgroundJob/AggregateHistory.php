<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\BackgroundJob;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;
use OCA\VictronSolarMonitor\Db\HistoricalBusyException;
use OCA\VictronSolarMonitor\Service\HistoricalConfig;
use OCA\VictronSolarMonitor\Service\HistoricalRollup;

final class AggregateHistory extends TimedJob {

    public function __construct(
        ITimeFactory $time,
        private HistoricalConfig $config,
        private HistoricalRollup $rollup,
        private LoggerInterface $logger
    ) {

        parent::__construct($time);

        $this->setInterval(240);
        $this->setAllowParallelRuns(false);
    }

    protected function run($argument): void {

        try {

            $settings = $this->config->get();

            if (!$settings['enabled']) {
                return;
            }

            $this->rollup->run(
                time(),
                100,
                5.0
            );

        } catch (HistoricalBusyException $e) {

            // Resume aggregation during the next background run.
            return;

        } catch (\Throwable $e) {

            $this->logger->warning(
                'Victron Solar Monitor historical aggregation failed.',
                [
                    'app' => 'victronsolarmonitor',
                    'exceptionType' => get_class($e),
                ]
            );
        }
    }
}
