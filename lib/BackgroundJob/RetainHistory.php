<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\BackgroundJob;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;
use OCA\VictronSolarMonitor\Db\HistoricalBusyException;
use OCA\VictronSolarMonitor\Service\HistoricalConfig;
use OCA\VictronSolarMonitor\Service\HistoricalRetention;

final class RetainHistory extends TimedJob {

    public function __construct(
        ITimeFactory $time,
        private HistoricalConfig $config,
        private HistoricalRetention $retention,
        private LoggerInterface $logger
    ) {

        parent::__construct($time);

        $this->setInterval(3600);
        $this->setAllowParallelRuns(false);
    }

    protected function run($argument): void {

        try {

            $settings = $this->config->get();

            if (!$settings['enabled']) {
                return;
            }

            $this->retention->run(
                time(),
                $settings,
                500,
                20,
                5.0
            );

        } catch (HistoricalBusyException $e) {

            // Retry during the next scheduled maintenance run.
            return;

        } catch (\Throwable $e) {

            $this->logger->warning(
                'Victron Solar Monitor historical retention failed.',
                [
                    'app' => 'victronsolarmonitor',
                    'exceptionType' => get_class($e),
                ]
            );
        }
    }
}
